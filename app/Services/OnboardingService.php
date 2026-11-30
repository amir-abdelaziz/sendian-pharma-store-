<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\PharmacyStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Pharmacy;
use App\Models\PharmacyDocument;
use App\Models\PharmacyNote;
use App\Models\PharmacyStatusChange;
use App\Models\User;
use App\Notifications\PharmacyStatusChanged;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class OnboardingService
{
    public function __construct(private PrivateFiles $files) {}

    /**
     * @param  array<string, mixed>  $data  validated registration input
     * @param  array<string, UploadedFile>  $documents  keyed by DocumentType value
     */
    public function register(array $data, array $documents, ?UploadedFile $logo): User
    {
        $stored = [];
        try {
            $user = DB::transaction(function () use ($data, $documents, $logo, &$stored) {
                $pharmacy = Pharmacy::create([
                    'name' => $data['pharmacy_name'],
                    'phone' => $data['phone'],
                    'contact_name' => $data['contact_name'] ?? null,
                    'address_line' => $data['address_line'],
                    'city' => $data['city'],
                    'area' => $data['area'] ?? null,
                    'delivery_notes' => $data['delivery_notes'] ?? null,
                    'status' => PharmacyStatus::PendingReview,
                ]);
                if ($logo) {
                    $info = $this->files->store($logo, "pharmacies/{$pharmacy->id}/logo");
                    $stored[] = $info['path'];
                    $pharmacy->update(['logo_path' => $info['path']]);
                }
                $user = User::create([
                    'name' => $data['contact_name'] ?? $data['pharmacy_name'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'type' => 'pharmacy',
                    'pharmacy_id' => $pharmacy->id,
                    'locale' => app()->getLocale(),
                ]);
                foreach (DocumentType::cases() as $type) {
                    $stored[] = $this->storeDocument($pharmacy, $type, $documents[$type->value], $user)->path;
                }
                PharmacyStatusChange::create([
                    'pharmacy_id' => $pharmacy->id,
                    'from_status' => null,
                    'to_status' => PharmacyStatus::PendingReview,
                    'actor_id' => $user->id,
                    'reason' => null,
                ]);
                StaffNotifier::notify('pharmacy.registered', 'pharmacies.review', route('staff.pharmacies.show', $pharmacy, false), ['pharmacy' => $pharmacy->name], $pharmacy);

                return $user;
            });
        } catch (\Throwable $e) {
            Storage::disk($this->files->disk())->delete($stored);
            throw $e;
        }
        DB::afterCommit(fn () => event(new Registered($user)));

        return $user;
    }

    private function storeDocument(Pharmacy $pharmacy, DocumentType $type, UploadedFile $file, User $uploader): PharmacyDocument
    {
        $info = $this->files->store($file, "pharmacies/{$pharmacy->id}/documents");
        $version = (int) PharmacyDocument::where('pharmacy_id', $pharmacy->id)->where('type', $type)->max('version') + 1;
        PharmacyDocument::where('pharmacy_id', $pharmacy->id)->where('type', $type)
            ->where('status', '!=', DocumentStatus::Superseded)->update(['status' => DocumentStatus::Superseded]);

        return PharmacyDocument::create($info + [
            'pharmacy_id' => $pharmacy->id,
            'type' => $type,
            'version' => $version,
            'status' => DocumentStatus::Submitted,
            'uploaded_by' => $uploader->id,
        ]);
    }

    /**
     * Reviewer asks for specific documents to be replaced.
     *
     * @param  array<string, string>  $requests  DocumentType value => customer-visible note
     */
    public function requestChanges(Pharmacy $pharmacy, array $requests, string $message, ?string $internalNote, User $actor): void
    {
        DB::transaction(function () use ($pharmacy, $requests, $message, $internalNote, $actor) {
            $pharmacy = Pharmacy::lockForUpdate()->findOrFail($pharmacy->id);
            if (! $pharmacy->status->canTransitionTo(PharmacyStatus::ChangesRequested)) {
                throw new BusinessRuleException(__('This account cannot be moved to that state.'));
            }
            if ($requests === []) {
                throw new BusinessRuleException(__('Select at least one document to be replaced.'));
            }
            foreach ($requests as $type => $note) {
                $doc = PharmacyDocument::where('pharmacy_id', $pharmacy->id)->where('type', $type)->orderByDesc('version')->firstOrFail();
                $doc->update(['status' => DocumentStatus::ReplacementRequested, 'request_note' => $note, 'reviewed_by' => $actor->id]);
            }
            $this->applyStatus($pharmacy, PharmacyStatus::ChangesRequested, $message, $internalNote, $actor);
        });
    }

    /** Pharmacy uploads a replacement for a document the reviewer asked about. */
    public function uploadReplacement(Pharmacy $pharmacy, DocumentType $type, UploadedFile $file, User $uploader): void
    {
        DB::transaction(function () use ($pharmacy, $type, $file, $uploader) {
            $pharmacy = Pharmacy::lockForUpdate()->findOrFail($pharmacy->id);
            if ($pharmacy->status !== PharmacyStatus::ChangesRequested) {
                throw new BusinessRuleException(__('Documents can only be replaced when changes were requested.'));
            }
            $current = PharmacyDocument::where('pharmacy_id', $pharmacy->id)->where('type', $type)->orderByDesc('version')->first();
            if (! $current || $current->status !== DocumentStatus::ReplacementRequested) {
                throw new BusinessRuleException(__('A replacement was not requested for this document.'));
            }
            $this->storeDocument($pharmacy, $type, $file, $uploader);
            $remaining = PharmacyDocument::where('pharmacy_id', $pharmacy->id)->where('status', DocumentStatus::ReplacementRequested)->count();
            if ($remaining === 0) {
                $this->applyStatus($pharmacy, PharmacyStatus::PendingReview, null, null, $uploader);
                StaffNotifier::notify('pharmacy.resubmitted', 'pharmacies.review', route('staff.pharmacies.show', $pharmacy, false), ['pharmacy' => $pharmacy->name], $pharmacy);
            }
        });
    }

    public function changeStatus(Pharmacy $pharmacy, PharmacyStatus $to, ?string $reason, ?string $internalNote, User $actor): void
    {
        DB::transaction(function () use ($pharmacy, $to, $reason, $internalNote, $actor) {
            $pharmacy = Pharmacy::lockForUpdate()->findOrFail($pharmacy->id);
            if (! $pharmacy->status->canTransitionTo($to) || $to === PharmacyStatus::ChangesRequested) {
                throw new BusinessRuleException(__('This account cannot be moved to that state.'));
            }
            if (in_array($to, [PharmacyStatus::Suspended, PharmacyStatus::Blocked], true) && trim((string) $reason) === '') {
                throw new BusinessRuleException(__('A reason is required.'));
            }
            if ($to === PharmacyStatus::Active) {
                PharmacyDocument::where('pharmacy_id', $pharmacy->id)->whereIn('status', [DocumentStatus::Submitted, DocumentStatus::ReplacementRequested])
                    ->update(['status' => DocumentStatus::Accepted, 'reviewed_by' => $actor->id]);
                if ($pharmacy->approved_at === null) {
                    $pharmacy->approved_at = now();
                }
            }
            $this->applyStatus($pharmacy, $to, $reason, $internalNote, $actor);
        });
    }

    public function addNote(Pharmacy $pharmacy, string $body, User $author): PharmacyNote
    {
        return PharmacyNote::create(['pharmacy_id' => $pharmacy->id, 'author_id' => $author->id, 'body' => $body]);
    }

    private function applyStatus(Pharmacy $pharmacy, PharmacyStatus $to, ?string $reason, ?string $internalNote, User $actor): void
    {
        $from = $pharmacy->status;
        $pharmacy->status = $to;
        $pharmacy->status_message = $reason;
        $pharmacy->save();
        PharmacyStatusChange::create([
            'pharmacy_id' => $pharmacy->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actor->id,
            'reason' => $reason,
            'internal_note' => $internalNote,
        ]);
        Audit::log('pharmacy.status_changed', $pharmacy, ['status' => $from->value], ['status' => $to->value], $internalNote, $actor->id);
        $users = $pharmacy->users()->get();
        DB::afterCommit(function () use ($users, $pharmacy, $to, $reason) {
            foreach ($users as $user) {
                $user->notify(new PharmacyStatusChanged($pharmacy->name, $to, $reason));
            }
        });
    }
}

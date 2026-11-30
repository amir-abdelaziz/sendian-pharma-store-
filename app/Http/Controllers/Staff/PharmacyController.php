<?php

namespace App\Http\Controllers\Staff;

use App\Enums\DocumentType;
use App\Enums\PharmacyStatus;
use App\Http\Controllers\Controller;
use App\Models\Pharmacy;
use App\Services\OnboardingService;
use App\Services\PrivateFiles;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PharmacyController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', Rule::enum(PharmacyStatus::class)], 'q' => ['nullable', 'string', 'max:100']]);
        $pharmacies = Pharmacy::query()
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['q'] ?? null, function ($q, $v) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], Text::clean($v)).'%';
                $q->where(fn ($q) => $q->where('name', 'ilike', $like)->orWhere('phone', 'ilike', $like)->orWhere('city', 'ilike', $like)
                    ->orWhereHas('users', fn ($u) => $u->where('email', 'ilike', $like)));
            })
            ->with('users:id,pharmacy_id,email,email_verified_at')
            ->latest('id')->paginate(20)->withQueryString();

        return view('staff.pharmacies.index', ['pharmacies' => $pharmacies, 'filters' => $filters]);
    }

    public function show(Pharmacy $pharmacy): View
    {
        $pharmacy->load(['documents.uploader:id,name', 'users', 'statusChanges.actor:id,name', 'notes.author:id,name']);

        return view('staff.pharmacies.show', [
            'pharmacy' => $pharmacy,
            'current' => $pharmacy->currentDocuments(),
            'documentTypes' => DocumentType::cases(),
            'orders' => auth()->user()->hasPermission('orders.view') ? $pharmacy->orders()->latest('id')->limit(10)->get() : collect(),
        ]);
    }

    public function transition(Request $request, Pharmacy $pharmacy, OnboardingService $onboarding): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', Rule::in(['active', 'suspended', 'blocked'])],
            'reason' => ['nullable', 'string', 'max:1000', 'required_if:to,suspended,blocked'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ], [], ['reason' => __('Message to the pharmacy')]);
        $onboarding->changeStatus($pharmacy, PharmacyStatus::from($data['to']), $data['reason'] ?? null, $data['internal_note'] ?? null, $request->user());

        return redirect()->route('staff.pharmacies.show', $pharmacy)->with('status', __('The account status was updated.'));
    }

    public function requestChanges(Request $request, Pharmacy $pharmacy, OnboardingService $onboarding): RedirectResponse
    {
        $data = $request->validate([
            'documents' => ['required', 'array', 'min:1'],
            'documents.*' => [Rule::enum(DocumentType::class)],
            'notes' => ['array'],
            'notes.*' => ['nullable', 'string', 'max:500'],
            'message' => ['required', 'string', 'max:1000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ], ['documents.required' => __('Select at least one document to be replaced.')], ['message' => __('Message to the pharmacy')]);
        $requests = [];
        foreach ($data['documents'] as $type) {
            $requests[$type] = $data['notes'][$type] ?? $data['message'];
        }
        $onboarding->requestChanges($pharmacy, $requests, $data['message'], $data['internal_note'] ?? null, $request->user());

        return redirect()->route('staff.pharmacies.show', $pharmacy)->with('status', __('The pharmacy was asked to replace the selected documents.'));
    }

    public function note(Request $request, Pharmacy $pharmacy, OnboardingService $onboarding): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']], [], ['body' => __('Internal note')]);
        $onboarding->addNote($pharmacy, $data['body'], $request->user());

        return redirect()->route('staff.pharmacies.show', $pharmacy)->with('status', __('The note was saved.'));
    }

    public function logo(Pharmacy $pharmacy, PrivateFiles $files): StreamedResponse
    {
        abort_unless($pharmacy->logo_path !== null, 404);

        return $files->download($pharmacy->logo_path, 'logo', str_ends_with($pharmacy->logo_path, '.png') ? 'image/png' : 'image/jpeg', true);
    }
}

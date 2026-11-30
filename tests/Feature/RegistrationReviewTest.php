<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\PharmacyStatus;
use App\Models\AuditLog;
use App\Models\Pharmacy;
use App\Models\PharmacyDocument;
use App\Models\StaffNotification;
use App\Models\User;
use App\Notifications\PharmacyStatusChanged;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RegistrationReviewTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $override = []): array
    {
        return $override + [
            'pharmacy_name' => 'Al Noor Pharmacy', 'contact_name' => 'Sara Ali', 'email' => 'owner@alnoor.test', 'phone' => '+000 555 0199',
            'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123', 'address_line' => '12 Market Road', 'city' => 'Testville', 'area' => 'North',
            'logo' => $this->png('logo.png'),
            'documents' => array_combine(array_column(DocumentType::cases(), 'value'), array_map(fn ($t) => $this->pdf($t->value.'.pdf'), DocumentType::cases())),
        ];
    }

    public function test_registration_persists_four_documents_and_logo_and_notifies_staff(): void
    {
        Notification::fake();
        $this->post('/register', $this->payload())->assertRedirect('/account/status');

        $user = User::where('email', 'owner@alnoor.test')->firstOrFail();
        $pharmacy = $user->pharmacy;
        $this->assertSame(PharmacyStatus::PendingReview, $pharmacy->status);
        $this->assertNull($user->email_verified_at);
        $this->assertNotNull($pharmacy->logo_path);
        Storage::disk('local')->assertExists($pharmacy->logo_path);
        $this->assertSame(4, $pharmacy->documents()->count());
        foreach ($pharmacy->documents as $doc) {
            Storage::disk('local')->assertExists($doc->path);
            $this->assertSame('application/pdf', $doc->mime);
            $this->assertSame(1, $doc->version);
            $this->assertStringNotContainsString($doc->type->value, $doc->path, 'storage keys are generated, not user supplied');
        }
        Storage::disk('public')->assertDirectoryEmpty('/');

        $notification = StaffNotification::sole();
        $this->assertNull($notification->read_at);
        $this->assertSame('/staff/pharmacies/'.$pharmacy->id, $notification->url);
        Notification::assertSentTo($user, VerifyEmail::class);

        $this->get('/account/status')->assertOk()->assertSee('Pending review');
        // The reviewer sees it unread, opening it marks it read and lands on the application.
        $reviewer = $this->staff('reviewer');
        $this->actingAs($reviewer)->get('/staff')->assertSee('New pharmacy application: Al Noor Pharmacy');
        $this->actingAs($reviewer)->get('/staff/notifications/'.$notification->id)->assertRedirect('/staff/pharmacies/'.$pharmacy->id);
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_registration_reports_errors_next_to_fields_and_keeps_entered_values(): void
    {
        $payload = $this->payload(['email' => 'not-an-email', 'phone' => 'x']);
        unset($payload['documents']['pharmacy_license']);
        file_put_contents($evil = tempnam(sys_get_temp_dir(), 'evil'), '<?php echo "not a pdf";');
        $payload['documents']['commercial_license'] = new UploadedFile($evil, 'evil.pdf', 'application/pdf', null, true);
        $this->from('/register')->post('/register', $payload)->assertRedirect('/register');
        $this->assertSame(0, Pharmacy::count());
        $this->assertSame(0, User::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        // The form comes back with the entered values and each message next to its own field.
        $page = $this->get('/register')->assertOk();
        $page->assertSee('value="Al Noor Pharmacy"', false)->assertSee('value="not-an-email"', false);
        foreach (['f-email', 'f-phone', 'f-documents-pharmacy_license', 'f-documents-commercial_license'] as $id) {
            $page->assertSee('id="'.$id.'-error"', false)->assertSee('aria-describedby="'.$id, false);
        }
        $page->assertDontSee('id="f-city-error"', false)->assertSee('Please fix the 4 problems below.');
    }

    public function test_reviewer_requests_a_specific_document_and_the_pharmacy_replaces_only_that_one(): void
    {
        Notification::fake();
        $this->post('/register', $this->payload());
        $user = User::where('email', 'owner@alnoor.test')->first();
        $pharmacy = $user->pharmacy;
        auth()->logout();
        $reviewer = $this->staff('reviewer');

        // Before a request, no correction upload is accepted.
        $this->actingAs($user)->post('/account/documents/pharmacy_license', ['file' => $this->pdf()])->assertSessionHas('error');

        $this->actingAs($reviewer)->post("/staff/pharmacies/{$pharmacy->id}/request-changes", [
            'documents' => ['pharmacy_license'], 'notes' => ['pharmacy_license' => 'The scan is cut off'],
            'message' => 'Please upload a clearer license', 'internal_note' => 'Looks edited — check carefully',
        ])->assertRedirect();
        $pharmacy->refresh();
        $this->assertSame(PharmacyStatus::ChangesRequested, $pharmacy->status);
        $change = $pharmacy->statusChanges()->latest('id')->first();
        $this->assertSame([PharmacyStatus::PendingReview, PharmacyStatus::ChangesRequested, $reviewer->id], [$change->from_status, $change->to_status, $change->actor_id]);
        $this->assertNotNull($change->created_at);
        Notification::assertSentTo($user, PharmacyStatusChanged::class);

        // The pharmacy sees the public message, never the internal note.
        $page = $this->actingAs($user)->get('/account/status');
        $page->assertOk()->assertSee('Please upload a clearer license')->assertSee('The scan is cut off')->assertDontSee('Looks edited')->assertSee('Upload replacement');

        // Only the requested document can be replaced.
        $this->actingAs($user)->post('/account/documents/commercial_license', ['file' => $this->pdf()])->assertSessionHas('error');
        $this->assertSame(4, $pharmacy->documents()->count());
        $this->actingAs($user)->post('/account/documents/pharmacy_license', ['file' => $this->pdf('new-license.pdf')])->assertRedirect('/account/status');

        $versions = PharmacyDocument::where('pharmacy_id', $pharmacy->id)->where('type', 'pharmacy_license')->orderBy('version')->get();
        $this->assertCount(2, $versions);
        $this->assertSame(DocumentStatus::Superseded, $versions[0]->status);
        $this->assertSame(DocumentStatus::Submitted, $versions[1]->status);
        Storage::disk('local')->assertExists($versions[0]->path); // history is preserved for review
        $this->assertSame(PharmacyStatus::PendingReview, $pharmacy->fresh()->status);
        $this->assertSame(2, StaffNotification::count());
        // The reviewer can still open the superseded version.
        $this->actingAs($reviewer)->get('/staff/documents/'.$versions[0]->id)->assertOk();
        $this->actingAs($reviewer)->get('/staff/pharmacies/'.$pharmacy->id)->assertSee('Version history (2)')->assertSee('Looks edited');
    }

    public function test_an_approved_and_verified_account_can_shop(): void
    {
        Notification::fake();
        $this->post('/register', $this->payload());
        $user = User::where('email', 'owner@alnoor.test')->first();
        $pharmacy = $user->pharmacy;
        $product = $this->product(1000, 10);

        $this->actingAs($user)->get('/catalog')->assertRedirect('/verify-email');
        $this->actingAs($this->staff('reviewer'))->post("/staff/pharmacies/{$pharmacy->id}/status", ['to' => 'active'])->assertRedirect();
        $this->assertSame(PharmacyStatus::Active, $pharmacy->fresh()->status);
        $this->assertSame(4, $pharmacy->documents()->where('status', 'accepted')->count());
        $this->assertSame(1, AuditLog::where('action', 'pharmacy.status_changed')->count());

        // Approved but email still unverified: no trade pricing yet.
        $this->actingAs($user->fresh())->get('/catalog')->assertRedirect('/verify-email');
        $this->actingAs($user->fresh())->get('/catalog/'.$product->id)->assertRedirect('/verify-email');

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user->fresh())->get($url)->assertRedirect('/account/status');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->actingAs($user->fresh())->get('/catalog')->assertOk()->assertSee($product->name)->assertSee('10.00 XTS');
    }

    public function test_status_transitions_follow_the_state_machine_and_need_a_reason(): void
    {
        $user = $this->pharmacyUser(PharmacyStatus::Active);
        $pharmacy = $user->pharmacy;
        $reviewer = $this->staff('reviewer');
        $this->actingAs($reviewer)->from('/x')->post("/staff/pharmacies/{$pharmacy->id}/status", ['to' => 'suspended'])->assertSessionHasErrors('reason');
        $this->actingAs($reviewer)->post("/staff/pharmacies/{$pharmacy->id}/status", ['to' => 'suspended', 'reason' => 'License expired', 'internal_note' => 'call owner'])->assertSessionHasNoErrors();
        $this->assertSame(PharmacyStatus::Suspended, $pharmacy->fresh()->status);
        $this->assertSame('License expired', $pharmacy->fresh()->status_message);
        $this->actingAs($reviewer)->post("/staff/pharmacies/{$pharmacy->id}/status", ['to' => 'active'])->assertSessionHasNoErrors();
        $this->actingAs($reviewer)->post("/staff/pharmacies/{$pharmacy->id}/status", ['to' => 'blocked', 'reason' => 'Fraud'])->assertSessionHasNoErrors();
        $this->assertSame(PharmacyStatus::Blocked, $pharmacy->fresh()->status);
        // blocked → suspended is not an allowed move
        $this->actingAs($reviewer)->post("/staff/pharmacies/{$pharmacy->id}/status", ['to' => 'suspended', 'reason' => 'x'])->assertSessionHas('error');
        $this->assertSame(PharmacyStatus::Blocked, $pharmacy->fresh()->status);
        $history = $pharmacy->statusChanges()->orderBy('id')->get()->map(fn ($c) => [$c->from_status?->value, $c->to_status->value, $c->actor_id])->all();
        $this->assertSame([['active', 'suspended', $reviewer->id], ['suspended', 'active', $reviewer->id], ['active', 'blocked', $reviewer->id]], $history);
    }

    public function test_password_recovery_works_and_does_not_reveal_registered_addresses(): void
    {
        Notification::fake();
        $user = $this->pharmacyUser();
        $known = $this->post('/forgot-password', ['email' => $user->email]);
        $unknown = $this->post('/forgot-password', ['email' => 'nobody@example.test']);
        $this->assertSame($known->getSession()->get('status'), $unknown->getSession()->get('status'));
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'Brand-new-pass-9', 'password_confirmation' => 'Brand-new-pass-9'])->assertRedirect('/login');
        $this->post('/login', ['email' => $user->email, 'password' => 'Brand-new-pass-9'])->assertRedirect('/account');
        $this->post('/logout');
        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'Another-pass-99', 'password_confirmation' => 'Another-pass-99'])->assertSessionHasErrors('email');
    }
}

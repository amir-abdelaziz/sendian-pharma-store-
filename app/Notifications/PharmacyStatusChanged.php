<?php

namespace App\Notifications;

use App\Enums\PharmacyStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PharmacyStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $pharmacyName, public PharmacyStatus $status, public ?string $reason) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = $notifiable->locale ?? config('app.locale');
        $mail = (new MailMessage)
            ->subject(__('Your account status changed', [], $locale))
            ->greeting($this->pharmacyName)
            ->line(__('Your account status is now: :status', ['status' => __($this->statusKey(), [], $locale)], $locale));
        if ($this->reason) {
            $mail->line($this->reason);
        }

        return $mail->action(__('Open your account', [], $locale), route('pharmacy.status'));
    }

    private function statusKey(): string
    {
        return match ($this->status) {
            PharmacyStatus::PendingReview => 'Pending review',
            PharmacyStatus::ChangesRequested => 'Changes requested',
            PharmacyStatus::Active => 'Active',
            PharmacyStatus::Suspended => 'Suspended',
            PharmacyStatus::Blocked => 'Blocked',
        };
    }
}

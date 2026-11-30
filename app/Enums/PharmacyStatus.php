<?php

namespace App\Enums;

enum PharmacyStatus: string
{
    case PendingReview = 'pending_review';
    case ChangesRequested = 'changes_requested';
    case Active = 'active';
    case Suspended = 'suspended';
    case Blocked = 'blocked';

    /** Translation key (English source string). */
    public function label(): string
    {
        return __(match ($this) {
            self::PendingReview => 'Pending review',
            self::ChangesRequested => 'Changes requested',
            self::Active => 'Active',
            self::Suspended => 'Suspended',
            self::Blocked => 'Blocked',
        });
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }

    /** Badge colour family. */
    public function tone(): string
    {
        return match ($this) {
            self::PendingReview => 'amber',
            self::ChangesRequested => 'sky',
            self::Active => 'emerald',
            self::Suspended => 'orange',
            self::Blocked => 'rose',
        };
    }

    /** @return list<self> States a reviewer may move this account to. */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PendingReview => [self::Active, self::ChangesRequested, self::Blocked],
            self::ChangesRequested => [self::PendingReview, self::Active, self::Blocked],
            self::Active => [self::Suspended, self::Blocked],
            self::Suspended => [self::Active, self::Blocked],
            self::Blocked => [self::Active],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }
}

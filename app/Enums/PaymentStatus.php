<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case UnderReview = 'under_review';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    /** Translation key (English source string). */
    public function label(): string
    {
        return __(match ($this) {
            self::AwaitingPayment => 'Awaiting payment',
            self::UnderReview => 'Under review',
            self::PartiallyPaid => 'Partially paid',
            self::Paid => 'Paid',
            self::PartiallyRefunded => 'Partially refunded',
            self::Refunded => 'Refunded',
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
            self::AwaitingPayment => 'amber',
            self::UnderReview => 'sky',
            self::PartiallyPaid => 'indigo',
            self::Paid => 'emerald',
            self::PartiallyRefunded => 'orange',
            self::Refunded => 'slate',
        };
    }
}

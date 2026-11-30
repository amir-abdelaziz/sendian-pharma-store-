<?php

namespace App\Enums;

enum FulfillmentStatus: string
{
    case Placed = 'placed';
    case Confirmed = 'confirmed';
    case Preparing = 'preparing';
    case Dispatched = 'dispatched';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    /** Translation key (English source string). */
    public function label(): string
    {
        return __(match ($this) {
            self::Placed => 'Placed',
            self::Confirmed => 'Confirmed',
            self::Preparing => 'Preparing',
            self::Dispatched => 'Dispatched',
            self::Delivered => 'Delivered',
            self::Cancelled => 'Cancelled',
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
            self::Placed => 'amber',
            self::Confirmed => 'sky',
            self::Preparing => 'indigo',
            self::Dispatched => 'violet',
            self::Delivered => 'emerald',
            self::Cancelled => 'rose',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Placed => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Preparing, self::Cancelled],
            self::Preparing => [self::Dispatched, self::Cancelled],
            self::Dispatched => [self::Delivered],
            self::Delivered, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Placed, self::Confirmed, self::Preparing], true);
    }
}

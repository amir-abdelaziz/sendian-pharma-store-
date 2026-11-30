<?php

namespace App\Enums;

enum MovementType: string
{
    case Receipt = 'receipt';
    case Adjustment = 'adjustment';
    case Reservation = 'reservation';
    case Release = 'release';
    case Dispatch = 'dispatch';
    case Quarantine = 'quarantine';
    case Unquarantine = 'unquarantine';
    case Return = 'return';

    /** Translation key (English source string). */
    public function label(): string
    {
        return __(match ($this) {
            self::Receipt => 'Receipt',
            self::Adjustment => 'Count / adjustment',
            self::Reservation => 'Reservation',
            self::Release => 'Release',
            self::Dispatch => 'Dispatch',
            self::Quarantine => 'Quarantine',
            self::Unquarantine => 'Released from quarantine',
            self::Return => 'Inspected return',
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
}

<?php

namespace App\Enums;

enum DocumentStatus: string
{
    case Submitted = 'submitted';
    case ReplacementRequested = 'replacement_requested';
    case Accepted = 'accepted';
    case Superseded = 'superseded';

    /** Translation key (English source string). */
    public function label(): string
    {
        return __(match ($this) {
            self::Submitted => 'Submitted',
            self::ReplacementRequested => 'Replacement requested',
            self::Accepted => 'Accepted',
            self::Superseded => 'Superseded',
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
            self::Submitted => 'amber',
            self::ReplacementRequested => 'sky',
            self::Accepted => 'emerald',
            self::Superseded => 'slate',
        };
    }
}

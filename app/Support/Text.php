<?php

namespace App\Support;

final class Text
{
    /** Normalises a reference / product name for uniqueness and search. */
    public static function normalize(?string $value): string
    {
        $v = trim((string) $value);
        $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
        $v = mb_strtolower($v);
        // Arabic: unify alef / yeh / teh marbuta forms and drop tatweel + diacritics.
        $v = strtr($v, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', 'ـ' => '']);

        return preg_replace('/[\x{064B}-\x{0652}]/u', '', $v) ?? $v;
    }

    public static function clean(?string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
    }

    /** Stops spreadsheet applications treating exported text as a formula. */
    public static function spreadsheetSafe(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'".$value;
        }

        return $value;
    }
}

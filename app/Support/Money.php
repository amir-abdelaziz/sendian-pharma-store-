<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * All amounts are integers in the currency's minor unit. Nothing in the
 * application does floating-point arithmetic on money.
 */
final class Money
{
    public static function decimals(): int
    {
        return (int) config('sendian.currency_decimals', 2);
    }

    public static function currency(): string
    {
        return (string) config('sendian.currency');
    }

    /** "1234.50" for 123450 with two decimals. Plain ASCII digits, no grouping. */
    public static function toDecimal(int $minor): string
    {
        $d = self::decimals();
        $sign = $minor < 0 ? '-' : '';
        $abs = (string) abs($minor);
        if ($d === 0) {
            return $sign.$abs;
        }
        $abs = str_pad($abs, $d + 1, '0', STR_PAD_LEFT);

        return $sign.substr($abs, 0, -$d).'.'.substr($abs, -$d);
    }

    /** Human display: grouped digits + currency symbol, kept left-to-right in RTL text. */
    public static function format(int $minor, ?string $currency = null): string
    {
        $d = self::decimals();
        $number = number_format(abs($minor) / (10 ** $d), $d, '.', ',');

        return ($minor < 0 ? '-' : '').$number.' '.($currency ?? config('sendian.currency_symbol'));
    }

    /** Parses user input such as "12.5", "12,50" or "١٢٫٥" into minor units, exactly. */
    public static function parse(string|int|float|null $value): int
    {
        if ($value === null || $value === '') {
            throw new InvalidArgumentException('Empty amount');
        }
        if (is_int($value)) {
            return $value * (10 ** self::decimals());
        }
        $s = trim((string) $value);
        $s = strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => '']);
        $s = str_replace([' ', "\u{00A0}"], '', $s);
        if (substr_count($s, ',') === 1 && ! str_contains($s, '.') && preg_match('/,\d{1,2}$/', $s)) {
            $s = str_replace(',', '.', $s);
        }
        $s = str_replace(',', '', $s);
        $d = self::decimals();
        if (! preg_match('/^\d{1,12}(\.\d{1,'.max($d, 1).'})?$/', $s) || ($d === 0 && str_contains($s, '.'))) {
            throw new InvalidArgumentException('Invalid amount');
        }
        [$whole, $frac] = array_pad(explode('.', $s, 2), 2, '');

        return (int) ($whole.str_pad($frac, $d, '0'));
    }

    public static function tryParse(mixed $value): ?int
    {
        try {
            return self::parse(is_scalar($value) ? $value : null);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** Tax on a base amount, basis points, rounded half-up to the minor unit. */
    public static function percentage(int $baseMinor, int $rateBp): int
    {
        return intdiv($baseMinor * $rateBp + 5000, 10000);
    }
}

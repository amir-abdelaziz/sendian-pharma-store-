<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case BankTransfer = 'bank_transfer';
    case Cod = 'cod';

    /** Translation key (English source string). */
    public function label(): string
    {
        return __(match ($this) {
            self::BankTransfer => 'Bank transfer',
            self::Cod => 'Cash on delivery',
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

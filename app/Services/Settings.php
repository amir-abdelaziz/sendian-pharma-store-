<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Admin-editable settings stored in the database (payment methods, bank
 * details, catalog display options). Environment-level business settings
 * live in config/sendian.php.
 */
class Settings
{
    public const PAYMENT = 'payment';

    public const CATALOG = 'catalog';

    /** @var array<string, array<string, mixed>> */
    private const DEFAULTS = [
        self::PAYMENT => [
            'bank_transfer_enabled' => false,
            'cod_enabled' => false,
            'bank' => [
                'beneficiary_name' => '',
                'bank_name' => '',
                'account_number' => '',
                'iban' => '',
                'swift' => '',
                'instructions' => '',
            ],
        ],
        self::CATALOG => [
            'show_original_price' => false,
        ],
    ];

    /** @return array<string, mixed> */
    public function get(string $key): array
    {
        $stored = Setting::find($key)?->value ?? [];

        return array_replace_recursive(self::DEFAULTS[$key] ?? [], $stored);
    }

    /** @param array<string, mixed> $value */
    public function put(string $key, array $value, ?string $note = null): void
    {
        DB::transaction(function () use ($key, $value, $note) {
            $before = $this->get($key);
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
            Audit::log('settings.'.$key.'.updated', null, $before, $value, $note);
        });
    }

    /** @return list<string> Enabled payment method values. */
    public function enabledPaymentMethods(): array
    {
        $p = $this->get(self::PAYMENT);
        $out = [];
        if ($p['bank_transfer_enabled'] && $this->bankDetailsComplete($p['bank'])) {
            $out[] = 'bank_transfer';
        }
        if ($p['cod_enabled']) {
            $out[] = 'cod';
        }

        return $out;
    }

    /** @param array<string, mixed> $bank */
    public function bankDetailsComplete(array $bank): bool
    {
        foreach (['beneficiary_name', 'bank_name', 'account_number'] as $field) {
            if (trim((string) ($bank[$field] ?? '')) === '') {
                return false;
            }
        }

        return true;
    }

    public function showOriginalPrice(): bool
    {
        return (bool) $this->get(self::CATALOG)['show_original_price'];
    }
}

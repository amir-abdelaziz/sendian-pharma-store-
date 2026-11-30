<?php

namespace App\Enums;

enum StaffRole: string
{
    case Admin = 'admin';
    case Reviewer = 'reviewer';
    case Inventory = 'inventory';
    case Orders = 'orders';
    case Finance = 'finance';

    public const PERMISSIONS = [
        'pharmacies.view', 'pharmacies.review',
        'catalog.manage', 'inventory.manage',
        'orders.view', 'orders.manage',
        'payments.view', 'payments.manage', 'exports.finance',
        'settings.manage', 'audit.view', 'staff.manage',
    ];

    public function label(): string
    {
        return __(match ($this) {
            self::Admin => 'Administrator',
            self::Reviewer => 'Pharmacy reviewer',
            self::Inventory => 'Inventory operator',
            self::Orders => 'Order operator',
            self::Finance => 'Finance operator',
        });
    }

    /** @return list<string> */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => self::PERMISSIONS,
            self::Reviewer => ['pharmacies.view', 'pharmacies.review'],
            self::Inventory => ['catalog.manage', 'inventory.manage'],
            self::Orders => ['pharmacies.view', 'orders.view', 'orders.manage'],
            self::Finance => ['pharmacies.view', 'orders.view', 'payments.view', 'payments.manage', 'exports.finance'],
        };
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

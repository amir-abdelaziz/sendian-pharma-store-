<?php

namespace App\Enums;

enum DocumentType: string
{
    case CommercialRegistration = 'commercial_registration';
    case CommercialLicense = 'commercial_license';
    case EstablishmentRegistration = 'establishment_registration';
    case PharmacyLicense = 'pharmacy_license';

    /** Translation key (English source string). */
    public function label(): string
    {
        return __(match ($this) {
            self::CommercialRegistration => 'Commercial registration certificate',
            self::CommercialLicense => 'Commercial license',
            self::EstablishmentRegistration => 'Establishment registration certificate',
            self::PharmacyLicense => 'Medical / pharmacy license',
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

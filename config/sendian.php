<?php

/*
| Sendian pharma store — business configuration.
| Every value here is environment-driven. Development defaults are fictional;
| see README "Production settings awaiting the owner" before going live.
*/

return [
    'company_name' => env('SENDIAN_COMPANY_NAME', 'Sendian pharma store'),
    'country' => env('SENDIAN_COUNTRY', 'XX'),               // ISO 3166-1 alpha-2
    'timezone' => env('SENDIAN_TIMEZONE', 'UTC'),            // business timezone used for dates on documents

    // Single operating currency. Stored on every transactional record.
    'currency' => env('SENDIAN_CURRENCY', 'XTS'),            // ISO 4217 (XTS = test currency)
    'currency_decimals' => (int) env('SENDIAN_CURRENCY_DECIMALS', 2),
    'currency_symbol' => env('SENDIAN_CURRENCY_SYMBOL', 'XTS'),

    // Tax. Rate in basis points (1500 = 15.00%). Prices are tax-exclusive;
    // tax is computed on (subtotal + delivery fee) and rounded half-up to the minor unit.
    'tax' => [
        'enabled' => (bool) env('SENDIAN_TAX_ENABLED', true),
        'rate_bp' => (int) env('SENDIAN_TAX_RATE_BP', 1500),
        'label' => env('SENDIAN_TAX_LABEL', 'VAT'),
        'registration_number' => env('SENDIAN_TAX_REGISTRATION_NUMBER'),
        'applies_to_delivery' => (bool) env('SENDIAN_TAX_ON_DELIVERY', true),
    ],

    // Delivery charge in minor units; free above the threshold when one is set.
    'delivery' => [
        'fee_minor' => (int) env('SENDIAN_DELIVERY_FEE_MINOR', 2500),
        // Empty / unset = no free-delivery threshold.
        'free_from_minor' => in_array(env('SENDIAN_DELIVERY_FREE_FROM_MINOR'), [null, ''], true)
            ? null : (int) env('SENDIAN_DELIVERY_FREE_FROM_MINOR'),
    ],

    'uploads' => [
        'document_max_kb' => (int) env('SENDIAN_DOCUMENT_MAX_KB', 5120),
        'document_mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
        'logo_max_kb' => (int) env('SENDIAN_LOGO_MAX_KB', 2048),
        'receipt_max_kb' => (int) env('SENDIAN_RECEIPT_MAX_KB', 5120),
        'product_image_max_kb' => (int) env('SENDIAN_PRODUCT_IMAGE_MAX_KB', 4096),
        'private_disk' => env('SENDIAN_PRIVATE_DISK', 'local'),
        'catalog_disk' => env('SENDIAN_CATALOG_DISK', 'public'),
    ],

    'import' => [
        'max_kb' => (int) env('SENDIAN_IMPORT_MAX_KB', 2048),
        'max_rows' => (int) env('SENDIAN_IMPORT_MAX_ROWS', 5000),
        'max_uncompressed_kb' => (int) env('SENDIAN_IMPORT_MAX_UNCOMPRESSED_KB', 51200),
        'preview_ttl_minutes' => (int) env('SENDIAN_IMPORT_PREVIEW_TTL', 60),
    ],

    'inventory' => [
        // Unpaid bank-transfer orders lose their reservation after this many minutes.
        'reservation_minutes' => (int) env('SENDIAN_RESERVATION_MINUTES', 2880),
        'low_stock_threshold' => (int) env('SENDIAN_LOW_STOCK_THRESHOLD', 20),
        'expiry_warning_days' => (int) env('SENDIAN_EXPIRY_WARNING_DAYS', 90),
    ],

    'staff' => [
        // Two-factor authentication is mandatory for staff in production.
        'require_two_factor' => (bool) env('SENDIAN_STAFF_REQUIRE_2FA', env('APP_ENV', 'production') === 'production'),
    ],

    // Reverse proxies / load balancers whose X-Forwarded-* headers are trusted: "*" or a comma-separated list.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    'show_demo_banner' => (bool) env('SENDIAN_DEMO', false),
];

<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Pharmacy;
use App\Models\StaffNotification;

class StaffNotifier
{
    /** @param array<string, mixed> $data */
    public static function notify(string $type, string $permission, string $url, array $data = [], ?Pharmacy $pharmacy = null, ?Order $order = null): StaffNotification
    {
        return StaffNotification::create([
            'type' => $type,
            'permission' => $permission,
            'url' => $url,
            'data' => $data,
            'pharmacy_id' => $pharmacy?->id,
            'order_id' => $order?->id,
        ]);
    }
}

<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\PharmacyDocument;
use App\Models\TransferSubmission;
use App\Models\User;

/** Record ownership: a pharmacy user reaches only its own pharmacy's records; staff need the matching permission. */
class OwnershipPolicy
{
    public function viewOrder(User $user, Order $order): bool
    {
        return $user->isPharmacy() ? $user->pharmacy_id === $order->pharmacy_id : $user->hasPermission('orders.view');
    }

    public function viewInvoice(User $user, Invoice $invoice): bool
    {
        return $user->isPharmacy() ? $user->pharmacy_id === $invoice->pharmacy_id : ($user->hasPermission('orders.view') || $user->hasPermission('payments.view'));
    }

    public function viewDocument(User $user, PharmacyDocument $document): bool
    {
        return $user->isPharmacy() ? $user->pharmacy_id === $document->pharmacy_id : $user->hasPermission('pharmacies.review');
    }

    public function viewReceipt(User $user, TransferSubmission $submission): bool
    {
        return $user->isPharmacy() ? $user->pharmacy_id === $submission->pharmacy_id : $user->hasPermission('payments.view');
    }
}

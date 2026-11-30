<?php

namespace App\Http\Controllers\Staff;

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PharmacyStatus;
use App\Http\Controllers\Controller;
use App\Models\FinanceItem;
use App\Models\InventoryBatch;
use App\Models\Order;
use App\Models\Pharmacy;
use App\Models\StaffNotification;
use App\Models\TransferSubmission;
use App\Services\ReceivablesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, ReceivablesService $receivables): View
    {
        $user = $request->user();
        $today = now(config('sendian.timezone'))->toDateString();
        $cards = [];
        // Every counter links to the queue filtered the same way the counter was computed.
        if ($user->hasPermission('pharmacies.review')) {
            $cards[] = ['label' => __('Applications pending review'), 'count' => Pharmacy::where('status', PharmacyStatus::PendingReview)->count(), 'url' => route('staff.pharmacies.index', ['status' => 'pending_review']), 'tone' => 'amber'];
            $cards[] = ['label' => __('Waiting for corrections'), 'count' => Pharmacy::where('status', PharmacyStatus::ChangesRequested)->count(), 'url' => route('staff.pharmacies.index', ['status' => 'changes_requested']), 'tone' => 'sky'];
        }
        if ($user->hasPermission('orders.manage')) {
            $cards[] = ['label' => __('New orders'), 'count' => Order::where('fulfillment_status', FulfillmentStatus::Placed)->count(), 'url' => route('staff.orders.index', ['fulfillment' => 'placed']), 'tone' => 'amber'];
            $cards[] = ['label' => __('Being prepared'), 'count' => Order::whereIn('fulfillment_status', [FulfillmentStatus::Confirmed, FulfillmentStatus::Preparing])->count(), 'url' => route('staff.orders.index', ['fulfillment' => 'in_progress']), 'tone' => 'indigo'];
            $cards[] = ['label' => __('Orders needing attention'), 'count' => Order::where('needs_attention', true)->count(), 'url' => route('staff.orders.index', ['attention' => 1]), 'tone' => 'rose'];
        }
        if ($user->hasPermission('payments.manage')) {
            $cards[] = ['label' => __('Transfers to review'), 'count' => TransferSubmission::where('status', 'submitted')->count(), 'url' => route('staff.transfers.index', ['status' => 'submitted']), 'tone' => 'amber'];
            $cards[] = ['label' => __('Cash to collect'), 'count' => Order::where('payment_method', PaymentMethod::Cod)->whereIn('fulfillment_status', [FulfillmentStatus::Dispatched, FulfillmentStatus::Delivered])->whereColumn('paid_minor', '<', 'total_minor')->count(), 'url' => route('staff.cod.index'), 'tone' => 'indigo'];
            $cards[] = ['label' => __('Finance items to resolve'), 'count' => FinanceItem::where('status', 'open')->count(), 'url' => route('staff.finance-items.index', ['status' => 'open']), 'tone' => 'rose'];
        }
        if ($user->hasPermission('inventory.manage')) {
            $cards[] = ['label' => __('Low stock products'), 'count' => InventoryController::lowStockQuery()->count(), 'url' => route('staff.inventory.index', ['view' => 'low']), 'tone' => 'orange'];
            $cards[] = ['label' => __('Batches approaching expiry'), 'count' => InventoryBatch::whereNull('quarantined_at')->where('quantity_on_hand', '>', 0)->whereDate('expiry_date', '>', $today)->whereDate('expiry_date', '<=', now(config('sendian.timezone'))->addDays((int) config('sendian.inventory.expiry_warning_days'))->toDateString())->count(), 'url' => route('staff.inventory.index', ['view' => 'expiring']), 'tone' => 'amber'];
            $cards[] = ['label' => __('Expired batches with stock'), 'count' => InventoryBatch::where('quantity_on_hand', '>', 0)->whereDate('expiry_date', '<=', $today)->count(), 'url' => route('staff.inventory.index', ['view' => 'expired']), 'tone' => 'rose'];
        }

        return view('staff.dashboard', [
            'cards' => $cards,
            'balances' => $user->hasPermission('payments.view') ? $receivables->balances() : null,
            'notifications' => StaffNotification::whereNull('read_at')->whereIn('permission', $user->staff_role->permissions())->latest('id')->limit(6)->get(),
        ]);
    }

    public function notifications(Request $request): View
    {
        $items = StaffNotification::whereIn('permission', $request->user()->staff_role->permissions())
            ->when($request->query('filter') === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->latest('id')->paginate(20)->withQueryString();

        return view('staff.notifications', ['items' => $items]);
    }

    public function openNotification(Request $request, StaffNotification $notification): RedirectResponse
    {
        abort_unless($request->user()->hasPermission($notification->permission), 403);
        if ($notification->read_at === null) {
            $notification->update(['read_at' => now(), 'read_by' => $request->user()->id]);
        }

        return redirect($notification->url);
    }

    public function readAll(Request $request): RedirectResponse
    {
        StaffNotification::whereNull('read_at')->whereIn('permission', $request->user()->staff_role->permissions())
            ->update(['read_at' => now(), 'read_by' => $request->user()->id]);

        return back()->with('status', __('All notifications were marked as read.'));
    }
}

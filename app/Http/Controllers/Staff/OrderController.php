<?php

namespace App\Http\Controllers\Staff;

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'fulfillment' => ['nullable', Rule::in(array_merge(array_column(FulfillmentStatus::cases(), 'value'), ['in_progress']))],
            'payment' => ['nullable', Rule::enum(PaymentStatus::class)],
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'attention' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
        ]);
        $orders = Order::query()->with('pharmacy:id,name')
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('reference', 'ilike', '%'.trim($v).'%')->orWhereHas('pharmacy', fn ($p) => $p->where('name', 'ilike', '%'.trim($v).'%'))))
            ->when($f['fulfillment'] ?? null, fn ($q, $v) => $v === 'in_progress' ? $q->whereIn('fulfillment_status', ['confirmed', 'preparing']) : $q->where('fulfillment_status', $v))
            ->when($f['payment'] ?? null, fn ($q, $v) => $q->where('payment_status', $v))
            ->when($f['method'] ?? null, fn ($q, $v) => $q->where('payment_method', $v))
            ->when($f['attention'] ?? null, fn ($q) => $q->where('needs_attention', true))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->latest('id')->paginate(20)->withQueryString();

        return view('staff.orders.index', ['orders' => $orders, 'filters' => $f]);
    }

    public function show(Order $order): View
    {
        $order->load(['pharmacy', 'items.allocations.batch', 'invoice.creditNotes', 'transferSubmissions', 'payments.recorder:id,name', 'returns.items.orderItem', 'returns.inspector:id,name', 'returns.creditNote', 'refunds']);

        return view('staff.orders.show', ['order' => $order, 'timeline' => $order->events()->with('actor:id,name')->get()]);
    }

    public function transition(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', Rule::in(['confirmed', 'preparing', 'dispatched', 'delivered', 'cancelled'])],
            'reason' => ['required_if:to,cancelled', 'nullable', 'string', 'max:500'],
        ], [], ['reason' => __('Reason')]);
        match ($data['to']) {
            'confirmed' => $orders->confirm($order, $request->user()),
            'preparing' => $orders->startPreparing($order, $request->user()),
            'dispatched' => $orders->dispatch($order, $request->user()),
            'delivered' => $orders->deliver($order, $request->user()),
            'cancelled' => $orders->cancel($order, $data['reason'], $request->user()),
            default => abort(422),
        };

        return redirect()->route('staff.orders.show', $order)->with('status', __('The order was updated.'));
    }

    public function storeReturn(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.allocation_id' => ['required', 'integer'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'lines.*.disposition' => ['required', Rule::in(['restock', 'quarantine', 'discard'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $lines = array_map(fn ($l) => ['allocation_id' => (int) $l['allocation_id'], 'quantity' => (int) ($l['quantity'] ?? 0), 'disposition' => $l['disposition']], array_values($data['lines']));
        $orders->recordReturn($order, $lines, $data['note'] ?? null, $request->user());

        return redirect()->route('staff.orders.show', $order)->with('status', __('The return was recorded.'));
    }
}

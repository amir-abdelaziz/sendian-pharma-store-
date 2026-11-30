<?php

namespace App\Http\Controllers\Pharmacy;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\TransferSubmission;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\PrivateFiles;
use App\Services\ReceivablesService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $orders = Order::where('pharmacy_id', $request->user()->pharmacy_id)
            ->when($request->query('q'), fn ($q, $v) => $q->where('reference', 'ilike', '%'.$v.'%'))
            ->latest('id')->paginate(15)->withQueryString();

        return view('pharmacy.orders.index', ['orders' => $orders]);
    }

    public function show(Order $order): View
    {
        Gate::authorize('view-order', $order);
        $order->load(['items', 'invoice', 'transferSubmissions' => fn ($q) => $q->latest('id'), 'payments' => fn ($q) => $q->where('status', 'posted')]);

        return view('pharmacy.orders.show', [
            'order' => $order,
            'timeline' => $order->events()->where('customer_visible', true)->get(),
        ]);
    }

    public function submitTransfer(Request $request, Order $order, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('view-order', $order);
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:120'],
            'amount' => ['nullable', 'string', 'max:20', function ($attribute, $value, $fail) {
                if (Money::tryParse($value) === null || Money::tryParse($value) <= 0) {
                    $fail(__('Enter a valid amount.'));
                }
            }],
            'receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.config('sendian.uploads.receipt_max_kb')],
        ], [], ['reference' => __('Transfer reference'), 'receipt' => __('Receipt'), 'amount' => __('Amount transferred')]);
        $payments->submitTransfer($order, $request->user(), trim($data['reference']), isset($data['amount']) ? Money::parse($data['amount']) : null, $request->file('receipt'));

        return redirect()->route('pharmacy.orders.show', $order)->with('status', __('Thank you. Your transfer details were sent for review.'));
    }

    public function cancel(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        Gate::authorize('view-order', $order);
        $orders->cancel($order, __('Cancelled by the pharmacy'), $request->user());

        return redirect()->route('pharmacy.orders.show', $order)->with('status', __('The order was cancelled.'));
    }

    public function receipt(TransferSubmission $submission, PrivateFiles $files): StreamedResponse
    {
        Gate::authorize('view-receipt', $submission);
        abort_unless($submission->receipt_path !== null, 404);

        return $files->download($submission->receipt_path, $submission->receipt_name ?? 'receipt', $submission->receipt_mime ?? 'application/octet-stream', true);
    }

    public function invoices(Request $request): View
    {
        $invoices = Invoice::where('pharmacy_id', $request->user()->pharmacy_id)->with('order:id,reference')
            ->withSum('allocations as settled_minor', 'amount_minor')->latest('id')->paginate(15);

        return view('pharmacy.invoices.index', ['invoices' => $invoices]);
    }

    public function invoice(Invoice $invoice): View
    {
        Gate::authorize('view-invoice', $invoice);
        $invoice->load(['order', 'creditNotes']);

        return view('invoices.show', ['invoice' => $invoice, 'settled' => $invoice->settledMinor()]);
    }

    public function statement(Request $request, ReceivablesService $receivables): View
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $pharmacy = $request->user()->pharmacy;

        return view('pharmacy.statement', [
            'pharmacy' => $pharmacy,
            'balances' => $receivables->balances($pharmacy),
            'lines' => $receivables->statement($pharmacy, $data['from'] ?? null, $data['to'] ?? null),
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
        ]);
    }
}

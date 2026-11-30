<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\CreditNote;
use App\Models\FinanceItem;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Pharmacy;
use App\Services\Audit;
use App\Services\ReceivablesService;
use App\Services\SpreadsheetService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceivablesController extends Controller
{
    public function __construct(private ReceivablesService $receivables) {}

    public function index(Request $request): View
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'only' => ['nullable', Rule::in(['owing', 'credit'])]]);
        $pharmacies = $this->balanceQuery()
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where('pharmacies.name', 'ilike', '%'.trim($v).'%'))
            ->when(($f['only'] ?? null) === 'owing', fn ($q) => $q->havingRaw('COALESCE(inv.total,0) - COALESCE(al.total,0) > 0'))
            ->when(($f['only'] ?? null) === 'credit', fn ($q) => $q->havingRaw('COALESCE(pay.total,0) + COALESCE(cn.total,0) - COALESCE(al.total,0) - COALESCE(rf.total,0) > 0'))
            ->orderBy('pharmacies.name')->paginate(25)->withQueryString();

        return view('staff.receivables.index', ['pharmacies' => $pharmacies, 'totals' => $this->receivables->balances(), 'filters' => $f]);
    }

    /** One row per pharmacy with the same figures ReceivablesService::balances() returns. */
    private function balanceQuery()
    {
        $sum = fn (string $table, string $col, string $where = '') => DB::raw("(SELECT pharmacy_id, SUM({$col}) AS total FROM {$table} {$where} GROUP BY pharmacy_id)");

        return Pharmacy::query()
            ->leftJoinSub('SELECT pharmacy_id, SUM(total_minor) AS total FROM invoices GROUP BY pharmacy_id', 'inv', 'inv.pharmacy_id', '=', 'pharmacies.id')
            ->leftJoinSub("SELECT pharmacy_id, SUM(amount_minor) AS total FROM payments WHERE status = 'posted' GROUP BY pharmacy_id", 'pay', 'pay.pharmacy_id', '=', 'pharmacies.id')
            ->leftJoinSub('SELECT pharmacy_id, SUM(amount_minor) AS total FROM credit_notes GROUP BY pharmacy_id', 'cn', 'cn.pharmacy_id', '=', 'pharmacies.id')
            ->leftJoinSub('SELECT pharmacy_id, SUM(amount_minor) AS total FROM refunds GROUP BY pharmacy_id', 'rf', 'rf.pharmacy_id', '=', 'pharmacies.id')
            ->leftJoinSub('SELECT i.pharmacy_id, SUM(a.amount_minor) AS total FROM allocations a JOIN invoices i ON i.id = a.invoice_id WHERE a.reversed_at IS NULL GROUP BY i.pharmacy_id', 'al', 'al.pharmacy_id', '=', 'pharmacies.id')
            ->select('pharmacies.id', 'pharmacies.name', 'pharmacies.status')
            ->selectRaw('COALESCE(inv.total,0) AS invoiced_minor, COALESCE(pay.total,0) AS paid_minor, COALESCE(cn.total,0) AS credited_minor, COALESCE(rf.total,0) AS refunded_minor')
            ->selectRaw('COALESCE(inv.total,0) - COALESCE(al.total,0) AS outstanding_minor')
            ->selectRaw('COALESCE(pay.total,0) + COALESCE(cn.total,0) - COALESCE(al.total,0) - COALESCE(rf.total,0) AS unapplied_minor')
            ->groupBy('pharmacies.id', 'pharmacies.name', 'pharmacies.status', 'inv.total', 'pay.total', 'cn.total', 'rf.total', 'al.total');
    }

    public function show(Request $request, Pharmacy $pharmacy): View
    {
        $f = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return view('staff.receivables.show', [
            'pharmacy' => $pharmacy,
            'balances' => $this->receivables->balances($pharmacy),
            'lines' => $this->receivables->statement($pharmacy, $f['from'] ?? null, $f['to'] ?? null),
            'filters' => $f,
            'invoices' => Invoice::where('pharmacy_id', $pharmacy->id)->with(['order:id,reference', 'creditNotes'])->withSum('allocations as settled_minor', 'amount_minor')->latest('id')->get(),
            'payments' => Payment::where('pharmacy_id', $pharmacy->id)->where('status', 'posted')->with('order:id,reference')->latest('id')->get()->filter(fn (Payment $p) => $p->unappliedMinor() > 0),
            'credits' => CreditNote::where('pharmacy_id', $pharmacy->id)->with('invoice:id,number')->latest('id')->get()->filter(fn (CreditNote $c) => $c->unappliedMinor() > 0),
            'returns' => OrderReturn::whereHas('order', fn ($q) => $q->where('pharmacy_id', $pharmacy->id))->doesntHave('creditNote')->with('order:id,reference')->get(),
        ]);
    }

    public function creditNote(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20', PaymentController::moneyRule()],
            'reason' => ['required', 'string', 'max:500'],
            'order_return_id' => ['nullable', 'integer', Rule::exists('order_returns', 'id')->where('order_id', $invoice->order_id)],
        ], [], ['amount' => __('Credit amount'), 'reason' => __('Reason')]);
        $this->receivables->issueCreditNote($invoice, Money::parse($data['amount']), $data['reason'], $request->user(), isset($data['order_return_id']) ? OrderReturn::find($data['order_return_id']) : null);

        return back()->with('status', __('The credit note was issued.'));
    }

    public function allocate(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'source' => ['required', 'regex:/^(payment|credit):\d+$/'],
            'amount' => ['required', 'string', 'max:20', PaymentController::moneyRule()],
        ], [], ['source' => __('Payment or credit'), 'amount' => __('Amount')]);
        [$kind, $id] = explode(':', $data['source']);
        $this->receivables->allocate($invoice, $kind === 'payment' ? Payment::findOrFail($id) : null, $kind === 'credit' ? CreditNote::findOrFail($id) : null, Money::parse($data['amount']), $request->user());

        return back()->with('status', __('The amount was applied to the invoice.'));
    }

    public function refund(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'source' => ['required', 'regex:/^(payment|credit):\d+$/'],
            'amount' => ['required', 'string', 'max:20', PaymentController::moneyRule()],
            'method' => ['required', Rule::in(['bank_transfer', 'cash'])],
            'reference' => ['required', 'string', 'max:120'],
            'refunded_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'uuid'],
        ], [], ['amount' => __('Refund amount'), 'reference' => __('Refund reference'), 'refunded_on' => __('Refund date')]);
        [$kind, $id] = explode(':', $data['source']);
        $this->receivables->refund($kind === 'payment' ? Payment::findOrFail($id) : null, $kind === 'credit' ? CreditNote::findOrFail($id) : null, Money::parse($data['amount']), $data['method'], $data['reference'], $data['refunded_on'], $data['idempotency_key'], $request->user(), $data['note'] ?? null);

        return back()->with('status', __('The refund was recorded.'));
    }

    public function financeItems(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(['open', 'resolved'])]])['status'] ?? 'open';

        return view('staff.receivables.finance-items', [
            'items' => FinanceItem::where('status', $status)->with(['pharmacy:id,name', 'order:id,reference', 'payment', 'transferSubmission', 'resolver:id,name'])->latest('id')->paginate(20)->withQueryString(),
            'status' => $status,
        ]);
    }

    public function resolveFinanceItem(Request $request, FinanceItem $item): RedirectResponse
    {
        $data = $request->validate([
            'resolution' => ['required', Rule::in(['refunded', 'kept_as_credit', 'applied_to_invoice', 'no_funds_received', 'other'])],
            'note' => ['required', 'string', 'max:500'],
        ], [], ['note' => __('Resolution note')]);
        $this->receivables->resolveFinanceItem($item, $data['resolution'], $data['note'], $request->user());

        return back()->with('status', __('The item was resolved.'));
    }

    public function exports(): View
    {
        return view('staff.receivables.exports', ['pharmacies' => Pharmacy::orderBy('name')->get(['id', 'name'])]);
    }

    public function export(Request $request, SpreadsheetService $sheets): StreamedResponse
    {
        $f = $request->validate([
            'report' => ['required', Rule::in(['invoices', 'payments', 'balances', 'statement', 'orders'])],
            'format' => ['required', Rule::in(['xlsx', 'csv'])],
            'pharmacy_id' => ['nullable', 'integer', 'exists:pharmacies,id', 'required_if:report,statement'],
            'payment_status' => ['nullable', Rule::in(['paid', 'unpaid'])],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
        ], [], ['pharmacy_id' => __('Pharmacy')]);
        $name = 'sendian-'.$f['report'].'-'.now()->format('Ymd-His');
        Audit::log('export.downloaded', null, null, $f);
        $pharmacy = isset($f['pharmacy_id']) ? Pharmacy::find($f['pharmacy_id']) : null;
        $from = $f['from'] ?? null;
        $to = $f['to'] ?? null;

        switch ($f['report']) {
            case 'invoices':
                $rows = Invoice::query()->with(['pharmacy:id,name', 'order:id,reference'])->withSum('allocations as settled_minor', 'amount_minor')
                    ->when($pharmacy, fn ($q) => $q->where('pharmacy_id', $pharmacy->id))
                    ->when($from, fn ($q) => $q->whereDate('issued_on', '>=', $from))->when($to, fn ($q) => $q->whereDate('issued_on', '<=', $to))
                    ->orderBy('id')->lazy()
                    ->filter(fn (Invoice $i) => match ($f['payment_status'] ?? null) {
                        'paid' => $i->total_minor - (int) $i->settled_minor <= 0,
                        'unpaid' => $i->total_minor - (int) $i->settled_minor > 0,
                        default => true,
                    })
                    ->map(fn (Invoice $i) => [$i->number, $i->issued_on->toDateString(), $i->pharmacy->name, $i->order->reference, $i->currency, $i->subtotal_minor, $i->delivery_fee_minor, $i->tax_minor, $i->total_minor, (int) $i->settled_minor, $i->total_minor - (int) $i->settled_minor]);

                return $sheets->download($name, $f['format'], ['invoice', 'issued_on', 'pharmacy', 'order', 'currency', 'subtotal', 'delivery', 'tax', 'total', 'settled', 'outstanding'], $rows, [5, 6, 7, 8, 9, 10]);
            case 'payments':
                $rows = Payment::query()->with(['pharmacy:id,name', 'order:id,reference'])
                    ->when($pharmacy, fn ($q) => $q->where('pharmacy_id', $pharmacy->id))
                    ->when($from, fn ($q) => $q->whereDate('received_on', '>=', $from))->when($to, fn ($q) => $q->whereDate('received_on', '<=', $to))
                    ->orderBy('id')->lazy()
                    ->map(fn (Payment $p) => [$p->id, $p->received_on->toDateString(), $p->pharmacy->name, $p->order?->reference, $p->method, $p->reference, $p->currency, $p->amount_minor, $p->status]);

                return $sheets->download($name, $f['format'], ['payment_id', 'received_on', 'pharmacy', 'order', 'method', 'reference', 'currency', 'amount', 'status'], $rows, [7]);
            case 'balances':
                $rows = $this->balanceQuery()->when($pharmacy, fn ($q) => $q->where('pharmacies.id', $pharmacy->id))->orderBy('pharmacies.name')->get()
                    ->map(fn ($p) => [$p->name, (int) $p->invoiced_minor, (int) $p->paid_minor, (int) $p->credited_minor, (int) $p->refunded_minor, (int) $p->outstanding_minor, (int) $p->unapplied_minor]);

                return $sheets->download($name, $f['format'], ['pharmacy', 'invoiced', 'paid', 'credited', 'refunded', 'outstanding', 'unapplied_credit'], $rows, [1, 2, 3, 4, 5, 6]);
            case 'statement':
                $rows = $this->receivables->statement($pharmacy, $from, $to)
                    ->map(fn ($l) => [$l['date'], $l['type'], $l['reference'], $l['order_reference'], $l['description'], $l['debit_minor'], $l['credit_minor'], $l['balance_minor']]);

                return $sheets->download($name, $f['format'], ['date', 'type', 'reference', 'order', 'description', 'debit', 'credit', 'balance'], $rows, [5, 6, 7]);
            default:
                $rows = Order::query()->with('pharmacy:id,name')
                    ->when($pharmacy, fn ($q) => $q->where('pharmacy_id', $pharmacy->id))
                    ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to))
                    ->when(($f['payment_status'] ?? null) === 'paid', fn ($q) => $q->whereColumn('paid_minor', '>=', 'total_minor'))
                    ->when(($f['payment_status'] ?? null) === 'unpaid', fn ($q) => $q->whereColumn('paid_minor', '<', 'total_minor'))
                    ->orderBy('id')->lazy()
                    ->map(fn ($o) => [$o->reference, $o->created_at->toDateString(), $o->pharmacy->name, $o->payment_method->value, $o->fulfillment_status->value, $o->payment_status->value, $o->currency, $o->total_minor, $o->paid_minor, $o->refunded_minor]);

                return $sheets->download($name, $f['format'], ['order', 'placed_on', 'pharmacy', 'payment_method', 'fulfillment', 'payment', 'currency', 'total', 'paid', 'refunded'], $rows, [7, 8, 9]);
        }
    }
}

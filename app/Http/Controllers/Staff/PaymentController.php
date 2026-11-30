<?php

namespace App\Http\Controllers\Staff;

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\TransferSubmission;
use App\Services\PaymentService;
use App\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public static function moneyRule(): Closure
    {
        return function ($attribute, $value, $fail) {
            $minor = Money::tryParse($value);
            if ($minor === null || $minor <= 0) {
                $fail(__('Enter a valid amount, for example 12.50.'));
            }
        };
    }

    public function transfers(Request $request): View
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(['submitted', 'accepted', 'rejected'])], 'q' => ['nullable', 'string', 'max:100']]);
        $items = TransferSubmission::query()->with(['order:id,reference,total_minor,paid_minor,fulfillment_status', 'pharmacy:id,name'])
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('reference', 'ilike', '%'.trim($v).'%')->orWhereHas('order', fn ($o) => $o->where('reference', 'ilike', '%'.trim($v).'%'))))
            ->latest('id')->paginate(20)->withQueryString();

        return view('staff.transfers.index', ['items' => $items, 'filters' => $f]);
    }

    public function showTransfer(TransferSubmission $submission): View
    {
        $submission->load(['order.pharmacy', 'order.payments', 'reviewer:id,name', 'payment']);

        return view('staff.transfers.show', ['submission' => $submission, 'order' => $submission->order]);
    }

    public function reviewTransfer(Request $request, TransferSubmission $submission): RedirectResponse
    {
        $decision = $request->validate(['decision' => ['required', Rule::in(['accept', 'reject'])]])['decision'];
        if ($decision === 'accept') {
            $data = $request->validate([
                'amount' => ['required', 'string', 'max:20', self::moneyRule()],
                'reference' => ['required', 'string', 'max:120'],
                'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
                'message' => ['nullable', 'string', 'max:500'],
            ], [], ['amount' => __('Amount received'), 'reference' => __('Bank reference'), 'received_on' => __('Date received')]);
            $this->payments->acceptTransfer($submission, Money::parse($data['amount']), $data['reference'], $data['received_on'], $request->user(), $data['message'] ?? null);

            return redirect()->route('staff.transfers.show', $submission)->with('status', __('The payment was posted.'));
        }
        $data = $request->validate(['message' => ['required', 'string', 'max:500']], [], ['message' => __('Explanation shown to the pharmacy')]);
        $this->payments->rejectTransfer($submission, $data['message'], $request->user());

        return redirect()->route('staff.transfers.show', $submission)->with('status', __('The submission was rejected.'));
    }

    public function cod(Request $request): View
    {
        $orders = Order::where('payment_method', PaymentMethod::Cod)
            ->whereIn('fulfillment_status', [FulfillmentStatus::Dispatched, FulfillmentStatus::Delivered])
            ->when($request->query('show') !== 'all', fn ($q) => $q->whereColumn('paid_minor', '<', 'total_minor'))
            ->with('pharmacy:id,name,phone')->latest('dispatched_at')->paginate(20)->withQueryString();

        return view('staff.cod.index', ['orders' => $orders]);
    }

    public function collect(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20', self::moneyRule()],
            'reference' => ['required', 'string', 'max:120'],
            'collected_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'collected_by' => ['required', 'string', 'max:150'],
            'idempotency_key' => ['required', 'uuid'],
        ], [], ['amount' => __('Amount collected'), 'reference' => __('Collection reference'), 'collected_on' => __('Collection date'), 'collected_by' => __('Collected by')]);
        $this->payments->recordCodCollection($order, Money::parse($data['amount']), $data['reference'], $data['collected_on'], $data['collected_by'], $data['idempotency_key'], $request->user());

        return back()->with('status', __('The cash collection was recorded.'));
    }

    public function reverse(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => __('Reason')]);
        $this->payments->reversePayment($payment, $data['reason'], $request->user());

        return back()->with('status', __('The payment was reversed.'));
    }
}

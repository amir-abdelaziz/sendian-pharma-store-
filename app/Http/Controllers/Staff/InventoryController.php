<?php

namespace App\Http\Controllers\Staff;

use App\Enums\MovementType;
use App\Http\Controllers\Controller;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\OrderAllocation;
use App\Models\Product;
use App\Services\InventoryService;
use App\Support\Text;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryController extends Controller
{
    /**
     * Published products whose saleable stock is at or below the threshold.
     *
     * @return Builder<Product>
     */
    public static function lowStockQuery(): Builder
    {
        $today = now(config('sendian.timezone'))->toDateString();

        return Product::query()->published()->whereRaw(
            '(SELECT COALESCE(SUM(b.quantity_on_hand - b.quantity_reserved), 0) FROM inventory_batches b WHERE b.product_id = products.id AND b.quarantined_at IS NULL AND b.expiry_date > ?) <= ?',
            [$today, (int) config('sendian.inventory.low_stock_threshold')]
        );
    }

    public function index(Request $request): View
    {
        $f = $request->validate(['view' => ['nullable', Rule::in(['all', 'low', 'expiring', 'expired', 'quarantined'])], 'q' => ['nullable', 'string', 'max:100']]);
        $view = $f['view'] ?? 'all';
        $today = now(config('sendian.timezone'))->toDateString();
        if ($view === 'low') {
            $products = self::lowStockQuery()->select('products.*')->withAvailability()->with('manufacturer:id,name')->orderBy('name')->paginate(25)->withQueryString();

            return view('staff.inventory.index', ['view' => $view, 'filters' => $f, 'products' => $products, 'batches' => null]);
        }
        $batches = InventoryBatch::query()->with('product:id,name,barcode,unit')
            ->when($f['q'] ?? null, function ($q, $v) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], Text::normalize($v)).'%';
                $q->where(fn ($q) => $q->where('batch_number', 'ilike', '%'.trim($v).'%')
                    ->orWhereHas('product', fn ($p) => $p->where('name_search', 'like', $like)->orWhere('barcode', 'like', trim($v).'%')));
            })
            ->when($view === 'expiring', fn ($q) => $q->whereNull('quarantined_at')->where('quantity_on_hand', '>', 0)->whereDate('expiry_date', '>', $today)
                ->whereDate('expiry_date', '<=', now(config('sendian.timezone'))->addDays((int) config('sendian.inventory.expiry_warning_days'))->toDateString()))
            ->when($view === 'expired', fn ($q) => $q->where('quantity_on_hand', '>', 0)->whereDate('expiry_date', '<=', $today))
            ->when($view === 'quarantined', fn ($q) => $q->whereNotNull('quarantined_at'))
            ->orderBy('expiry_date')->orderBy('id')->paginate(25)->withQueryString();

        return view('staff.inventory.index', ['view' => $view, 'filters' => $f, 'batches' => $batches, 'products' => null]);
    }

    public function create(Request $request): View
    {
        return view('staff.inventory.receive', ['product' => $request->query('product') ? Product::find($request->query('product')) : null]);
    }

    public function store(Request $request, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'barcode' => ['required', 'string', 'max:64', 'exists:products,barcode'],
            'batch_number' => ['required', 'string', 'max:80'],
            'expiry_date' => ['required', 'date_format:Y-m-d', 'after:today'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'location' => ['nullable', 'string', 'max:80'],
            'reason' => ['nullable', 'string', 'max:200'],
        ], ['barcode.exists' => __('No product has this barcode.')], ['barcode' => __('Barcode'), 'batch_number' => __('Batch number'), 'expiry_date' => __('Expiry date'), 'quantity' => __('Quantity')]);
        $batch = $inventory->receive(Product::where('barcode', $data['barcode'])->firstOrFail(), $data['batch_number'], $data['expiry_date'], (int) $data['quantity'], $data['location'] ?? null, $request->user(), $data['reason'] ?? __('Stock receipt'));

        return redirect()->route('staff.inventory.show', $batch)->with('status', __('The stock was received.'));
    }

    public function show(InventoryBatch $batch): View
    {
        $batch->load('product');

        return view('staff.inventory.show', [
            'batch' => $batch,
            'movements' => InventoryMovement::where('inventory_batch_id', $batch->id)->with(['actor:id,name', 'order:id,reference'])->latest('id')->paginate(20),
            // Trace: which orders / pharmacies this batch went to.
            'trace' => OrderAllocation::where('inventory_batch_id', $batch->id)->whereIn('status', ['reserved', 'dispatched'])
                ->with(['order:id,reference,pharmacy_id,dispatched_at,fulfillment_status', 'order.pharmacy:id,name,phone'])->latest('id')->limit(200)->get(),
        ]);
    }

    public function update(Request $request, InventoryBatch $batch, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['adjust', 'quarantine', 'release', 'location'])],
            'quantity' => ['required_if:action,adjust', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'reason' => ['required_unless:action,location', 'nullable', 'string', 'max:200'],
            'location' => ['nullable', 'string', 'max:80'],
        ], [], ['quantity' => __('Counted quantity'), 'reason' => __('Reason')]);
        match ($data['action']) {
            'adjust' => $inventory->adjust($batch, (int) $data['quantity'], $data['reason'], $request->user()),
            'quarantine' => $inventory->quarantine($batch, $data['reason'], $request->user()),
            'release' => $inventory->releaseFromQuarantine($batch, $data['reason'], $request->user()),
            'location' => $batch->update(['location' => $data['location'] ?? null]),
            default => abort(422),
        };

        return redirect()->route('staff.inventory.show', $batch)->with('status', __('The batch was updated.'));
    }

    public function movements(Request $request): View
    {
        $f = $request->validate(['type' => ['nullable', Rule::enum(MovementType::class)], 'q' => ['nullable', 'string', 'max:100'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $movements = InventoryMovement::query()->with(['batch:id,batch_number', 'product:id,name,barcode', 'actor:id,name', 'order:id,reference'])
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->whereHas('product', fn ($p) => $p->where('name_search', 'like', '%'.Text::normalize($v).'%')->orWhere('barcode', 'like', trim($v).'%')))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->latest('id')->paginate(30)->withQueryString();

        return view('staff.inventory.movements', ['movements' => $movements, 'filters' => $f]);
    }
}

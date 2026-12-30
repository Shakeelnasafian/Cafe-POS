<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSaleRequest;
use App\Models\Sale;
use App\Models\Setting;
use App\Services\SaleService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class SaleController extends Controller
{
    public function __construct(private SaleService $sales) {}

    public function index(Request $request)
    {
        $filter = $request->validate([
            'from' => 'nullable|date', 'to' => 'nullable|date', 'search' => 'nullable|string|max:100',
            'status' => 'nullable|in:completed,pending,cancelled', 'review' => 'nullable|boolean',
        ]);
        $page = Sale::with('cashier:id,name')->withCount('items')
            ->when($filter['from'] ?? null, fn ($q, $v) => $q->where('business_date', '>=', $v))
            ->when($filter['to'] ?? null, fn ($q, $v) => $q->where('business_date', '<=', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['review'] ?? false, fn ($q) => $q->whereNotNull('review_note'))
            ->when($filter['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('invoice_no', 'like', "%$v%")
                ->orWhere('offline_ref', 'like', "%$v%")->orWhere('customer_name', 'like', "%$v%")->orWhere('customer_phone', 'like', "%$v%")))
            ->orderByDesc('sold_at')->orderByDesc('id')->paginate(30);

        return $page->through(fn ($sale) => $this->present($sale));
    }

    public function show(Sale $sale)
    {
        return ['data' => $this->present($sale->load('items', 'cashier:id,name', 'canceller:id,name'))];
    }

    public function store(StoreSaleRequest $request)
    {
        $sale = $this->sales->create($request->validated(), $request->user());

        return response()->json(
            $this->show($sale) + ['warnings' => $this->sales->warnings],
            $sale->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function cancel(Request $request, Sale $sale)
    {
        $data = $request->validate(['reason' => 'required|string|max:255', 'food_made' => 'required|boolean']);

        return $this->show($this->sales->cancel($sale, $request->user(), $data['reason'], $data['food_made']));
    }

    public function pdf(Request $request, Sale $sale)
    {
        $paper = $request->validate(['paper' => 'nullable|in:58mm,80mm,a6,a5,a4'])['paper'] ?? Setting::read('paper_size');
        $sale->load('items', 'cashier:id,name');
        $roll = in_array($paper, ['58mm', '80mm'], true);
        $lines = $sale->items->sum(fn ($i) => 1 + count($i->extras ?? []) + count($i->contents ?? []) + intdiv(strlen($i->name), 18));
        $size = $roll ? [0, 0, $paper === '58mm' ? 164.4 : 226.8, 370 + $lines * 15] : $paper;

        return Pdf::loadView('pdf.bill', ['sale' => $sale, 'shop' => Setting::values(), 'roll' => $roll, 'narrow' => $paper === '58mm'])
            ->setPaper($size)->download("{$sale->invoice_no}.pdf");
    }

    private function present(Sale $sale): array
    {
        $data = $sale->toArray();
        $data['cashier'] = $sale->cashier?->name;
        $data['cancelled_by'] = $sale->relationLoaded('canceller') ? $sale->canceller?->name : null;
        unset($data['canceller']);
        // Costs and margins are for managers only.
        if (! auth()->user()->allows('finance.view')) {
            unset($data['cost_total']);
            $data['items'] = array_map(fn ($i) => array_diff_key($i, ['unit_cost' => 1]), $data['items'] ?? []);
        }

        return $data;
    }
}

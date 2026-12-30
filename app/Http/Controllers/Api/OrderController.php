<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\DeliveryArea;
use App\Models\OnlineOrder;
use App\Models\Setting;
use App\Services\OnlineOrderService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(private OnlineOrderService $orders) {}

    public function index(Request $request)
    {
        $filter = $request->validate(['past' => 'nullable|boolean']);
        $finished = ['completed', 'rejected', 'cancelled'];

        return OnlineOrder::with('handler:id,name', 'sale:id,invoice_no')
            ->when($filter['past'] ?? false, fn ($q) => $q->whereIn('status', $finished)->orderByDesc('id'), fn ($q) => $q->whereNotIn('status', $finished)->orderBy('id'))
            ->paginate(50)->through(fn ($o) => $this->present($o));
    }

    /** Asked every few seconds by each till, so it stays tiny. */
    public function waiting()
    {
        return ['waiting' => OnlineOrder::where('status', 'new')->count(), 'enabled' => (bool) Setting::read('online_enabled')];
    }

    public function accept(Request $request, OnlineOrder $order)
    {
        return ['data' => $this->present($this->orders->accept($order, $request->user()))];
    }

    public function reject(Request $request, OnlineOrder $order)
    {
        $reason = $request->validate(['reason' => 'required|string|max:255'])['reason'];

        return ['data' => $this->present($this->orders->reject($order, $request->user(), $reason))];
    }

    public function advance(Request $request, OnlineOrder $order)
    {
        return ['data' => $this->present($this->orders->advance($order, $request->user()))];
    }

    public function taking(Request $request)
    {
        $enabled = $request->validate(['enabled' => 'required|boolean'])['enabled'];
        Setting::write(['online_enabled' => $enabled]);
        ActivityLog::record('orders.taking', $enabled ? 'Turned online orders on' : 'Paused online orders');

        return $this->waiting();
    }

    public function areas()
    {
        return ['data' => DeliveryArea::orderBy('name')->get()];
    }

    public function saveArea(Request $request, ?DeliveryArea $area = null)
    {
        $area ??= new DeliveryArea;
        $area->fill($request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('delivery_areas')->ignore($area)],
            'day_charge' => 'required|numeric|min:0|max:99999',
            'night_charge' => 'required|numeric|min:0|max:99999',
            'is_active' => 'boolean',
        ]))->save();
        ActivityLog::record('area.saved', "Delivery area {$area->name}: day Rs {$area->day_charge}, night Rs {$area->night_charge}");

        return response()->json(['data' => $area], $area->wasRecentlyCreated ? 201 : 200);
    }

    public function destroyArea(DeliveryArea $area)
    {
        $area->delete();
        ActivityLog::record('area.deleted', "Deleted delivery area {$area->name}");

        return response()->noContent();
    }

    private function present(OnlineOrder $order): array
    {
        return [...$order->toArray(), 'number' => $order->number(), 'handler' => $order->handler?->name, 'invoice_no' => $order->sale?->invoice_no, 'sale' => null];
    }
}

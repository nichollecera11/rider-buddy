<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePartOrderRequest;
use App\Http\Resources\PartOrderResource;
use App\Models\Part;
use App\Models\PartOrder;
use App\Models\Seller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;


class PartOrderController extends Controller
{
    public function index(Request $request)
    {
        $orders = PartOrder::with(['seller', 'motorcycle.brand', 'items.part'])
            ->where('user_id', $request->user()->id)
            ->when($request->status, fn($q, $status) => $q->where('status', $status))
            ->latest('id')
            ->paginate(15);

        return PartOrderResource::collection($orders);
    }

    public function store(StorePartOrderRequest $request)
    {
        $fields = $request->validated();
        $user = $request->user();

        $order = DB::transaction(function () use ($fields, $user) {
            $requestedItems = collect($fields['items']);
            $partIds = $requestedItems->pluck('part_id')->all();

            $parts = Part::whereIn('id', $partIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $sellerIds = $parts->pluck('seller_id')->unique()->values();
            if ($sellerIds->count() !== 1) {
                throw ValidationException::withMessages([
                    'items' => ['All parts in a single order must belong to the same partner shop.'],
                ]);
            }

            $seller = Seller::findOrFail($sellerIds->first());
            if (!$seller->canAcceptFormalOrders()) {
                throw ValidationException::withMessages([
                    'items' => ['This is a rider listing. Contact the seller directly to arrange a meetup or swap.'],
                ]);
            }

            $subtotal = 0.0;
            $lineRows = [];

            foreach ($requestedItems as $item) {
                /** @var Part|null $part */
                $part = $parts->get($item['part_id']);
                $qty = (int) $item['quantity'];

                if ($part->isMotorcycle()) {
                    return response()->json([
                        'message' => 'Motorcycles are purchased via direct chat and meetup. Message the seller instead.',
                    ], 422);
                }

                if (!$part || $part->status !== 'available') {
                    throw ValidationException::withMessages([
                        'items' => ['One or more selected parts are currently unavailable.'],
                    ]);
                }

                if ($part->stock_quantity < $qty) {
                    throw ValidationException::withMessages([
                        'items' => ["Only {$part->stock_quantity} unit(s) of {$part->part_name} remain in stock."],
                    ]);
                }

                $unitPrice = (float) $part->price;
                $lineTotal = round($unitPrice * $qty, 2);
                $subtotal = round($subtotal + $lineTotal, 2);

                $part->decrement('stock_quantity', $qty);

                $lineRows[] = [
                    'part_id' => $part->id,
                    'part_name_snapshot' => $part->part_name,
                    'unit_price' => $unitPrice,
                    'quantity' => $qty,
                    'line_total' => $lineTotal,
                ];
            }

            $commissionRate = (float) ($seller->commission_rate ?? 5.00);
            $commissionAmount = round($subtotal * ($commissionRate / 100), 2);

            $order = PartOrder::create([
                'order_number' => 'RB-ORD-' . now()->format('Ymd') . '-' . strtoupper(Str::random(5)),
                'user_id' => $user->id,
                'seller_id' => $seller->id,
                'user_motorcycle_id' => $fields['user_motorcycle_id'] ?? null,
                'fulfillment_type' => $fields['fulfillment_type'],
                'status' => PartOrder::STATUS_PENDING,
                'subtotal' => $subtotal,
                'platform_commission_rate' => $commissionRate,
                'platform_commission_amount' => $commissionAmount,
                'total_amount' => $subtotal,
                'notes' => $fields['notes'] ?? null,
            ]);

            $order->items()->createMany($lineRows);

            return $order->load(['seller', 'motorcycle.brand', 'items.part']);
        });

        return response()->json([
            'message' => 'Part order placed successfully.',
            'data' => new PartOrderResource($order),
        ], 201);
    }

    public function show(Request $request, PartOrder $partOrder)
    {
        if ($partOrder->user_id !== $request->user()->id && !$request->user()->isAdmin()) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $partOrder->load(['seller', 'motorcycle.brand', 'items.part']);

        return response()->json([
            'data' => new PartOrderResource($partOrder),
        ], 200);
    }

    public function cancel(Request $request, PartOrder $partOrder)
    {
        if ($partOrder->user_id !== $request->user()->id && !$request->user()->isAdmin()) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        $cancelled = DB::transaction(function () use ($partOrder, $validated) {
            /** @var PartOrder $locked */
            $locked = PartOrder::with('items')
                ->where('id', $partOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$locked->canBeCancelledByRider()) {
                return null;
            }

            foreach ($locked->items as $item) {
                if ($item->part_id) {
                    Part::where('id', $item->part_id)->increment('stock_quantity', $item->quantity);
                }
            }

            $locked->update([
                'status' => PartOrder::STATUS_CANCELLED,
                'cancelled_reason' => $validated['reason'] ?? 'Cancelled by rider',
                'cancelled_at' => now(),
            ]);

            return $locked->load(['seller', 'motorcycle.brand', 'items.part']);
        });

        if (!$cancelled) {
            return response()->json([
                'message' => "Order cannot be cancelled once it is {$partOrder->status}.",
            ], 409);
        }

        return response()->json([
            'message' => 'Order cancelled and stock restored.',
            'data' => new PartOrderResource($cancelled),
        ], 200);
    }
}
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PartOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status,
            'fulfillment_type' => $this->fulfillment_type,
            'subtotal' => (float) $this->subtotal,
            'platform_commission_rate' => (float) $this->platform_commission_rate,
            'platform_commission_amount' => (float) $this->platform_commission_amount,
            'total_amount' => (float) $this->total_amount,
            'formatted_total' => '₱' . number_format((float) $this->total_amount, 2),
            'notes' => $this->notes,
            'cancelled_reason' => $this->cancelled_reason,
            'can_cancel' => $this->canBeCancelledByRider(),
            'seller' => $this->seller ? [
                'id' => $this->seller->id,
                'shop_name' => $this->seller->shop_name,
                'address' => $this->seller->address,
                'contact_number' => $this->seller->contact_number,
                'is_verified' => (bool) $this->seller->is_verified,
            ] : null,
            'motorcycle' => $this->motorcycle ? [
                'id' => $this->motorcycle->id,
                'brand' => $this->motorcycle->brand?->name,
                'model' => $this->motorcycle->model,
                'plate_number' => $this->motorcycle->plate_number,
            ] : null,
            'items' => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'part_id' => $item->part_id,
                'part_name' => $item->part_name_snapshot,
                'unit_price' => (float) $item->unit_price,
                'quantity' => (int) $item->quantity,
                'line_total' => (float) $item->line_total,
                'main_image' => $item->part?->main_image
                    ? (str_starts_with((string) $item->part->main_image, 'http')
                        ? $item->part->main_image
                        : asset('storage/' . ltrim((string) $item->part->main_image, '/')))
                    : null,
            ])->values()->all(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_human' => $this->created_at?->diffForHumans(),
        ];
    }
}
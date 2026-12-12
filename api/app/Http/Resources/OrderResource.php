<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->hashed_id,
            'order_number' => $this->order_number,
            'total' => (float) $this->total,
            'payment_status' => $this->payment_status ?? 'pending',
            'online_amount' => (float) ($this->online_amount ?? 0),
            'remaining_amount' => (float) ($this->remaining_amount ?? 0),
            'venyo_commission' => (float) ($this->venyo_commission ?? 0),
            // Release C2: the diner's status that set this order's deposit (First-timer, Returning, Regular, VIP).
            'deposit_status' => $this->deposit_status,
            // Release D1: Venyo Rewards the diner used on this deposit (paid by Venyo, out of its commission)
            'rewards_discount' => round((float) ($this->points_discount ?? 0) + (float) ($this->voucher_discount ?? 0), 2),
            'points_used' => (int) ($this->points_used ?? 0),
            'deposit_status_name' => \App\Models\Setting::STATUS_NAMES[$this->deposit_status ?? ''] ?? null,
            'restaurant_share' => (float) ($this->restaurant_share ?? 0),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'formatted_date' => $this->created_at->format('M j, Y g:i A'),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
        ];
    }
}


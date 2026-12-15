<?php

namespace App\Http\Resources\Customer;

use App\Http\Resources\OrderResource;
use App\Http\Resources\ReviewResource;
use App\Services\LoyaltyService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Customer-facing reservation resource.
 * 
 * Uses CustomerRestaurantResource to ensure no sensitive restaurant data is leaked.
 */
class CustomerReservationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Eager load orders with items if not already loaded
        $orders = $this->relationLoaded('orders')
            ? $this->orders
            : $this->orders()->with('items.menuItem')->get();

        $preorderTotal = $orders->sum('total');

        // Release D5 (G102): the same treat and Badge-friendly perk the host sees on this booking.
        // LoyaltyService hides them for canceled/rejected/no-show bookings and without an active subscription.
        $restaurant = $this->relationLoaded('restaurant') ? $this->restaurant : $this->restaurant;
        $treats = $restaurant
            ? app(LoyaltyService::class)->treatsForBooking($restaurant, $this->resource)
            : ['visit_number' => null, 'treat' => null, 'badge_perk' => null];

        return [
            'id' => $this->hashed_id,
            'reservation_date' => $this->reservation_date->format('Y-m-d'),
            'formatted_date' => $this->reservation_date->format('D, M j, Y'),
            'reservation_time' => $this->reservation_time,
            'formatted_time' => \Carbon\Carbon::parse($this->reservation_time)->format('g:i A'),
            'guests_count' => $this->guests_count,
            'occasion' => $this->occasion,
            'instagram_handle' => $this->instagram_handle,
            'special_request' => $this->special_request,
            'dietary_preferences' => $this->dietary_preferences,
            'allergies' => $this->allergies,
            'status' => $this->status,
            // Release E2: table deposit. `table_deposit_payable` mirrors the server rule in
            // Customer\ReservationController::initiateTableDepositPayment (pending + amount > 0,
            // accepted bookings, or hold bookings at auto-accept restaurants).
            'table_deposit_amount' => $this->table_deposit_amount !== null ? (float) $this->table_deposit_amount : null,
            'table_deposit_status' => $this->table_deposit_status,
            'table_deposit_paid_at' => $this->table_deposit_paid_at?->toIso8601String(),
            'table_deposit_payable' => $this->table_deposit_status === 'pending'
                && (float) $this->table_deposit_amount > 0
                && ($this->status === 'accepted' || ($this->status === 'hold' && (bool) $restaurant?->auto_accept)),
            'treat_due' => $treats['treat'],
            'badge_perk' => $treats['badge_perk'],
            'visit_number' => $treats['visit_number'],
            'review' => $this->review ? new ReviewResource($this->review) : null,
            'has_review' => $this->review()->exists(),
            'locked_until' => $this->locked_until ? $this->locked_until->toIso8601String() : null,
            'restaurant' => new CustomerRestaurantResource($this->whenLoaded('restaurant')),
            'time_slot' => [
                'id' => $this->timeSlot->hashed_id ?? null,
                'start_time' => $this->timeSlot->start_time ?? null,
            ],
            'orders' => OrderResource::collection($orders->load('items.menuItem')),
            'preorder_total' => (float) $preorderTotal,
        ];
    }
}

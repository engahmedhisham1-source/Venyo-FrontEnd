<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RestaurantResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $reviews = $this->relationLoaded('reviews')
            ? $this->reviews->where('is_visible', true)
            : collect();

        return [
            'id' => $this->hashed_id,
            'name_en' => $this->name_en,
            'name_ar' => $this->name_ar,
            'slug' => $this->slug,
            'description_en' => $this->description_en,
            'description_ar' => $this->description_ar,
            'address' => $this->address,
            'phone' => $this->phone,
            'main_chef' => $this->main_chef,
            'bank_name' => $this->bank_name,
            'account_number' => $this->account_number,
            'iban' => $this->iban,
            'menu_link' => $this->menu_link,
            'google_maps_link' => $this->google_maps_link,
            'opening_time' => $this->opening_time,
            'closing_time' => $this->closing_time,
            'is_reservable' => $this->is_reservable,
            'auto_accept' => $this->auto_accept,
            // Release E2: per-guest table deposit amount (null = off); used by the settings UI.
            'table_deposit_amount' => $this->table_deposit_amount !== null ? (int) $this->table_deposit_amount : null,
            'seating_options' => $this->seating_options,
            'dress_code' => $this->dress_code,
            'rating' => (float) $this->rating,
            'reviews_count' => (int) $this->reviews_count,
            'reservations_count' => (int) $this->reservations_count,
            'logo_url' => $this->logo_url,
            'admin_note' => $this->admin_note ?? null,
            'cover_photo_url' => $this->cover_photo_url,
            'photos' => $this->relationLoaded('photos')
                ? $this->photos->map(fn($photo) => [
                    'id' => $photo->hashed_id,
                    'url' => $photo->url,
                ])
                : [],
            'facilities' => $this->relationLoaded('facilities')
                ? $this->facilities->map(fn($facility) => [
                    'id' => $facility->id,
                    'name_en' => $facility->name_en,
                    'name_ar' => $facility->name_ar,
                    'icon' => $facility->icon,
                ])
                : [],
            'reviews' => $reviews->take(5)->map(fn($review) => [
                'id' => $review->hashed_id,
                'user_name' => $review->user->name ?? 'Guest',
                'user_avatar' => $review->user?->avatar_url,
                'rating' => $review->rating,
                'comment' => $review->comment,
                'date' => $review->created_at->diffForHumans(),
            ]),
            'area' => [
                'id' => $this->subArea?->area?->hashed_id,
                'name_en' => $this->subArea?->area?->name_en,
                'name_ar' => $this->subArea?->area?->name_ar,
            ],
            'sub_area' => [
                'id' => $this->subArea?->hashed_id,
                'name_en' => $this->subArea?->name_en,
                'name_ar' => $this->subArea?->name_ar,
            ],
            'type' => [
                'id' => $this->type?->hashed_id,
                'name_en' => $this->type?->name_en,
                'name_ar' => $this->type?->name_ar,
            ],
            'cuisines' => $this->relationLoaded('cuisines')
                ? $this->cuisines->map(fn($cuisine) => [
                    'id' => $cuisine->hashed_id,
                    'name_en' => $cuisine->name_en,
                    'name_ar' => $cuisine->name_ar,
                ])
                : [],
            'cuisine' => $this->relationLoaded('cuisines') && $this->cuisines->isNotEmpty()
                ? [
                    'id' => $this->cuisines->first()->hashed_id,
                    'name_en' => $this->cuisines->first()->name_en,
                    'name_ar' => $this->cuisines->first()->name_ar,
                ]
                : null,
            'is_active' => (bool) $this->is_active,
            'is_promoted' => $this->relationLoaded('activePromotion')
                ? (bool) $this->activePromotion
                : $this->is_promoted,
            'promotion_end_date' => $this->relationLoaded('activePromotion') && $this->activePromotion
                ? $this->activePromotion->end_date->toDateString()
                : null,
            'is_favorite' => isset($this->favorites_exists) ? (bool) $this->favorites_exists : false,
            'photos_count' => $this->photos()->count(),
            'time_slots_count' => $this->slots()->count(),
            'subscription' => ($bestSub = $this->getBestSubscription()) ? [
                'id' => $bestSub->id,
                'status' => $bestSub->status,
                'starts_at' => $bestSub->starts_at?->toDateString(),
                'expires_at' => $bestSub->expires_at?->toDateString(),
                // Release C3 (C2b K4): what the restaurant really paid for this subscription (its latest invoice,
                // after plan and branch discounts); null when it has no invoice (for example given by admin).
                'amount_paid' => ($lastInvoice = $bestSub->invoices()->orderByDesc('id')->first())
                    ? (float) $lastInvoice->amount
                    : null,
                'plan' => $bestSub->plan ? [
                    'id' => $bestSub->plan->id,
                    'name_en' => $bestSub->plan->name_en,
                    'price' => $bestSub->plan->price,
                    'duration_days' => $bestSub->plan->duration_days,
                ] : null,
            ] : null,
            'pending_subscription' => $this->relationLoaded('pendingSubscription') && $this->pendingSubscription ? [
                'id' => $this->pendingSubscription->id,
                'status' => $this->pendingSubscription->status,
                'plan' => $this->pendingSubscription->plan ? [
                    'id' => $this->pendingSubscription->plan->id,
                    'name_en' => $this->pendingSubscription->plan->name_en,
                ] : null,
            ] : null,
            'subscription_status' => $this->getSubscriptionStatus(),
            'menu_categories' => MenuCategoryResource::collection($this->whenLoaded('menuCategories')),
            'slots' => $this->relationLoaded('slots') ? $this->slots->map(fn($slot) => [
                'id' => $slot->hashed_id,
                'start_time' => $slot->start_time,
            ]) : [],
            'owner' => [
                'id' => $this->owner?->hashed_id,
                'name' => $this->owner?->name,
                'email' => $this->owner?->email,
                'phone' => $this->owner?->phone,
                'is_active' => $this->owner?->is_active,
            ],
            'reservations' => ReservationResource::collection($this->whenLoaded('reservations')),
        ];
    }

    private function getSubscriptionStatus()
    {
        $current = $this->getCurrentSubscription();
        $upcoming = $this->getUpcomingSubscription();
        $furthestExpiry = $this->getFurthestExpiry();

        $totalDaysLeft = $furthestExpiry ? (int) now()->diffInDays($furthestExpiry, false) : 0;

        // 1. No active or upcoming subscription
        if (!$current && !$upcoming) {
            return [
                'has_active' => false,
                'has_renewal' => false,
                'state' => 'expired',
                'expires_at' => null,
                'days_left' => 0,
                'warning' => true,
                'message' => 'No active subscription found.'
            ];
        }

        // 2. We have a gap (expired today, next starts later)
        if (!$current && $upcoming) {
            return [
                'has_active' => false,
                'has_renewal' => true,
                'state' => 'gap',
                'next_start' => $upcoming->starts_at->toDateString(),
                'expires_at' => $furthestExpiry->toDateString(),
                'days_left' => $totalDaysLeft,
                'warning' => true,
                'message' => "Subscription starts on " . $upcoming->starts_at->format('M d, Y')
            ];
        }

        // 3. Currently active
        $renewalCount = $this->subscriptions()
            ->where('status', 'active')
            ->where('starts_at', '>', now())
            ->count();

        return [
            'has_active' => true,
            'has_renewal' => $renewalCount > 0,
            'renewal_count' => $renewalCount,
            'state' => 'active',
            'expires_at' => $furthestExpiry->toDateString(),
            'current_block_expiry' => $current->expires_at->toDateString(),
            'days_left' => $totalDaysLeft,
            'warning' => $totalDaysLeft <= 5 && $renewalCount === 0,
            'message' => $renewalCount > 0
                ? "Continuous coverage until " . $furthestExpiry->format('M d, Y') . " ($renewalCount renewals scheduled)"
                : "Active until " . $furthestExpiry->format('M d, Y')
        ];
    }
}

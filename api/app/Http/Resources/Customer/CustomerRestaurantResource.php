<?php

namespace App\Http\Resources\Customer;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Customer-facing restaurant resource.
 * 
 * This resource excludes sensitive data that should not be exposed to customers:
 * - Owner information (email, phone, status)
 * - Subscription details
 * - Internal flags (auto_accept, is_active)
 */
class CustomerRestaurantResource extends JsonResource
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
            'menu_link' => $this->menu_link,
            'google_maps_link' => $this->google_maps_link,
            'opening_time' => $this->opening_time,
            'closing_time' => $this->closing_time,
            'is_reservable' => $this->is_reservable,
            // Release E2: per-guest table deposit amount (null = off); shown in the booking widget.
            'table_deposit_amount' => $this->table_deposit_amount !== null ? (int) $this->table_deposit_amount : null,
            'seating_options' => $this->seating_options,
            'dress_code' => $this->dress_code,
            'rating' => (float) $this->rating,
            'reviews_count' => (int) $this->reviews_count,
            'logo_url' => $this->logo_url,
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
            'is_promoted' => $this->relationLoaded('activePromotion')
                ? (bool) $this->activePromotion
                : $this->is_promoted,
            // Release C2 (B174): the paid level shown as a mark on the card: premier, promoted, featured or null.
            'boost_level' => $boostLevel = $this->resource->boostLevel(),
            'boost_mark' => $boostLevel ? \App\Models\PromotionTemplate::LEVELS[$boostLevel]['mark'] : null,
            // Release D2: gives the Venyo badge perks (Loyalty Final V3 C2); its mark on the card
            'badge_friendly' => $this->resource->isBadgeFriendlyNow(), // Release D4: only with a current subscription
            'is_favorite' => isset($this->favorites_exists) ? (bool) $this->favorites_exists : false,
            'slots' => $this->relationLoaded('slots') ? $this->slots->map(fn($slot) => [
                'id' => $slot->hashed_id,
                'start_time' => $slot->start_time,
            ]) : [],
        ];
    }
}

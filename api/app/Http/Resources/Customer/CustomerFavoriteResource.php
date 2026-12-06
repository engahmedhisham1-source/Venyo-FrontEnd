<?php

namespace App\Http\Resources\Customer;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Customer-facing favorite resource.
 * 
 * Uses CustomerRestaurantResource to ensure no sensitive restaurant data is leaked.
 */
class CustomerFavoriteResource extends JsonResource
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
            'restaurant' => new CustomerRestaurantResource($this->whenLoaded('restaurant')),
            'created_at' => $this->created_at ? $this->created_at->toDateTimeString() : null,
        ];
    }
}

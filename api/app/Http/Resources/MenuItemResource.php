<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MenuItemResource extends JsonResource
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
            'menu_category_id' => app(\App\Services\HashidService::class)->encode($this->menu_category_id),
            'name_en' => $this->name_en,
            'name_ar' => $this->name_ar,
            'description_en' => $this->description_en,
            'description_ar' => $this->description_ar,
            'price' => (float) $this->price,
            'image_url' => $this->url,
            'course' => $this->course,
            'is_available' => (bool) $this->is_available,
            'category' => new MenuCategoryResource($this->whenLoaded('category')),
        ];
    }
}

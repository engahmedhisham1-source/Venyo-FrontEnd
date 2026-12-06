<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->menuItem?->name_en ?? $this->menuItem?->name_ar ?? 'Item',
            'quantity' => $this->quantity,
            'price' => (float) $this->price,
            'total' => (float) ($this->price * $this->quantity),
            'special_instructions' => $this->special_instructions,
            'menu_item' => $this->whenLoaded('menuItem', function () {
                return [
                    'id' => $this->menuItem->hashed_id ?? null,
                    'name_en' => $this->menuItem->name_en,
                    'name_ar' => $this->menuItem->name_ar,
                ];
            }),
        ];
    }
}

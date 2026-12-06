<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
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
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'birth_day' => $this->birth_day,
            'birth_month' => $this->birth_month,
            'locale' => $this->locale,
            'is_active' => $this->is_active,
            'avatar_url' => $this->avatar_url,
            'email_verified_at' => $this->email_verified_at,
            'email_verified' => $this->hasVerifiedEmail(),
            'important_dates' => UserDateResource::collection($this->whenLoaded('importantDates')),
        ];
    }
}

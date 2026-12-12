<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Services\LoyaltyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Release D2: the restaurant's guest ladder treats (Loyalty Final V3 A1-A4) and its Badge-friendly choice (C2).
 */
class LoyaltySettingsController extends BaseController
{
    public function __construct(private LoyaltyService $loyalty)
    {
    }

    public function show(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }

        return $this->success($this->payload($restaurant), 'Loyalty settings retrieved');
    }

    public function update(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }
        $validator = Validator::make($request->all(), [
            'enabled' => 'sometimes|boolean',
            'treats' => 'sometimes|array',
            'treats.2' => 'nullable|string|max:120',
            'treats.3' => 'nullable|string|max:120',
            'treats.5' => 'nullable|string|max:120',
            'badge_friendly' => 'sometimes|boolean',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $ladder = $this->loyalty->ladderOf($restaurant);
        if ($request->has('enabled')) {
            $ladder['enabled'] = $request->boolean('enabled');
        }
        if ($request->has('treats')) {
            foreach (array_keys(LoyaltyService::DEFAULT_TREATS) as $visit) {
                if (array_key_exists($visit, (array) $request->input('treats'))) {
                    $ladder['treats'][$visit] = trim((string) $request->input("treats.$visit", ''));
                }
            }
        }
        $data = ['ladder_treats' => [
            'enabled' => $ladder['enabled'],
            'treats' => array_combine(array_map('strval', array_keys($ladder['treats'])), array_values($ladder['treats'])),
        ]];

        if ($request->has('badge_friendly')) {
            $on = $request->boolean('badge_friendly');
            if ($on !== (bool) $restaurant->badge_friendly) {
                $data['badge_friendly'] = $on;
                $data['badge_friendly_at'] = $on ? now() : null;
                \Illuminate\Support\Facades\Log::info('RESTAURANT_BADGE_FRIENDLY_CHANGED', ['restaurant_id' => $restaurant->id, 'on' => $on]);
            }
        }
        $restaurant->update($data);

        return $this->success($this->payload($restaurant->fresh()), 'Saved');
    }

    private function payload($restaurant): array
    {
        return [
            'ladder' => $this->loyalty->ladderOf($restaurant),
            'default_treats' => LoyaltyService::DEFAULT_TREATS,
            'badge_friendly' => (bool) $restaurant->badge_friendly,
            'badge_perks' => LoyaltyService::BADGE_PERKS,
        ];
    }
}

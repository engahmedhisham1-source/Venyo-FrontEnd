<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\RestaurantGuest;
use App\Services\CrmService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Release A (CRM): the public links in e-mails sent to guests of a restaurant.
 *
 *  - "Unsubscribe"            : stops marketing e-mails from that restaurant (unsubscribe_token)
 *  - "Yes, I've dined there"  : the imported contact is confirmed (import_confirm_token)
 *  - "No, I never did"        : the contact is flagged and removed from the restaurant's list
 *
 * The page calls these with POST so e-mail scanners that only open links cannot trigger them.
 */
class GuestResponseController extends BaseController
{
    public function __construct(protected CrmService $crm)
    {
    }

    public function info(Request $request): JsonResponse
    {
        $guest = $this->find($request->input('type'), (string) $request->input('token'));
        if (!$guest) {
            return $this->error('This link is not valid.', 404);
        }

        return $this->success([
            'restaurant' => $guest->restaurant->name_en,
            'type'       => $request->input('type'),
            'already'    => $request->input('type') === 'unsubscribe'
                ? $guest->marketing_status === 'unsubscribed'
                : $guest->import_status !== 'pending',
        ]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $guest = $this->find('unsubscribe', (string) $request->input('token'));
        if (!$guest) {
            return $this->error('This link is not valid.', 404);
        }

        if ($guest->marketing_status !== 'unsubscribed') {
            $guest->update(['marketing_status' => 'unsubscribed', 'marketing_status_at' => now()]);
            $this->crm->flag($guest);

            // Release B: remember which campaign e-mail the diner unsubscribed from.
            $campaignToken = (string) $request->input('c', '');
            if (strlen($campaignToken) >= 20 && strlen($campaignToken) <= 64) {
                \App\Models\CampaignRecipient::where('token', $campaignToken)
                    ->where('restaurant_guest_id', $guest->id)
                    ->whereNull('unsubscribed_at')
                    ->update(['unsubscribed_at' => now()]);
            }
        }

        return $this->success(['restaurant' => $guest->restaurant->name_en], 'You have been unsubscribed.');
    }

    public function confirm(Request $request): JsonResponse
    {
        $guest = $this->find('confirm', (string) $request->input('token'));
        if (!$guest) {
            return $this->error('This link is not valid.', 404);
        }

        $answer = $request->input('answer');
        if (!in_array($answer, ['yes', 'no'], true)) {
            return $this->error('Please choose Yes or No.', 422);
        }

        if ($guest->import_status !== 'pending') {
            // Already answered: keep the first answer.
            return $this->success(['restaurant' => $guest->restaurant->name_en, 'answer' => $guest->import_status], 'Your answer was already recorded.');
        }

        if ($answer === 'yes') {
            $guest->update(['import_status' => 'confirmed', 'import_answered_at' => now()]);
        } else {
            $guest->update(['import_status' => 'never_dined', 'import_answered_at' => now()]);
            $this->crm->flag($guest);
        }

        return $this->success(['restaurant' => $guest->restaurant->name_en, 'answer' => $answer], 'Thank you. Your answer was recorded.');
    }

    protected function find(?string $type, string $token): ?RestaurantGuest
    {
        if (strlen($token) < 20 || strlen($token) > 64) {
            return null;
        }

        $column = $type === 'confirm' ? 'import_confirm_token' : ($type === 'unsubscribe' ? 'unsubscribe_token' : null);
        if (!$column) {
            return null;
        }

        return RestaurantGuest::with('restaurant')->where($column, $token)->first();
    }
}

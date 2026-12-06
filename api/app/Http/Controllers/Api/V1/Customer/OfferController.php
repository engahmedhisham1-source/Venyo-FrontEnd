<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\BaseController;
use App\Services\CampaignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Release B: what the diner's page shows after "Book with this offer" in a campaign e-mail.
 * Opening the page with the personal link is what counts as "Clicked".
 */
class OfferController extends BaseController
{
    public function show(Request $request, string $token, CampaignService $campaigns): JsonResponse
    {
        $recipient = $campaigns->findRecipient($token);
        if (!$recipient || !$recipient->campaign) {
            return $this->error('This offer link is not valid.', 404);
        }

        return $this->success($campaigns->linkInfo($recipient));
    }
}

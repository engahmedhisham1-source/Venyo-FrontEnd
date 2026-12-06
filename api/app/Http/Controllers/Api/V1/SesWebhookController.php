<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Setting;
use App\Services\CampaignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Release B: Amazon SES tells Venyo here when an e-mail could not be delivered (a "bounce")
 * or when the receiver pressed "spam" (a "complaint"). Amazon sends these through its
 * notification service (SNS). The address contains a secret word saved in the admin settings.
 */
class SesWebhookController extends BaseController
{
    public function handle(Request $request, string $secret, CampaignService $campaigns): JsonResponse
    {
        $expected = (string) Setting::getValue('ses_webhook_token', '');
        if ($expected === '' || !hash_equals($expected, $secret)) {
            return $this->error('Not found', 404);
        }

        $body = json_decode((string) $request->getContent(), true);
        if (!is_array($body)) {
            return $this->success(null, 'ignored');
        }

        // Step 1 (once): Amazon asks us to confirm that this address really wants the messages.
        if (($body['Type'] ?? '') === 'SubscriptionConfirmation') {
            $url = (string) ($body['SubscribeURL'] ?? '');
            $host = (string) parse_url($url, PHP_URL_HOST);
            if (str_starts_with($url, 'https://') && preg_match('/^sns\.[a-z0-9-]+\.amazonaws\.com$/', $host)) {
                try {
                    Http::timeout(10)->get($url);
                    Log::info('SES webhook: subscription confirmed');
                } catch (\Throwable $e) {
                    Log::error('SES webhook: could not confirm the subscription', ['error' => $e->getMessage()]);
                }
            }
            return $this->success(null, 'confirmed');
        }

        if (($body['Type'] ?? '') !== 'Notification') {
            return $this->success(null, 'ignored');
        }

        $message = json_decode((string) ($body['Message'] ?? ''), true);
        if (!is_array($message)) {
            return $this->success(null, 'ignored');
        }
        $type = strtolower((string) ($message['notificationType'] ?? $message['eventType'] ?? ''));

        try {
            if ($type === 'bounce') {
                // Only a permanent failure (the address does not exist) blocks the address.
                if (strtolower((string) ($message['bounce']['bounceType'] ?? '')) === 'permanent') {
                    foreach ((array) ($message['bounce']['bouncedRecipients'] ?? []) as $r) {
                        $campaigns->recordEmailEvent((string) ($r['emailAddress'] ?? ''), 'bounce');
                    }
                }
            } elseif ($type === 'complaint') {
                foreach ((array) ($message['complaint']['complainedRecipients'] ?? []) as $r) {
                    $campaigns->recordEmailEvent((string) ($r['emailAddress'] ?? ''), 'complaint');
                }
            }
        } catch (\Throwable $e) {
            Log::error('SES webhook failed', ['error' => $e->getMessage()]);
        }

        return $this->success(null, 'ok');
    }
}

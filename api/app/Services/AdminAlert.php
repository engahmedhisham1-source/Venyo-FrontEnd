<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Release B: a plain e-mail to Venyo's owner when something needs his attention
 * (a failed payout, a paused restaurant). The address is an admin setting.
 */
class AdminAlert
{
    public static function address(): ?string
    {
        $address = trim((string) Setting::getValue('alert_email', ''));
        return filter_var($address, FILTER_VALIDATE_EMAIL) ? $address : null;
    }

    public static function send(string $subject, string $body): bool
    {
        $to = static::address();
        if (!$to) {
            Log::warning('Admin alert not sent: no alert e-mail address is saved', ['subject' => $subject]);
            return false;
        }
        try {
            Mail::raw($body, function ($message) use ($to, $subject) {
                $message->to($to)->subject('[Venyo alert] ' . $subject);
            });
            return true;
        } catch (\Throwable $e) {
            Log::error('Admin alert e-mail failed', ['subject' => $subject, 'error' => $e->getMessage()]);
            return false;
        }
    }
}

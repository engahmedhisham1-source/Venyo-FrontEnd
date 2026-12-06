<?php

namespace App\Utils;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;

class CriticalLogger
{
    /**
     * Log a billing related event.
     */
    public static function billing(string $message, array $context = [])
    {
        self::log('billing', $message, $context);
    }

    /**
     * Log a subscription related event.
     */
    public static function subscription(string $message, array $context = [])
    {
        self::log('activity', "[SUBSCRIPTION] " . $message, $context);
    }

    /**
     * Log a promotion related event.
     */
    public static function promotion(string $message, array $context = [])
    {
        self::log('activity', "[PROMOTION] " . $message, $context);
    }

    /**
     * Log a restaurant related event.
     */
    public static function restaurant(string $message, array $context = [])
    {
        self::log('activity', "[RESTAURANT] " . $message, $context);
    }

    /**
     * Generic critical log.
     */
    public static function log(string $channel, string $message, array $context = [])
    {
        $actor = Auth::user();
        $actorInfo = $actor ? " [Actor ID: {$actor->id} (" . get_class($actor) . ")]" : " [System]";

        Log::channel($channel)->info($message . $actorInfo, $context);
    }
}

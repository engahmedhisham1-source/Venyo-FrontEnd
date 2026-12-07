<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Simple key/value store for values the admin can change at runtime,
 * without a redeploy or an .env edit. Reads are cached as one map.
 */
class Setting extends Model
{
    /** Percentage of a pre-order total collected online at checkout. */
    public const PREORDER_DEPOSIT_PERCENT = 'preorder_deposit_percent';

    /** Setting key: Venyo's commission on a pre-order (percent of the order total). */
    public const COMMISSION_PERCENT_KEY = 'commission_percent';

    /** Setting keys for the CRM (Release A). */
    public const CRM_BATCH_SIZE = 'crm_batch_size';
    public const CRM_CONSENT_MODE = 'crm_consent_mode';

    /**
     * The commission used when the admin has not changed it. Since the "adjustable
     * commission" change, read the live value with commissionPercent(), not this constant.
     */
    public const COMMISSION_PERCENT = 7.5; // Release C2b: kept at 7.5 so the commission never changes unless Boss saves it

    /**
     * The deposit can never be lower than the commission, otherwise the
     * restaurant share (deposit - commission) would go negative.
     */
    public const MIN_DEPOSIT_PERCENT = 7.5;

    /** Release C: weekly payouts (B181, B182). Day of the week: 0 = Sunday ... 4 = Thursday. */
    public const PAYOUT_WEEKDAY = 'payout_weekday';
    public const PAYOUT_CUTOFF_TIME = 'payout_cutoff_time';
    public const PAYOUT_SEND_TIME = 'payout_send_time';

    /**
     * Release C2 (B162, Loyalty Final V3 E1): the pre-order deposit depends on the diner's
     * status at THAT restaurant (the ladder of B91, see CrmService::statusForVisits()).
     * Status => [setting key, default percent].
     */
    public const DEPOSIT_BY_STATUS = [
        'first_timer' => ['deposit_first_timer_percent', 40.0],
        'returning'   => ['deposit_returning_percent', 35.0],
        'regular'     => ['deposit_regular_percent', 25.0],
        'vip'         => ['deposit_vip_percent', 10.0],
    ];

    public const STATUS_NAMES = [
        'first_timer' => 'First-timer',
        'returning'   => 'Returning',
        'regular'     => 'Regular',
        'vip'         => 'VIP',
    ];

    /** Release C2 (B112): subscription discount for a restaurant's 2nd branch, and its 3rd and later branches. */
    public const BRANCH_DISCOUNT_2 = 'branch_discount_2_percent';
    public const BRANCH_DISCOUNT_3 = 'branch_discount_3_percent';

    private const CACHE_KEY = 'venyo_settings_map';

    protected $fillable = ['key', 'value'];

    /**
     * All settings as a key => value map.
     */
    public static function map(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            return static::query()->pluck('value', 'key')->all();
        });
    }

    public static function getValue(string $key, $default = null)
    {
        $value = static::map()[$key] ?? null;

        return $value === null ? $default : $value;
    }

    public static function setValue(string $key, $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => (string) $value]);
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Release C2: the First-timer deposit. Kept under this name for the places that need one
     * number without knowing the diner (the highest deposit, so nobody is ever quoted too little).
     */
    public static function depositPercent(): float
    {
        return static::depositPercentFor('first_timer');
    }

    /**
     * Release C2: the deposit for one status, clamped so a bad stored value can never produce a
     * charge below Venyo's commission (the restaurant share would go negative) or above the total.
     */
    public static function depositPercentFor(?string $status): float
    {
        $status = isset(self::DEPOSIT_BY_STATUS[$status]) ? $status : 'first_timer';
        [$key, $default] = self::DEPOSIT_BY_STATUS[$status];
        $percent = (float) static::getValue($key, $default);

        return max(static::minDepositPercent(), min(100.0, $percent));
    }

    /** Release C2: all four deposits, status => percent. */
    public static function depositsByStatus(): array
    {
        $out = [];
        foreach (array_keys(self::DEPOSIT_BY_STATUS) as $status) {
            $out[$status] = static::depositPercentFor($status);
        }

        return $out;
    }

    /** Release C2: branch discount in percent for a restaurant's branch number (1 = main or only restaurant). */
    public static function branchDiscountPercent(int $branchNumber): float
    {
        if ($branchNumber <= 1) {
            return 0.0;
        }
        $value = $branchNumber === 2
            ? static::getValue(self::BRANCH_DISCOUNT_2, 30)
            : static::getValue(self::BRANCH_DISCOUNT_3, 50);

        return max(0.0, min(90.0, (float) $value));
    }

    /**
     * Venyo's commission as a percentage of the order total. Adjustable by the admin;
     * an order stores the commission it was created with, so a change only affects new orders.
     */
    public static function commissionPercent(): float
    {
        $value = static::getValue(self::COMMISSION_PERCENT_KEY, self::COMMISSION_PERCENT);

        return max(0.0, min(50.0, (float) $value));
    }

    /** The deposit can never be lower than the commission (otherwise the restaurant share goes negative). */
    public static function minDepositPercent(): float
    {
        return static::commissionPercent();
    }

    /** Release C: payout day (0 = Sunday ... 6 = Saturday). Default Thursday. */
    public static function payoutWeekday(): int
    {
        $day = (int) static::getValue(self::PAYOUT_WEEKDAY, 4);

        return ($day >= 0 && $day <= 6) ? $day : 4;
    }

    /** Release C: the cutoff time on payout day, "HH:MM" in Cairo time. Default 12:00. */
    public static function payoutCutoffTime(): string
    {
        return static::validTime(static::getValue(self::PAYOUT_CUTOFF_TIME, '12:00'), '12:00');
    }

    /** Release C: the time the payouts are sent on payout day, "HH:MM" in Cairo time. Default 13:00. */
    public static function payoutSendTime(): string
    {
        return static::validTime(static::getValue(self::PAYOUT_SEND_TIME, '13:00'), '13:00');
    }

    private static function validTime($value, string $fallback): string
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $value) ? (string) $value : $fallback;
    }
}

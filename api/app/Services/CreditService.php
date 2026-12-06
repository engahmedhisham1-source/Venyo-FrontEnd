<?php

namespace App\Services;

use App\Models\CreditLedger;
use App\Models\Restaurant;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Release B: campaign credits. One credit sends one campaign e-mail.
 * Every change of a balance is written as one line in credit_ledger.
 */
class CreditService
{
    /** Price of one credit in EGP (admin setting, default 10). */
    public function price(): float
    {
        return max(0.0, (float) Setting::getValue('credit_price', 10));
    }

    /** Free credits given once, after the first paid subscription (admin setting, default 500). */
    public function freeCredits(): int
    {
        return max(0, (int) Setting::getValue('free_credits', 500));
    }

    public function balance(Restaurant $restaurant): int
    {
        return (int) DB::table('restaurants')->where('id', $restaurant->id)->value('credit_balance');
    }

    /**
     * Add (or, with a negative number, remove) credits. Returns the new balance.
     * A removal that would go below zero returns null and changes nothing.
     */
    public function change(int $restaurantId, int $delta, string $reason, array $extra = []): ?int
    {
        if ($delta === 0) {
            return (int) DB::table('restaurants')->where('id', $restaurantId)->value('credit_balance');
        }

        return DB::transaction(function () use ($restaurantId, $delta, $reason, $extra) {
            $row = DB::table('restaurants')->where('id', $restaurantId)->lockForUpdate()->first(['id', 'credit_balance']);
            if (!$row) {
                return null;
            }
            $new = (int) $row->credit_balance + $delta;
            if ($new < 0) {
                return null;
            }

            DB::table('restaurants')->where('id', $restaurantId)->update(['credit_balance' => $new]);

            CreditLedger::create([
                'restaurant_id' => $restaurantId,
                'delta'         => $delta,
                'balance_after' => $new,
                'reason'        => $reason,
                'campaign_id'   => $extra['campaign_id'] ?? null,
                'invoice_id'    => $extra['invoice_id'] ?? null,
                'admin_id'      => $extra['admin_id'] ?? null,
                'note'          => isset($extra['note']) ? mb_substr((string) $extra['note'], 0, 255) : null,
            ]);

            return $new;
        });
    }

    /**
     * The free credits: given once in the restaurant's life, when its first subscription is paid.
     * Returns the number of credits given (0 when already given or switched off).
     */
    public function grantFreeCredits(int $restaurantId): int
    {
        $amount = $this->freeCredits();
        if ($amount <= 0) {
            return 0;
        }

        // Claim first, so two payments arriving together can never give the gift twice.
        $claimed = DB::table('restaurants')
            ->where('id', $restaurantId)
            ->whereNull('free_credits_granted_at')
            ->update(['free_credits_granted_at' => now()]);
        if (!$claimed) {
            return 0;
        }

        $this->change($restaurantId, $amount, 'free_grant', ['note' => 'Free credits after the first paid subscription']);

        return $amount;
    }
}

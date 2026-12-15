<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Release D1: Venyo Rewards (Loyalty Final V3; Boss's decisions B160, B169, B173).
 *
 *  POINTS   250 for each completed booking, 375 when it had a paid pre-order (in total, not added).
 *           1,000 points = EGP 100. Spent only as money off a pre-order deposit. Paid by Venyo.
 *  BADGES   Explorer at 3 completed bookings, Gold at 6, Platinum at 12, counted over the last 12 months
 *           (Loyalty Final V3 B5). Status, not money. Shown on the diner's profile and to every host.
 *  VOUCHER  The Explorer voucher: EGP 100, once per diner, off a pre-order deposit. Paid by Venyo.
 *  LIMIT    What a diner takes off one pre-order (voucher + points) is never more than Venyo's commission
 *           on that order (B173, the rule of B100), so Venyo never pays out of its own pocket and the
 *           restaurant's share never changes.
 * All numbers are settings Boss controls in admin (B180).
 */
class LoyaltyService
{
    public const BADGES = ['explorer' => 'Explorer', 'gold' => 'Gold', 'platinum' => 'Platinum'];

    public function numbers(): array
    {
        return [
            'points_per_booking' => (int) Setting::getValue('points_per_booking', 250),
            'points_per_preorder_booking' => (int) Setting::getValue('points_per_preorder_booking', 375),
            'egp_per_1000_points' => (float) Setting::getValue('points_egp_per_1000', 100),
            'explorer_voucher_egp' => (float) Setting::getValue('explorer_voucher_egp', 100),
            'explorer_at' => (int) Setting::getValue('badge_explorer_bookings', 3),
            'gold_at' => (int) Setting::getValue('badge_gold_bookings', 6),
            'platinum_at' => (int) Setting::getValue('badge_platinum_bookings', 12),
        ];
    }

    public function balance(int $userId): int
    {
        return (int) DB::table('loyalty_points')->where('user_id', $userId)->sum('points');
    }

    /** EGP value of a number of points (1,000 points = EGP 100 by default). */
    public function pointsValue(int $points): float
    {
        return round($points * $this->numbers()['egp_per_1000_points'] / 1000, 2);
    }

    /** Completed bookings at any restaurant in the last 12 months. */
    public function completedLastYear(int $userId): int
    {
        return Reservation::where('user_id', $userId)
            ->where('status', 'completed')
            ->where('reservation_date', '>=', now()->subYear()->toDateString())
            ->count();
    }

    /** The diner's badge now, and how far the next one is. */
    public function badgeOf(int $userId, ?int $count = null): array
    {
        $n = $this->numbers();
        $count ??= $this->completedLastYear($userId);
        $badge = $count >= $n['platinum_at'] ? 'platinum' : ($count >= $n['gold_at'] ? 'gold' : ($count >= $n['explorer_at'] ? 'explorer' : null));
        $next = match ($badge) {
            null => ['explorer', $n['explorer_at']],
            'explorer' => ['gold', $n['gold_at']],
            'gold' => ['platinum', $n['platinum_at']],
            default => [null, null],
        };

        return [
            'badge' => $badge,
            'badge_name' => $badge ? self::BADGES[$badge] : null,
            'completed_last_12_months' => $count,
            'next_badge' => $next[0],
            'next_badge_name' => $next[0] ? self::BADGES[$next[0]] : null,
            'bookings_to_next' => $next[1] !== null ? max(0, $next[1] - $count) : null,
        ];
    }

    public function availableVoucher(int $userId): ?object
    {
        return DB::table('user_vouchers')->where('user_id', $userId)->where('status', 'available')->orderBy('id')->first();
    }

    /**
     * A booking was marked Completed: give its points once, and the Explorer voucher the first time the
     * diner reaches the Explorer badge. Never throws (the caller must not fail because of rewards).
     */
    public function rewardCompletedBooking(Reservation $reservation): void
    {
        try {
            if (!$reservation->user_id || $reservation->status !== 'completed') {
                return;
            }
            $n = $this->numbers();
            $withPreorder = $reservation->orders()->where('payment_status', 'paid')->exists();
            $points = $withPreorder ? $n['points_per_preorder_booking'] : $n['points_per_booking'];
            $type = 'booking'; // one earning per booking (unique reservation_id + type)

            $already = DB::table('loyalty_points')->where('reservation_id', $reservation->id)->where('type', $type)->exists();
            if (!$already && $points > 0) {
                DB::table('loyalty_points')->insert([
                    'user_id' => $reservation->user_id,
                    'points' => $points,
                    'type' => $type,
                    'reservation_id' => $reservation->id,
                    'description' => ($withPreorder ? 'Completed booking with a pre-order at ' : 'Completed booking at ')
                        . ($reservation->restaurant?->name_en ?? 'a restaurant'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($this->completedLastYear((int) $reservation->user_id) >= $n['explorer_at'] && $n['explorer_voucher_egp'] > 0) {
                DB::table('user_vouchers')->insertOrIgnore([
                    'user_id' => $reservation->user_id,
                    'type' => 'explorer',
                    'amount' => $n['explorer_voucher_egp'],
                    'status' => 'available',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Rewards for a completed booking failed', ['reservation_id' => $reservation->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Release E1: an auto-completed booking was corrected to no-show / guest cancelled.
     * Remove any unspent positive points earned from that booking, never leaving a negative balance.
     * Safe to call twice.
     */
    public function reverseCompletedBooking(Reservation $reservation): void
    {
        try {
            $userId = (int) $reservation->user_id;
            if (!$userId) {
                return;
            }

            DB::transaction(function () use ($reservation, $userId) {
                $earnedRows = DB::table('loyalty_points')
                    ->where('reservation_id', $reservation->id)
                    ->where('points', '>', 0)
                    ->lockForUpdate()
                    ->get();
                if ($earnedRows->isEmpty()) {
                    return;
                }
                if (DB::table('loyalty_points')->where('reservation_id', $reservation->id)->where('type', 'reversal')->exists()) {
                    return;
                }

                $earned = (int) $earnedRows->sum('points');
                $balance = (int) DB::table('loyalty_points')->where('user_id', $userId)->sum('points');
                $removable = min($earned, max(0, $balance));
                if ($removable <= 0) {
                    return;
                }

                if ($removable >= $earned) {
                    // All earned points are still unspent: remove the earning rows.
                    DB::table('loyalty_points')
                        ->where('reservation_id', $reservation->id)
                        ->where('points', '>', 0)
                        ->delete();
                } else {
                    // Some points were already spent: reverse only what is still unspent.
                    DB::table('loyalty_points')->insert([
                        'user_id' => $userId,
                        'points' => -$removable,
                        'type' => 'reversal',
                        'reservation_id' => $reservation->id,
                        'description' => 'Reversed points for a corrected booking',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Log::error('Reversing rewards for a corrected booking failed', ['reservation_id' => $reservation->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * What the diner can take off this pre-order. Voucher first (only when all of it fits under Venyo's
     * commission on the order), then points, never more than Venyo's commission in total.
     * Points are used in whole points only.
     */
    public function quote(Order $order, int $userId, bool $useVoucher, bool $usePoints): array
    {
        $cap = max(0.0, round((float) $order->venyo_commission, 2));
        $cap = min($cap, max(0.0, (float) $order->online_amount));
        $left = $cap;

        // Release D2b (D1 test W1): points and a voucher already put on another of his pre-orders that is
        // waiting for payment (made in the last 2 hours) are not offered again, so they cannot be used twice.
        $held = Order::whereHas('reservation', fn($q) => $q->where('user_id', $userId))
            ->where('id', '!=', $order->id)
            ->where('payment_status', '!=', 'paid')
            ->whereNull('rewards_taken_at')
            ->where('created_at', '>=', now()->subHours(2))
            ->where(fn($q) => $q->where('points_used', '>', 0)->orWhereNotNull('voucher_id'))
            ->get(['points_used', 'voucher_id']);
        $heldPoints = (int) $held->sum('points_used');
        $heldVoucherIds = $held->pluck('voucher_id')->filter()->all();

        $voucher = $useVoucher ? $this->availableVoucher($userId) : null;
        if ($voucher && in_array($voucher->id, $heldVoucherIds)) {
            $voucher = null;
        }
        $voucherDiscount = 0.0;
        if ($voucher && (float) $voucher->amount <= $left) {
            $voucherDiscount = (float) $voucher->amount;
            $left -= $voucherDiscount;
        } else {
            $voucher = null;
        }

        $pointsUsed = 0;
        $pointsDiscount = 0.0;
        if ($usePoints && $left > 0) {
            $perPoint = $this->numbers()['egp_per_1000_points'] / 1000;
            if ($perPoint > 0) {
                $pointsUsed = (int) min(max(0, $this->balance($userId) - $heldPoints), floor($left / $perPoint + 1e-9));
                $pointsDiscount = round($pointsUsed * $perPoint, 2);
            }
        }

        return [
            'cap' => $cap,
            'voucher_id' => $voucher?->id,
            'voucher_discount' => $voucherDiscount,
            'points_used' => max(0, $pointsUsed),
            'points_discount' => $pointsDiscount,
            'discount' => round($voucherDiscount + $pointsDiscount, 2),
        ];
    }

    /** Put the chosen rewards on a new order: the deposit and Venyo's commission go down; the restaurant's share stays. */
    public function applyToOrder(Order $order, array $quote): void
    {
        if ($quote['discount'] <= 0) {
            return;
        }
        $order->points_used = $quote['points_used'];
        $order->points_discount = $quote['points_discount'];
        $order->voucher_id = $quote['voucher_id'];
        $order->voucher_discount = $quote['voucher_discount'];
        $order->online_amount = round((float) $order->online_amount - $quote['discount'], 2);
        $order->venyo_commission = round((float) $order->venyo_commission - $quote['discount'], 2);
        $order->save();
    }

    /**
     * The order is paid (or fully covered by rewards): take the points and the voucher, once.
     * If the diner spent the same points or voucher on another order in the meantime, Venyo absorbs the
     * difference (logged), because the diner already paid the lower amount.
     */
    public function takeRewards(Order $order): void
    {
        if ($order->rewards_taken_at || ((int) $order->points_used <= 0 && !$order->voucher_id)) {
            return;
        }
        $userId = (int) ($order->reservation?->user_id ?? 0);
        if (!$userId) {
            return;
        }

        DB::transaction(function () use ($order, $userId) {
            $fresh = Order::whereKey($order->id)->lockForUpdate()->first();
            if (!$fresh || $fresh->rewards_taken_at) {
                return;
            }
            if ((int) $fresh->points_used > 0) {
                $balance = $this->balance($userId);
                $take = min((int) $fresh->points_used, max(0, $balance));
                if ($take < (int) $fresh->points_used) {
                    Log::warning('Rewards: fewer points than used on the order; Venyo absorbs the rest', [
                        'order_id' => $fresh->id, 'points_used' => $fresh->points_used, 'balance' => $balance,
                    ]);
                }
                if ($take > 0) {
                    DB::table('loyalty_points')->insert([
                        'user_id' => $userId,
                        'points' => -$take,
                        'type' => 'spent',
                        'order_id' => $fresh->id,
                        'description' => 'Used on pre-order ' . $fresh->order_number,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
            if ($fresh->voucher_id) {
                $done = DB::table('user_vouchers')->where('id', $fresh->voucher_id)->where('status', 'available')
                    ->update(['status' => 'used', 'used_order_id' => $fresh->id, 'used_at' => now(), 'updated_at' => now()]);
                if (!$done) {
                    Log::warning('Rewards: voucher already used on another order; Venyo absorbs it', ['order_id' => $fresh->id, 'voucher_id' => $fresh->voucher_id]);
                }
            }
            $fresh->rewards_taken_at = now();
            $fresh->save();
        });
    }

    /* ---------------------------------------------------------------------------------------------
     * Release D2: the restaurant's ladder (Loyalty Final V3 A1-A5) and the badge perks (C2).
     * The restaurant pays these treats, in food or on the bill; Venyo only reminds the host.
     * ------------------------------------------------------------------------------------------- */

    /** The default ladder: visit number => treat. The restaurant can change the words or switch it off. */
    public const DEFAULT_TREATS = [
        2 => 'A free dessert',
        3 => "10% off this visit's bill (the guest becomes a Regular)",
        5 => 'A welcome treat (the guest becomes a VIP)',
    ];

    public const BADGE_PERKS = [
        'explorer' => 'Explorer badge, first visit here: a welcome dessert',
        'gold' => 'Gold badge, first visit here: a welcome drink and the best available table',
        'platinum' => 'Platinum badge: treat the guest as a VIP from the first visit (instant booking and a gesture on arrival)',
    ];

    /** The restaurant's ladder: ['enabled' => bool, 'treats' => [2 => text, 3 => text, 5 => text]]. */
    public function ladderOf(\App\Models\Restaurant $restaurant): array
    {
        $saved = is_array($restaurant->ladder_treats) ? $restaurant->ladder_treats : [];
        $treats = [];
        foreach (self::DEFAULT_TREATS as $visit => $default) {
            $treats[$visit] = array_key_exists((string) $visit, $saved['treats'] ?? [])
                ? trim((string) $saved['treats'][(string) $visit])
                : $default;
        }

        return ['enabled' => (bool) ($saved['enabled'] ?? true), 'treats' => $treats];
    }

    /**
     * What the host should give on this booking: the ladder treat of this visit (2nd, 3rd or 5th visit at this
     * restaurant) and, at a Badge-friendly restaurant, the badge perk of a badge holder's first visit.
     */
    public function treatsForBooking(\App\Models\Restaurant $restaurant, Reservation $reservation): array
    {
        $out = ['visit_number' => null, 'treat' => null, 'badge_perk' => null];
        if (!$reservation->user_id || in_array($reservation->status, ['canceled', 'cancelled', 'rejected', 'no_show'], true)) {
            return $out;
        }
        // Release D4: the guest ladder and the badge perks are part of CRM, so they need a current subscription.
        if (!$restaurant->hasCurrentSubscription()) {
            return $out;
        }
        $visits = app(CrmService::class)->visitsOfUser($restaurant, (int) $reservation->user_id);
        // A completed booking is already counted in his visits; an open one is the next visit.
        $visitNumber = $reservation->status === 'completed' ? $visits : $visits + 1;
        $out['visit_number'] = $visitNumber;

        $ladder = $this->ladderOf($restaurant);
        if ($ladder['enabled'] && !empty($ladder['treats'][$visitNumber])) {
            $out['treat'] = $this->ordinal($visitNumber) . ' visit: ' . $ladder['treats'][$visitNumber];
        }

        if ($restaurant->isBadgeFriendlyNow() && $visitNumber === 1) {
            $badge = $this->badgeOf((int) $reservation->user_id)['badge'];
            if ($badge) {
                $out['badge_perk'] = self::BADGE_PERKS[$badge];
            }
        }

        return $out;
    }

    private function ordinal(int $n): string
    {
        return $n . (in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th'));
    }

    /** Everything the diner's "My Status & Badges" page shows. */
    public function summaryFor(User $user): array
    {
        $n = $this->numbers();
        $balance = $this->balance((int) $user->id);
        $voucher = DB::table('user_vouchers')->where('user_id', $user->id)->orderBy('id')->first();

        return array_merge($this->badgeOf((int) $user->id), [
            'points' => $balance,
            'points_value_egp' => $this->pointsValue($balance),
            'voucher' => $voucher ? [
                'type' => $voucher->type,
                'amount' => (float) $voucher->amount,
                'status' => $voucher->status,
                'used_at' => $voucher->used_at,
            ] : null,
            'rules' => $n + ['commission_percent' => Setting::commissionPercent()],
            'history' => DB::table('loyalty_points')->where('user_id', $user->id)->orderByDesc('id')->limit(50)
                ->get(['points', 'type', 'description', 'created_at']),
        ]);
    }
}

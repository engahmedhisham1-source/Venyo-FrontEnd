<?php

namespace App\Services;

use App\Models\Restaurant;
use App\Models\TimeSlot;
use App\Models\TimeSlotException;
use App\Models\Reservation;

/**
 * Release E2: Table Deposit logic.
 *
 * - Effective deposit check for (time_slot_id, reservation_date):
 *   if time_slot_exceptions.table_deposit_required is not null, use it;
 *   otherwise use time_slots.table_deposit_required.
 *   Only active if restaurant.table_deposit_amount > 0.
 *
 * - VIPs skip it: 5+ completed visits at that restaurant (including manager-edited prior_visits).
 *   If VIP, set table_deposit_status = 'waived_vip' and table_deposit_amount = 0.
 *
 * - Non-VIP on deposit-required slot: set table_deposit_amount =
 *   restaurant.table_deposit_amount * guests_count and table_deposit_status = 'pending'.
 *
 * - Pre-order replaces unpaid table deposit: if reservation has
 *   table_deposit_status = 'pending' and a pre-order is paid/confirmed on it,
 *   mark table_deposit_status = 'replaced_by_preorder'.
 */
class TableDepositService
{
    /** Get the effective table_deposit_required for a slot/date, honoring exceptions. */
    public static function getEffectiveTableDepositRequired(int $timeSlotId, string $reservationDate, int $restaurantId): ?bool
    {
        $restaurant = Restaurant::find($restaurantId);
        if (!$restaurant) {
            return null;
        }

        $exception = TimeSlotException::where('time_slot_id', $timeSlotId)
            ->where('exception_date', $reservationDate)
            ->first();

        // withoutGlobalScopes: archived slots must still resolve (old reservations keep their slot).
        $slot = TimeSlot::withoutGlobalScopes()->with('restaurant')->find($timeSlotId);
        if (!$slot) {
            return false;
        }

        if ($exception && $exception->table_deposit_required !== null) {
            return $exception->table_deposit_required;
        }

        return $slot->table_deposit_required;
    }

    /** Check if a table deposit is required for a reservation. */
    public static function isDepositRequired(int $timeSlotId, string $reservationDate, int $restaurantId, ?int $userId = null): bool
    {
        $restaurant = Restaurant::find($restaurantId);
        if (!$restaurant || $restaurant->table_deposit_amount <= 0) {
            return false;
        }

        $effectiveRequired = self::getEffectiveTableDepositRequired($timeSlotId, $reservationDate, $restaurantId);
        if (!$effectiveRequired) {
            return false;
        }

        // VIP check: 5+ completed visits at this restaurant (including manager-edited prior_visits)
        if ($userId !== null) {
            $visits = app(CrmService::class)->visitsOfUser($restaurant, $userId);
            if ($visits >= CrmService::VIP_AT) {
                return false; // VIPs skip the deposit entirely
            }
        }

        return true;
    }

    /** Apply table deposit to a reservation (call after creation/completeReservation). */
    public static function applyToReservation(Reservation $reservation, ?int $userId = null): void
    {
        $restaurant = $reservation->restaurant;
        if (!$restaurant) {
            return;
        }

        $date = $reservation->reservation_date instanceof \DateTimeInterface
            ? $reservation->reservation_date->format('Y-m-d')
            : (string) $reservation->reservation_date;

        // Deposit is only possible when the restaurant set a per-guest amount
        // and the slot/date effectively requires it (exception overrides slot).
        $effectiveRequired = (int) $restaurant->table_deposit_amount > 0
            && self::getEffectiveTableDepositRequired($reservation->time_slot_id, $date, $restaurant->id);

        if (!$effectiveRequired) {
            $reservation->table_deposit_amount = null;
            $reservation->table_deposit_status = null;
            $reservation->table_deposit_paid_at = null;
            $reservation->table_deposit_payment_transaction_id = null;
            $reservation->table_deposit_payout_id = null;
            $reservation->save();
            return;
        }

        // VIP waiver: 5+ completed visits at this restaurant (incl. manager-edited
        // prior_visits, via CrmService::visitsOfUser). Checked BEFORE pending so
        // VIPs are recorded as waived_vip instead of falling into the null branch.
        $visitsUserId = $userId ?? $reservation->user_id;
        if ($visitsUserId !== null
            && app(CrmService::class)->visitsOfUser($restaurant, $visitsUserId) >= CrmService::VIP_AT) {
            $reservation->table_deposit_amount = 0;
            $reservation->table_deposit_status = 'waived_vip';
            $reservation->table_deposit_paid_at = now();
            $reservation->table_deposit_payment_transaction_id = null;
            $reservation->table_deposit_payout_id = null;
            $reservation->save();
            return;
        }

        // Non-VIP on deposit-required slot: per-guest amount x guests.
        $reservation->table_deposit_amount = $restaurant->table_deposit_amount * $reservation->guests_count;
        $reservation->table_deposit_status = 'pending';
        $reservation->table_deposit_paid_at = null;
        $reservation->table_deposit_payment_transaction_id = null;
        $reservation->table_deposit_payout_id = null;
        $reservation->save();
    }

    /** Check if a pre-order replaces an unpaid table deposit. */
    public static function applyPreOrderReplacement(Reservation $reservation): bool
    {
        if ($reservation->table_deposit_status !== 'pending') {
            return false;
        }

        // If a pre-order on this reservation is paid/confirmed, replace the deposit
        $paidOrder = $reservation->orders()
            ->where('payment_status', 'paid')
            ->orderByDesc('id')
            ->first();

        if ($paidOrder) {
            $reservation->table_deposit_status = 'replaced_by_preorder';
            $reservation->table_deposit_amount = 0;
            $reservation->table_deposit_paid_at = now();
            $reservation->save();
            return true;
        }

        return false;
    }
}

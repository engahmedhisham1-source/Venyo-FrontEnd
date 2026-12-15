<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\TimeSlot;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReservationService
{
    public function bookingCountForSlot(int $slotId, string $date): int
    {
        return Reservation::where('time_slot_id', $slotId)
            ->where('reservation_date', $date)
            ->whereIn('status', TimeSlot::CAPACITY_STATUSES)
            ->count();
    }

    public function isSlotAtCapacity(int $slotId, string $date): bool
    {
        // Capacity is set per restaurant (Release 3), not a fixed number for everyone.
        $slot = TimeSlot::with('restaurant')->findOrFail($slotId);

        return $this->bookingCountForSlot($slotId, $date) >= $this->capacityOf($slot);
    }

    /** Release B: a slot can have its own number of bookings; empty means the restaurant's number. */
    public function capacityOf(TimeSlot $slot): int
    {
        if ((int) $slot->capacity > 0) {
            return (int) $slot->capacity;
        }
        return $slot->restaurant ? $slot->restaurant->slotCapacity() : TimeSlot::MAX_BOOKINGS_PER_DAY;
    }

    /**
     * Release B: the choice the restaurant made for one slot on one date:
     * 'open' (everyone), 'closed' (nobody) or 'regulars' (Regular and VIP diners only).
     */
    public function accessOf(TimeSlot $slot, string $date): string
    {
        $exception = \App\Models\TimeSlotException::where('time_slot_id', $slot->id)
            ->where('exception_date', $date)
            ->first();
        if (!$exception) {
            return 'open';
        }
        if (in_array($exception->access, ['open', 'closed', 'regulars'], true)) {
            return $exception->access;
        }
        return $exception->is_active ? 'open' : 'closed';
    }

    public function isAvailable(int $slotId, string $date, ?int $userId = null): bool
    {
        $slot = TimeSlot::findOrFail($slotId);
        $dateObj = Carbon::parse($date);
        $restaurant = $slot->restaurant;

        // 0. The last bookable slot is one hour before closing (B4).
        if (!$restaurant->isWithinBookingWindow($slot->start_time)) {
            return false;
        }

        // 1. The restaurant's choice for this slot on this date (Release B: three choices)
        $access = $this->accessOf($slot, $date);
        if ($access === 'closed') {
            return false;
        }
        if ($access === 'regulars'
            && !($userId && app(CrmService::class)->isRegularOrVip($restaurant, $userId))) {
            return false;
        }

        // 2. Check if the slot is in the past (if date is today)
        if ($date === now()->toDateString()) {
            if (Carbon::parse($slot->start_time)->isPast()) {
                return false;
            }
        }

        // 3. Daily capacity (max bookings per slot per day)
        if ($this->isSlotAtCapacity($slotId, $date)) {
            return false;
        }

        return true;
    }

    public function getAvailableSlots(int $restaurantId, string $date, ?int $userId = null): array
    {
        $slots = TimeSlot::where('restaurant_id', $restaurantId)
            ->orderBy('start_time')
            ->get();

        $restaurant = \App\Models\Restaurant::find($restaurantId);
        $capacity = $restaurant ? $restaurant->slotCapacity() : TimeSlot::MAX_BOOKINGS_PER_DAY;

        // Release E2: a VIP diner (5+ completed visits at this restaurant) skips the table deposit.
        $dinerIsVip = false;
        if ($restaurant && $userId) {
            $dinerIsVip = app(CrmService::class)->visitsOfUser($restaurant, $userId) >= CrmService::VIP_AT;
        }

        // Hide slots later than one hour before closing (B4). Applies to existing
        // slots too, without waiting for the restaurant to regenerate.
        if ($restaurant) {
            $slots = $slots->filter(fn ($s) => $restaurant->isWithinBookingWindow($s->start_time))->values();
        }

        $allSlots = [];

        foreach ($slots as $slot) {
            $bookedCount = $this->bookingCountForSlot($slot->id, $date);
            $isAvailable = $this->isAvailable($slot->id, $date, $userId);
            $slot->setRelation('restaurant', $restaurant);

            $allSlots[] = [
                'id' => $slot->id,
                'time' => Carbon::parse($slot->start_time)->format('g:i A'),
                'raw_time' => $slot->start_time,
                'is_available' => $isAvailable,
                'booked_count' => $bookedCount,
                'max_bookings' => $this->capacityOf($slot),
                // Release B: kept for Regular and VIP diners of this restaurant on this date
                'members_only' => $this->accessOf($slot, $date) === 'regulars',
                // Release E2: effective table-deposit requirement for this date
                // (per-date exception overrides the slot default), for the booking UI.
                'table_deposit_required' => (bool) TableDepositService::getEffectiveTableDepositRequired($slot->id, $date, $restaurantId),
                'table_deposit_waived_vip' => $dinerIsVip,
            ];
        }

        return $allSlots;
    }

    public function lockSlot(int $userId, int $restaurantId, int $slotId, string $date, int $guests): ?Reservation
    {
        return DB::transaction(function () use ($userId, $restaurantId, $slotId, $date, $guests) {
            // 1. Check if user already has a pending/hold reservation (any date) or accepted (same date)
            $existing = Reservation::where('user_id', $userId)
                ->where('restaurant_id', $restaurantId)
                ->where(function ($q) use ($date) {
                    $q->where('status', 'pending')
                        ->orWhere(function ($sq) {
                            $sq->where('status', 'hold')
                                ->where('locked_until', '>', now());
                        })
                        ->orWhere(function ($sq) use ($date) {
                            $sq->where('status', 'accepted')
                                ->where('reservation_date', $date);
                        });
                })
                ->lockForUpdate()
                ->exists();

            if ($existing) {
                throw new \Exception('You already have an active booking or session at this restaurant. Please complete or cancel it before booking another.');
            }

            // 2. Lock the TimeSlot record
            $slot = TimeSlot::where('id', $slotId)
                ->lockForUpdate()
                ->first();

            if (!$slot) {
                throw new \Exception('Selected time slot is no longer available.');
            }

            // 3. Re-verify availability inside transaction with the locked slot
            if (!$this->isAvailable($slotId, $date, $userId)) {
                return null;
            }

            return Reservation::create([
                'user_id' => $userId,
                'restaurant_id' => $restaurantId,
                'time_slot_id' => $slotId,
                'reservation_date' => $date,
                'reservation_time' => $slot->start_time,
                'guests_count' => $guests,
                'status' => 'hold',
                'locked_until' => now()->addMinutes(10),
            ]);
        });
    }

    public function cancel(int $userId, int $reservationId): bool
    {
        $reservation = Reservation::where('id', $reservationId)
            ->where('user_id', $userId)
            ->whereIn('status', ['pending', 'accepted', 'hold'])
            ->first();

        if (!$reservation) {
            return false;
        }

        // Atomic: cannot overwrite a status the restaurant just set.
        return $reservation->transitionStatus(['pending', 'accepted', 'hold'], 'canceled', ['canceled_by' => 'diner']);
    }

    public function completeReservation(int $reservationId, array $details): ?Reservation
    {
        $reservation = Reservation::findOrFail($reservationId);

        if ($reservation->locked_until && $reservation->locked_until->isPast()) {
            $reservation->update(['status' => 'canceled', 'canceled_by' => 'system']);
            return null;
        }

        $restaurant = $reservation->restaurant;
        $status = $restaurant->auto_accept ? 'accepted' : 'pending';

        $reservation->update(array_merge($details, [
            'locked_until' => null,
            'status' => $status,
            // The moment the request reaches the restaurant (starts the 10-minute answer rule).
            // NOTE: completed_at is NOT set here any more; it means "visit completed".
            'requested_at' => now(),
            'acceptance_type' => $restaurant->auto_accept ? 'auto' : null,
        ]));

        // Release E2: apply table deposit rules.
        // - If deposit required & pending, auto-accept restaurants keep booking in 'hold'
        //   until payment is confirmed (Paymob callback moves it to accepted/auto).
        // - Manual-accept restaurants: booking submits as 'pending' with no payment yet;
        //   diner pays only after restaurant accepts.
        $reservation->refresh();
        \App\Services\TableDepositService::applyToReservation($reservation, $reservation->user_id);
        $reservation->refresh();

        if ($reservation->table_deposit_status === 'pending' && $restaurant->auto_accept) {
            // Keep in hold until Paymob success callback transitions to accepted/auto
            $reservation->update([
                'status' => 'hold',
                'acceptance_type' => null,
                'requested_at' => null,
            ]);
            $reservation->refresh();
        }

        return $reservation;
    }

    public function cleanupLocks(): void
    {
        Reservation::where('status', 'hold')
            ->whereNotNull('locked_until')
            ->where('locked_until', '<', now())
            ->update(['status' => 'canceled', 'canceled_by' => 'system']);
    }

    public function autoCancelPending(): void
    {
        $traceId = \App\Services\LoggingService::getTraceId();
        $now = now();
        $reservations = Reservation::where('status', 'pending')
            ->where(function ($query) use ($now) {
                $query->where('created_at', '<', $now->subHours(24))
                    ->orWhere(function ($q) use ($now) {
                        $q->where('reservation_date', '<', $now->toDateString())
                            ->orWhere(function ($sq) use ($now) {
                                $sq->where('reservation_date', $now->toDateString())
                                    ->where('reservation_time', '<', $now->toTimeString());
                            });
                    });
            })
            ->get();

        foreach ($reservations as $reservation) {
            // Atomic: skip it if the restaurant answered in the meantime.
            if (!$reservation->transitionStatus(['pending'], 'canceled', ['canceled_by' => 'system'])) {
                continue;
            }
            \Illuminate\Support\Facades\Log::channel('api')->info('Auto-canceled reservation', [
                'trace_id' => $traceId,
                'reservation_id' => $reservation->id,
                'reason' => 'No response from restaurant',
            ]);
            $reservation->user->notify(new \App\Notifications\ReservationStatusUpdated($reservation));
        }
    }
}

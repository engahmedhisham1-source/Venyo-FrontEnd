<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ReservationController extends BaseController
{
    /** Release D3: "Guest cancelled" can be marked only this many minutes after the booking time. */
    public const GUEST_CANCEL_AFTER_MINUTES = 90;

    public function index(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $reservations = $restaurant->reservations()
            ->with(['user', 'timeSlot', 'campaign'])
            ->withCount('orders')
            ->withSum('orders as preorder_total', 'total')
            ->where('status', '!=', 'hold')
            ->submitted() // Release 2: hide unfinished bookings that were never sent to the restaurant
            ->when($request->input('status'), function ($query, $status) {
                $query->where('status', $status);
            })
            ->when($request->input('date'), function ($query, $date) {
                $query->where('reservation_date', $date);
            })
            // Release E1: 1-tap open bookings list (past-time accepted only).
            ->when($request->boolean('open_only'), function ($query) {
                $query->openPast(now('Africa/Cairo'));
            })
            ->orderBy('reservation_date', 'desc')
            ->orderBy('reservation_time', 'desc')
            ->paginate($request->get('limit', 15));

        $crm = app(\App\Services\CrmService::class);
        $campaigns = app(\App\Services\CampaignService::class);
        $badges = [];
        $venyoBadges = [];
        $reliabilities = [];
        $loyalty = app(\App\Services\LoyaltyService::class);

        $reservations->getCollection()->transform(function ($reservation) use ($restaurant, $crm, $campaigns, $loyalty, &$badges, &$venyoBadges, &$reliabilities) {
            // Release B: gold badge for Regular and VIP diners of this restaurant
            if ($reservation->user_id && !array_key_exists($reservation->user_id, $badges)) {
                $badges[$reservation->user_id] = $crm->loyaltyBadge($restaurant, (int) $reservation->user_id);
                // Release D1: the diner's Venyo badge (Explorer, Gold, Platinum), shown to every host
                $venyoBadges[$reservation->user_id] = $loyalty->badgeOf((int) $reservation->user_id)['badge'];
            }
            // Release E1: Venyo-wide diner reliability (host-only; never on diner endpoints)
            if ($reservation->user_id && !array_key_exists($reservation->user_id, $reliabilities)) {
                $reliabilities[$reservation->user_id] = Reservation::reliabilityFor((int) $reservation->user_id);
            }

            // Release D2: the ladder treat due on this visit and the badge perk of a first visit
            $treats = $loyalty->treatsForBooking($restaurant, $reservation);

            return [
                'badge' => $reservation->user_id ? $badges[$reservation->user_id] : null,
                'venyo_badge' => $reservation->user_id ? $venyoBadges[$reservation->user_id] : null,
                'treat_due' => $treats['treat'],
                'badge_perk' => $treats['badge_perk'],
                // Release B: the campaign tag (null for a normal booking)
                'campaign' => $reservation->campaign_id ? $campaigns->tagFor($reservation->campaign) : null,
                'id' => $reservation->hashed_id,
                'reservation_date' => optional($reservation->reservation_date)->format('Y-m-d'),
                'reservation_time' => $reservation->reservation_time,
                'guests_count' => $reservation->guests_count,
                'status' => $reservation->status,
                'auto_completed_at' => optional($reservation->auto_completed_at)->toIso8601String(),
                'status_corrected_at' => optional($reservation->status_corrected_at)->toIso8601String(),
                'correction_deadline' => $reservation->auto_completed_at
                    ? $reservation->auto_completed_at->copy()->addDays(7)->toIso8601String()
                    : null,
                'diner_reliability' => $reservation->user_id ? $reliabilities[$reservation->user_id] : null,
                'occasion' => $reservation->occasion,
                'has_preorder' => ((int) $reservation->orders_count) > 0,
                'orders_count' => (int) $reservation->orders_count,
                'preorder_total' => (float) ($reservation->preorder_total ?? 0),
                'user' => $reservation->user ? [
                    'id' => $reservation->user->hashed_id,
                    'name' => $reservation->user->name,
                    // Release A (CRM): the restaurant never receives the diner's email address.
                    'phone' => $reservation->user->phone,
                ] : null,
                'time_slot' => $reservation->timeSlot ? [
                    'id' => $reservation->timeSlot->hashed_id,
                    'start_time' => $reservation->timeSlot->start_time,
                ] : null,
            ];
        });

        return $this->paginate($reservations, 'Reservations retrieved successfully');
    }

    public function show(Request $request, $id): JsonResponse
    {
        // Decode ID if it's hashed
        if (!is_numeric($id)) {
            $id = Reservation::decodeId($id);
        }

        $restaurant = $request->user()->restaurant;
        $reservation = $restaurant->reservations()
            ->with(['user', 'timeSlot', 'orders.items.menuItem'])
            ->find($id);

        if (!$reservation) {
            return $this->error('Reservation not found', 404);
        }

        // Release A (CRM): the restaurant never receives the diner's email address.
        // (The same resource is also used for the diner's own view, so it is removed here.)
        $data = (new \App\Http\Resources\ReservationResource($reservation))->resolve();
        if (isset($data['user']) && is_array($data['user'])) {
            unset($data['user']['email']);
        }
        // Release B: the campaign tag and the Regular / VIP badge
        $data['campaign'] = $reservation->campaign_id
            ? app(\App\Services\CampaignService::class)->tagFor($reservation->campaign)
            : null;
        $data['badge'] = $reservation->user_id
            ? app(\App\Services\CrmService::class)->loyaltyBadge($restaurant, (int) $reservation->user_id)
            : null;
        // Release D1: the diner's Venyo badge (Explorer, Gold, Platinum)
        $data['venyo_badge'] = $reservation->user_id
            ? app(\App\Services\LoyaltyService::class)->badgeOf((int) $reservation->user_id)['badge']
            : null;
        // Release D2: the ladder treat due on this visit and the badge perk of a first visit
        $treats = app(\App\Services\LoyaltyService::class)->treatsForBooking($restaurant, $reservation);
        $data['treat_due'] = $treats['treat'];
        $data['badge_perk'] = $treats['badge_perk'];
        $data['visit_number'] = $treats['visit_number'];
        // Release E1: closing/correction fields and Venyo-wide diner reliability (host-only)
        $data['auto_completed_at'] = $reservation->auto_completed_at ? $reservation->auto_completed_at->toIso8601String() : null;
        $data['status_corrected_at'] = $reservation->status_corrected_at ? $reservation->status_corrected_at->toIso8601String() : null;
        $data['correction_deadline'] = $reservation->auto_completed_at
            ? $reservation->auto_completed_at->copy()->addDays(7)->toIso8601String()
            : null;
        $data['diner_reliability'] = $reservation->user_id
            ? Reservation::reliabilityFor((int) $reservation->user_id)
            : null;

        return $this->success($data, 'Reservation details retrieved successfully');
    }

    public function updateStatus(Request $request, $id): JsonResponse
    {
        // Decode ID if it's hashed
        if (!is_numeric($id)) {
            $id = Reservation::decodeId($id);
        }

        $restaurant = $request->user()->restaurant;
        $reservation = $restaurant->reservations()->find($id);

        if (!$reservation) {
            return $this->error('Reservation not found', 404);
        }

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:accepted,rejected,canceled,completed,no_show',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $newStatus = $request->input('status');

        // Enforce valid transitions so Accept cannot run on canceled/rejected/etc.
        $allowedFrom = [
            'accepted' => ['pending'],
            'rejected' => ['pending'],
            'canceled' => ['accepted'],
            'completed' => ['accepted'],
            'no_show' => ['accepted'],
        ];

        $current = $reservation->status;
        $isAutoCompletedCorrection = false;

        // Release E1: 7-day correction window for auto-completed bookings only.
        // Manually completed bookings stay locked, and so does anything after 7 days.
        if ($current === 'completed' && in_array($newStatus, ['no_show', 'canceled'], true)) {
            if (!$reservation->auto_completed_at) {
                return $this->error(
                    "Cannot mark reservation as {$newStatus} while it is completed.",
                    422
                );
            }
            $correctionDeadline = $reservation->auto_completed_at->copy()->addDays(7);
            if (now('Africa/Cairo')->gt($correctionDeadline)) {
                return $this->error(
                    'The 7-day correction window for this auto-completed booking has ended.',
                    422
                );
            }
            $allowedFrom[$newStatus] = ['completed'];
            $isAutoCompletedCorrection = true;
        }

        if (!isset($allowedFrom[$newStatus]) || !in_array($current, $allowedFrom[$newStatus], true)) {
            return $this->error(
                "Cannot mark reservation as {$newStatus} while it is {$current}.",
                422
            );
        }

        // Completed requires the booking time to have passed (Release C4, E85), Guest cancelled requires
        // 1.5 hours after (Release D3), and No-show (Decision B191) is allowed at any time while accepted.
        $reservationAt = \Carbon\Carbon::parse(
            $reservation->reservation_date->toDateString() . ' ' . $reservation->reservation_time,
            'Africa/Cairo'
        );

        // Release D3 (Boss, B127 and 12 December): the restaurant never cancels a booking. The host's
        // "Guest cancelled" button records that the GUEST cancelled (he told the host he is not coming),
        // and it works only 1.5 hours after the booking time. Before that only the diner himself can
        // cancel, so a paid pre-order can never be dropped by the restaurant before the guest's time.
        if ($newStatus === 'canceled') {
            $allowedAt = $reservationAt->copy()->addMinutes(self::GUEST_CANCEL_AFTER_MINUTES);
            if ($allowedAt->isFuture()) {
                return $this->error(
                    'You can mark this booking as cancelled by the guest only 1.5 hours after its time (from '
                    . $allowedAt->format('j M, g:i A') . '). Before that, only the guest can cancel it.',
                    422
                );
            }
        }

        if ($newStatus === 'completed') {
            if ($reservationAt->isFuture()) {
                return $this->error('A reservation can only be marked completed once its time has come (' . $reservationAt->format('j M, g:i A') . ').', 422);
            }
        }

        // Record how/who for exact statistics (Release 2).
        $extra = [];
        if ($newStatus === 'completed') {
            $extra['completed_at'] = now();      // "completed" = the restaurant pressed Complete
        }
        if ($newStatus === 'accepted') {
            $extra['acceptance_type'] = 'manual'; // accepted by hand by the restaurant
        }
        if ($newStatus === 'canceled') {
            $extra['canceled_by'] = 'diner'; // Release D3: the host records the guest's own cancellation
        }
        if ($isAutoCompletedCorrection) {
            $extra['completed_at'] = null;
            $extra['status_corrected_at'] = now('Africa/Cairo');
        }

        // SAFETY (Release 1): re-check the status under a lock and change it in
        // one step, so this click can never collide with the automatic cancel
        // (or a diner's own cancel) running at the same moment.
        if (!$reservation->transitionStatus($allowedFrom[$newStatus], $newStatus, $extra)) {
            return $this->error(
                "This reservation was just changed (it is now {$reservation->status}). Please refresh the page.",
                409
            );
        }

        // Keep stored notification payloads in sync so Accept/Reject hide after action.
        $this->syncReservationCreatedNotificationStatus($request->user(), $reservation, $newStatus);

        if ($isAutoCompletedCorrection) {
            // Release E1: the booking is no longer a completed visit; remove unspent points.
            app(\App\Services\LoyaltyService::class)->reverseCompletedBooking($reservation->fresh());
        }

        if ($newStatus === 'completed') {
            // Release A (CRM): the diner becomes a guest of this restaurant (never blocks the status change).
            try {
                app(\App\Services\CrmService::class)->ensureGuestForReservation($reservation);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('CRM guest creation failed', [
                    'reservation_id' => $reservation->id,
                    'error' => $e->getMessage(),
                ]);
            }

            // Release D1: Venyo Rewards points for the diner, and his Explorer voucher when he reaches it.
            app(\App\Services\LoyaltyService::class)->rewardCompletedBooking($reservation->fresh());

            // Release C: no payout here any more. A completed booking's deposit share is paid in the
            // weekly payout (every Thursday; see WeeklyPayoutService).
        }

        // Notify Customer. No email for "no_show" (the diner did not come) and none for
        // "completed": the status email template has no "completed" wording and used to
        // send a wrong "your request expired" email when the restaurant pressed Complete.
        if (in_array($newStatus, ['accepted', 'rejected'], true)) {
            $reservation->user->notify(new \App\Notifications\ReservationStatusUpdated($reservation));
        }

        // Release D3: the guest is told that his booking was marked cancelled at his request, so he can
        // contact Venyo if that is wrong.
        if ($newStatus === 'canceled' && $reservation->user) {
            $reservation->user->notify(new \App\Notifications\GuestCancellationRecorded($reservation));
        }

        // Email the restaurant its own copy of the decision — staff often accept
        // on one device and cook from another.
        if (in_array($newStatus, ['accepted', 'rejected'], true) && $reservation->restaurant?->owner) {
            $reservation->restaurant->owner->notify(
                new \App\Notifications\OwnerReservationDecision($reservation)
            );
        }

        return $this->success($reservation, "Reservation marked as {$newStatus} successfully");
    }

    /**
     * Update reservation.created notification payloads after accept/reject/etc.
     */
    protected function syncReservationCreatedNotificationStatus($owner, Reservation $reservation, string $status): void
    {
        if (!$owner) {
            return;
        }

        $hashedId = $reservation->hashed_id;

        $owner->notifications()
            ->where('type', \App\Notifications\ReservationCreated::class)
            ->get()
            ->each(function ($notification) use ($hashedId, $status) {
                $data = $notification->data ?? [];
                if (($data['type'] ?? null) !== 'reservation.created') {
                    return;
                }
                if (($data['reservation_id'] ?? null) !== $hashedId) {
                    return;
                }
                if (($data['status'] ?? null) === $status) {
                    return;
                }
                $data['status'] = $status;
                $notification->forceFill(['data' => $data])->save();
            });
    }
}

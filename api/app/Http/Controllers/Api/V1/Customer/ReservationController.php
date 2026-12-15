<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\MenuCategoryResource;
use App\Http\Resources\Customer\CustomerReservationResource;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\Restaurant;
use App\Models\TimeSlot;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ReservationController extends BaseController
{
    protected $reservationService;

    public function __construct(ReservationService $reservationService)
    {
        $this->reservationService = $reservationService;
    }

    public function lockSlot(Request $request): JsonResponse
    {
        // Require verified email
        if (!$request->user()->hasVerifiedEmail()) {
            return $this->error('Please verify your email address before making a reservation.', 403);
        }

        $rawRestaurantId = $request->input('restaurant_id');
        $rawSlotId = $request->input('time_slot_id');

        $restaurantId = Restaurant::decodeId($rawRestaurantId) ?? (is_numeric($rawRestaurantId) ? (int) $rawRestaurantId : null);
        $slotId = TimeSlot::decodeId($rawSlotId) ?? (is_numeric($rawSlotId) ? (int) $rawSlotId : null);

        $validator = Validator::make(array_merge($request->all(), [
            'restaurant_id' => $restaurantId,
            'time_slot_id' => $slotId,
        ]), [
            'restaurant_id' => 'required|exists:restaurants,id',
            'time_slot_id' => 'required|exists:time_slots,id',
            'date' => 'required|date|after_or_equal:today',
            'guests_count' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $restaurant = Restaurant::find($restaurantId);
        if (!$restaurant || !$restaurant->is_active || !$restaurant->is_reservable) {
            return $this->error('Restaurant is not accepting reservations currently', 422);
        }

        try {
            $reservation = $this->reservationService->lockSlot(
                $request->user()->id,
                $restaurantId,
                $slotId,
                $request->input('date'),
                $request->input('guests_count')
            );

            if (!$reservation) {
                return $this->error('Slot is no longer available.', 422);
            }

            // Release B: a booking that came from the diner's personal campaign link gets the campaign tag
            // when the date, day and time match the offer. Otherwise it is a normal booking.
            $offerNote = null;
            if ($request->filled('offer')) {
                try {
                    $offerNote = app(\App\Services\CampaignService::class)
                        ->attach($reservation, (string) $request->input('offer'), $request->user());
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('Campaign tag failed', ['error' => $e->getMessage()]);
                }
            }

            return $this->success([
                'reservation_id' => $reservation->hashed_id,
                'locked_until' => $reservation->locked_until,
                'offer_applied' => (bool) $reservation->fresh()->campaign_id,
                'offer_note' => $offerNote,
            ], 'Slot locked successfully for 10 minutes');
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * Get reservation details securely for the completion page.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $decodedId = Reservation::decodeId($id) ?? (is_numeric($id) ? (int) $id : null);

        $reservation = $request->user()->reservations()
            ->with(['restaurant', 'timeSlot'])
            ->where('id', $decodedId)
            ->first();

        if (!$reservation) {
            return $this->error('Reservation not found or cannot be viewed.', 404);
        }

        return $this->success(new CustomerReservationResource($reservation), 'Reservation details retrieved.');
    }

    /**
     * Complete the reservation with additional details.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $rawResId = $request->input('reservation_id');
        $reservationId = Reservation::decodeId($rawResId) ?? (is_numeric($rawResId) ? (int) $rawResId : null);

        $validator = Validator::make(array_merge($request->all(), [
            'reservation_id' => $reservationId,
        ]), [
            'reservation_id' => 'required|exists:reservations,id',
            'occasion' => 'nullable|string|max:255',
            'instagram_handle' => 'nullable|string|max:255',
            'special_request' => 'nullable|string|max:1000',
            'dietary_preferences' => 'nullable|string|max:1000',
            'allergies' => 'nullable|string|max:1000',
            'subscribe_newsletter' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $reservationExists = $request->user()->reservations()
            ->where('id', $reservationId)
            ->exists();

        if (!$reservationExists) {
            return $this->forbidden('You do not have permission to complete this reservation.');
        }

        $reservation = $this->reservationService->completeReservation($reservationId, [
            'occasion' => $request->input('occasion'),
            'instagram_handle' => $request->input('instagram_handle'),
            'special_request' => $request->input('special_request'),
            'dietary_preferences' => $request->input('dietary_preferences'),
            'allergies' => $request->input('allergies'),
            'visit_frequency' => $request->input('visit_frequency'),
            'favorite_table' => $request->input('visit_frequency') === 'returning'
                ? $request->input('favorite_table')
                : null,
            'subscribe_newsletter' => $request->input('subscribe_newsletter', false),
        ]);

        if (!$reservation) {
            return $this->error('Reservation lock expired. Please try again.', 422);
        }

        // Notify Restaurant Owner immediately (sync, no queue needed)
        if ($reservation->restaurant && $reservation->restaurant->owner) {
            $reservation->restaurant->owner->notifyNow(new \App\Notifications\ReservationCreated($reservation));
        }

        // Send confirmation email to customer (queued)
        $reservation->user->notify(new \App\Notifications\CustomerReservationConfirmation($reservation));

        $message = $reservation->status === 'accepted'
            ? 'Reservation confirmed successfully!'
            : 'Reservation submitted successfully and is pending approval.';

        return $this->success(new CustomerReservationResource($reservation->load(['restaurant', 'timeSlot'])), $message);
    }

    public function index(Request $request): JsonResponse
    {
        $this->reservationService->cleanupLocks();

        $reservations = $request->user()->reservations()
            ->with(['restaurant', 'timeSlot', 'review'])
            ->where(function ($query) {
                $query->where('status', '!=', 'hold')
                    ->orWhere(function ($q) {
                        $q->where('status', 'hold')
                            ->where('locked_until', '>', now());
                    });
            })
            ->orderBy('reservation_date', 'desc')
            ->orderBy('reservation_time', 'desc')
            ->paginate($request->get('limit', 15))
            ->through(fn($reservation) => new CustomerReservationResource($reservation));

        return $this->paginate($reservations);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $decodedId = Reservation::decodeId($id) ?? (is_numeric($id) ? (int) $id : null);

        // Find the reservation before cancelling to get details
        $reservation = Reservation::with(['restaurant.owner', 'user'])
            ->where('id', $decodedId)
            ->where('user_id', $request->user()->id)
            ->first();

        $cancelled = $this->reservationService->cancel($request->user()->id, $decodedId);

        if (!$cancelled) {
            return $this->error('Reservation cannot be cancelled.', 422);
        }

        // Notify Restaurant Owner immediately (Sync)
        if ($reservation && $reservation->restaurant && $reservation->restaurant->owner) {
            $reservation->restaurant->owner->notifyNow(new \App\Notifications\ReservationCanceled($reservation));
        }

        return $this->success(null, 'Reservation cancelled successfully');
    }

    public function getMenu(Request $request, string $id): JsonResponse
    {
        $decodedId = Reservation::decodeId($id) ?? (is_numeric($id) ? (int) $id : null);
        $reservation = $request->user()->reservations()
            ->with('restaurant')
            ->where('id', $decodedId)
            ->first();

        $reservation = $request->user()->reservations()->findOrFail($decodedId);

        // Security: Only allow menu browsing for the owner (handled by findOrFail on relationship)
        // We removed the status check here to allow browsing for pending/hold reservations, etc.

        $categories = $reservation->restaurant->menuCategories()
            ->with([
                'menuItems' => function ($query) {
                    $query->where('is_available', true);
                }
            ])
            ->orderBy('sort_order', 'asc')
            ->get();

        return $this->success(MenuCategoryResource::collection($categories), 'Menu retrieved.');
    }

    public function submitPreOrder(Request $request, string $id): JsonResponse
    {
        $decodedId = Reservation::decodeId($id) ?? (is_numeric($id) ? (int) $id : null);
        $reservation = $request->user()->reservations()
            ->with('restaurant')
            ->where('id', $decodedId)
            ->first();

        if (!$reservation) {
            return $this->error('Reservation not found.', 404);
        }

        // Security: Only allow pre-order submission for accepted reservations
        if ($reservation->status !== 'accepted') {
            return $this->error("Pre-orders can only be submitted for confirmed reservations. Current status: {$reservation->status}.", 403);
        }

        // Check if there's an existing pending order
        $pendingOrder = $reservation->orders()->where('payment_status', 'pending')->first();
        if ($pendingOrder) {
            return $this->error('You already have a pending order. Please complete its payment first.', 400);
        }

        $validator = Validator::make($request->all(), [
            'items' => 'required|array|min:1',
            'items.*.menu_item_id' => 'required',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.special_instructions' => 'nullable|string|max:255',
            'refund_policy_accepted' => 'required|accepted',
            'use_points' => 'nullable|boolean',  // Release D1: Venyo Rewards
            'use_voucher' => 'nullable|boolean',
        ], [
            'refund_policy_accepted.required' => 'You must accept the no-refund policy.',
            'refund_policy_accepted.accepted' => 'You must accept the no-refund policy.',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        // Calculate total and prepare items
        $total = 0;
        $itemsData = [];

        foreach ($request->input('items') as $item) {
            $rawMenuItemId = $item['menu_item_id'];
            $menuItemId = MenuItem::decodeId($rawMenuItemId) ?? (is_numeric($rawMenuItemId) ? (int) $rawMenuItemId : null);

            $menuItem = MenuItem::find($menuItemId);
            if (!$menuItem)
                continue;

            $instructions = isset($item['special_instructions'])
                ? trim((string) $item['special_instructions'])
                : '';

            $itemsData[] = [
                'menu_item_id' => $menuItem->id,
                'quantity' => $item['quantity'],
                'price' => $menuItem->price,
                'special_instructions' => $instructions !== '' ? $instructions : null,
            ];
            $total += ($menuItem->price * $item['quantity']);
        }

        if (empty($itemsData)) {
            return $this->error('No valid menu items provided.', 422);
        }

        // Create the Order
        $isFreePeriod = config('preorder.free_period_enabled', false);
        $order = $reservation->orders()->create([
            'total' => $total,
            'payment_status' => $isFreePeriod ? 'paid' : 'pending',
            'refund_policy_accepted' => true,
        ]);

        // Calculate the deposit / pay-at-restaurant split.
        // Release C2 (B162): the deposit follows the diner's status at this restaurant.
        $depositStatus = $reservation->restaurant
            ? app(\App\Services\CrmService::class)->statusOfUser($reservation->restaurant, (int) $request->user()->id)
            : 'first_timer';
        $order->calculateSplit($depositStatus);
        $order->save();

        // Create all items under this order
        foreach ($itemsData as $data) {
            $order->items()->create($data);
        }

        // Release D1 (B169, B173): the diner may take his Explorer voucher and his points off the deposit.
        // Never more than Venyo's commission on this order; the restaurant's share stays the same.
        // They are taken from his account only when the deposit is paid (LoyaltyService::takeRewards).
        $loyalty = app(\App\Services\LoyaltyService::class);
        if (!$isFreePeriod && ($request->boolean('use_points') || $request->boolean('use_voucher'))) {
            $quote = $loyalty->quote($order, (int) $request->user()->id, $request->boolean('use_voucher'), $request->boolean('use_points'));
            $loyalty->applyToOrder($order, $quote);
        }

        // Release D1: rewards covered the whole deposit, so there is nothing to pay online.
        if (!$isFreePeriod && (float) $order->online_amount <= 0) {
            $order->update(['payment_status' => 'paid', 'paid_at' => now()]);
            $loyalty->takeRewards($order->fresh());
            if ($reservation->restaurant && $reservation->restaurant->owner) {
                $reservation->restaurant->owner->notifyNow(new \App\Notifications\PreOrderPaid($reservation));
            }

            return $this->success([
                'order_id' => $order->hashed_id,
                'total' => $total,
                'online_amount' => 0,
                'remaining_amount' => $order->remaining_amount,
                'rewards_discount' => round((float) $order->points_discount + (float) $order->voucher_discount, 2),
                'covered_by_rewards' => true,
            ], 'Pre-order confirmed. Your Venyo Rewards covered the deposit.');
        }

        // FREE PERIOD: Skip payment gateway, confirm order directly
        if ($isFreePeriod) {
            // Notify Restaurant Owner
            if ($reservation->restaurant && $reservation->restaurant->owner) {
                $reservation->restaurant->owner->notifyNow(new \App\Notifications\PreOrderCreated($reservation, $order));
            }

            // Notify Customer (Confirmation Email)
            if ($request->user()) {
                $request->user()->notify(new \App\Notifications\CustomerPreOrderConfirmation($order));
            }

            return $this->success([
                'order_id' => $order->hashed_id,
                'total' => $total,
                'free_period' => true,
                'message' => 'Pre-order confirmed! Pay 100% at the restaurant.',
            ], 'Pre-order confirmed successfully. No payment required during promotional period.');
        }

        // NORMAL FLOW: Initiate Paymob payment for the online deposit
        try {
            $paymobService = app(\App\Services\PaymobService::class);
            $paymentResult = $paymobService->createPreOrderPayment($order);

            return $this->success([
                'order_id' => $order->hashed_id,
                'total' => $total,
                'online_amount' => $order->online_amount,
                'remaining_amount' => $order->remaining_amount,
                'iframe_url' => $paymentResult['iframe_url'],
            ], 'Pre-order created. Please complete payment.');

        } catch (\Exception $e) {
            // If payment initiation fails, mark order as failed
            $order->update(['payment_status' => 'failed']);

            \Illuminate\Support\Facades\Log::channel('billing')->error('Pre-order payment initiation failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return $this->error('Failed to initiate payment. Please try again.', 500);
        } finally {
            // Notify Restaurant Owner that a pre-order was created (Pending Payment)
            if (isset($order) && $order->id && $reservation->restaurant && $reservation->restaurant->owner) {
                $reservation->restaurant->owner->notifyNow(new \App\Notifications\PreOrderCreated($reservation, $order));
            }
        }
    }

    /**
     * Retry payment for a pending order
     */
    public function retryPayment(Request $request, string $id): JsonResponse
    {
        $decodedId = \App\Models\Order::decodeId($id) ?? (is_numeric($id) ? (int) $id : null);
        $order = \App\Models\Order::find($decodedId);

        if (!$order) {
            return $this->error('Order not found', 404);
        }

        // Ensure order belongs to logged in user
        $reservation = $order->reservation;
        if (!$reservation || $reservation->user_id !== $request->user()->id) {
            return $this->error('Unauthorized access to order.', 403);
        }

        if ($order->payment_status === 'paid') {
            return $this->error('This order is already paid.', 400);
        }

        try {
            $paymobService = app(\App\Services\PaymobService::class);
            $paymentResult = $paymobService->createPreOrderPayment($order);

            return $this->success([
                'order_id' => $order->hashed_id,
                'online_amount' => $order->online_amount,
                'remaining_amount' => $order->remaining_amount,
                'iframe_url' => $paymentResult['iframe_url'],
            ], 'Payment initiated.');

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::channel('billing')->error('Pre-order payment retry failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return $this->error('Failed to initiate payment. Please try again.', 500);
        }
    }

    /** Release E2: initiate Paymob payment for a reservation's table deposit (0% Venyo commission). */
    public function initiateTableDepositPayment(Request $request, string $id): JsonResponse
    {
        $decodedId = Reservation::decodeId($id) ?? (is_numeric($id) ? (int) $id : null);
        if (!$decodedId) {
            return $this->error('Invalid reservation id.', 422);
        }

        $reservation = Reservation::with(['restaurant', 'user'])
            ->where('id', $decodedId)
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$reservation) {
            return $this->error('Reservation not found.', 404);
        }

        // Only accept payment when a deposit is actually required and pending
        if ($reservation->table_deposit_status !== 'pending') {
            return $this->error('No table deposit is due for this reservation.', 422);
        }

        $amount = (float) $reservation->table_deposit_amount;
        if ($amount <= 0) {
            return $this->error('Invalid table deposit amount.', 422);
        }

        // Manual-accept restaurants: diner pays only after the restaurant accepts.
        // Auto-accept restaurants: booking is in hold; paying now moves it to accepted.
        $restaurant = $reservation->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant not found.', 404);
        }
        if (!$restaurant->auto_accept && $reservation->status !== 'accepted') {
            return $this->error('Table deposit can only be paid after the restaurant accepts your booking.', 422);
        }

        try {
            $paymobService = app(\App\Services\PaymobService::class);
            $paymentResult = $paymobService->createTableDepositPayment($reservation);

            return $this->success([
                'reservation_id' => $reservation->hashed_id,
                'table_deposit_amount' => $amount,
                'iframe_url' => $paymentResult['iframe_url'],
                'transaction_id' => $paymentResult['transaction_id'],
            ], 'Table deposit payment initiated.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::channel('billing')->error('Table deposit payment initiation failed', [
                'reservation_id' => $reservation->id,
                'error' => $e->getMessage(),
            ]);
            return $this->error('Failed to initiate table deposit payment. Please try again.', 500);
        }
    }
}

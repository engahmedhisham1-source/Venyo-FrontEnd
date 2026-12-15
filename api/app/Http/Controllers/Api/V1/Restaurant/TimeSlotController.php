<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\TimeSlot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TimeSlotController extends BaseController
{
    /**
     * List all time slots for the restaurant for a specific date.
     * Includes reservation counts and availability exceptions.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $date = $request->query('date', now()->toDateString());

        $capacity = $restaurant->slotCapacity();
        $reservationService = app(\App\Services\ReservationService::class);

        $slots = $restaurant->slots()
            ->orderBy('start_time')
            ->get()
            ->map(function ($slot) use ($restaurant, $date, $capacity, $reservationService) {
                // Release B: the slot's own number (when set) replaces the restaurant's number
                $capacity = (int) $slot->capacity > 0 ? (int) $slot->capacity : $capacity;
                // Count bookings that consume capacity for this slot on this date
                $reservationCount = $restaurant->reservations()
                    ->where('time_slot_id', $slot->id)
                    ->where('reservation_date', $date)
                    ->whereIn('status', TimeSlot::CAPACITY_STATUSES)
                    ->count();

                // Check for exception
                $exception = $restaurant->slotExceptions()
                    ->where('time_slot_id', $slot->id)
                    ->where('exception_date', $date)
                    ->first();

                return [
                    'id' => $slot->id,
                    'hash_id' => $slot->hashed_id,
                    'start_time' => $slot->start_time,
                    'reservation_count' => $reservationCount,
                    'max_bookings' => $capacity,
                    'is_full' => $reservationCount >= $capacity,
                    'beyond_last_slot' => !$restaurant->isWithinBookingWindow($slot->start_time),
                    'is_active' => $exception ? $exception->is_active : true,
                    // Release B: own capacity (null = the restaurant's number) and the choice for this date
                    'own_capacity' => (int) $slot->capacity > 0 ? (int) $slot->capacity : null,
                    'access' => $reservationService->accessOf($slot, $date),
                    // Release E2: effective table-deposit requirement for this date
                    // (per-date exception overrides the slot default) + the slot default itself.
                    'table_deposit_required' => $exception && $exception->table_deposit_required !== null
                        ? (bool) $exception->table_deposit_required
                        : (bool) $slot->table_deposit_required,
                    'slot_table_deposit_required' => (bool) $slot->table_deposit_required,
                ];
            });

        return $this->success([
            'date' => $date,
            'capacity' => $capacity,
            'slots' => $slots
        ], 'Time slots retrieved successfully');
    }

    /**
     * Store a new time slot (Template).
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $validator = Validator::make($request->all(), [
            'start_time' => 'required|date_format:H:i',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        if (!$restaurant->isWithinBookingWindow($request->input('start_time'))) {
            return $this->error(
                'The last time slot must start at least one hour before closing time (' . \Carbon\Carbon::parse($restaurant->closing_time)->format('g:i A') . ').',
                422
            );
        }

        // The same time must never exist twice. A hidden (archived) copy is brought back instead.
        $time = $request->input('start_time');
        $existing = $restaurant->slots()->withoutGlobalScopes()
            ->where('start_time', 'like', $time . '%')
            ->first();

        if ($existing) {
            if ($existing->archived_at === null) {
                return $this->error('A time slot at ' . \Carbon\Carbon::parse($time)->format('g:i A') . ' already exists.', 422);
            }
            $existing->update(['archived_at' => null]);
            return $this->success($existing, 'Time slot template created successfully', 201);
        }

        $slot = $restaurant->slots()->create([
            'start_time' => $time,
        ]);

        return $this->success($slot, 'Time slot template created successfully', 201);
    }

    /**
     * Set how many bookings ONE time slot accepts per day (Release 3, B5).
     */
    public function updateCapacity(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $validator = Validator::make($request->all(), [
            'capacity' => 'required|integer|min:1|max:50',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $restaurant->update(['slot_capacity' => (int) $request->input('capacity')]);

        return $this->success(['capacity' => $restaurant->slotCapacity()], 'Bookings per time slot updated.');
    }

    /**
     * Release B: one slot's own number of bookings. Empty (null) = use the restaurant's number.
     */
    public function updateSlotCapacity(Request $request, int $id): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $validator = Validator::make($request->all(), [
            'capacity' => 'nullable|integer|min:1|max:50',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $slot = $restaurant->slots()->find($id);
        if (!$slot) {
            return $this->error('Time slot not found or access denied.', 404);
        }

        $slot->update(['capacity' => $request->filled('capacity') ? (int) $request->input('capacity') : null]);

        return $this->success([
            'own_capacity' => $slot->capacity ? (int) $slot->capacity : null,
            'max_bookings' => $slot->capacity ? (int) $slot->capacity : $restaurant->slotCapacity(),
        ], 'Bookings for this time slot updated.');
    }

    /**
     * Toggle availability for a specific slot on a specific date.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function toggleAvailability(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;

        // Release B: three choices per slot per date. The old on/off switch still works.
        if ($request->filled('access') && !$request->has('is_active')) {
            $request->merge(['is_active' => $request->input('access') !== 'closed']);
        }

        $validator = Validator::make($request->all(), [
            'slot_id' => 'required', // Manual check for ownership (Fix #5)
            'date' => 'required|date',
            'is_active' => 'required|boolean',
            'access' => 'nullable|in:open,closed,regulars',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        // Verify ownership (Fix #5)
        $slot = $restaurant->slots()->find($request->slot_id);
        if (!$slot) {
            return $this->error('Time slot not found or access denied.', 404);
        }

        $exception = $restaurant->slotExceptions()->updateOrCreate(
            [
                'time_slot_id' => $request->slot_id,
                'exception_date' => $request->date,
            ],
            [
                'is_active' => $request->is_active,
                'access' => $request->input('access') ?: ($request->boolean('is_active') ? 'open' : 'closed'),
            ]
        );

        return $this->success($exception, 'Availability updated for ' . $request->date);
    }

    /**
     * Regenerate slots based on restaurant hours.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function regenerate(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant->opening_time || !$restaurant->closing_time) {
            return $this->error('Opening and closing hours must be set first.', 422);
        }

        $restaurant->generateTimeSlots();

        return $this->success(null, 'Time slots regenerated based on operating hours.');
    }

    /**
     * Delete a time slot template.
     *
     * @param int $id
     * @param Request $request
     * @return JsonResponse
     */
    public function destroy(int $id, Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        $slot = $restaurant->slots()->find($id);

        if (!$slot) {
            return $this->error('Time slot not found', 404);
        }

        // SAFETY (Release 1): a slot that has reservations is archived, never
        // deleted, so reservations, pre-orders and payments are never erased.
        $result = $slot->deleteOrArchive();

        return $this->success(
            ['result' => $result],
            $result === 'archived'
                ? 'Time slot removed from booking. Its past reservations were kept.'
                : 'Time slot template deleted successfully'
        );
    }

    /** Release E2: toggle table_deposit_required for a recurring time slot (no date) or per-date exception. */
    public function updateTableDepositRequired(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $validator = Validator::make($request->all(), [
            'slot_id' => 'required',
            'table_deposit_required' => 'required|boolean',
            'date' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $slot = $restaurant->slots()->find($request->slot_id);
        if (!$slot) {
            return $this->error('Time slot not found or access denied.', 404);
        }

        if ($request->filled('date')) {
            // Per-date exception: create or update TimeSlotException row
            // Per-date exception: change ONLY the deposit flag. The slot's
            // availability/access for this date must stay untouched.
            $exception = $restaurant->slotExceptions()->firstOrNew([
                'time_slot_id' => $request->slot_id,
                'exception_date' => $request->date,
            ]);
            if (!$exception->exists) {
                $exception->is_active = true;
                $exception->access = 'open';
            }
            $exception->table_deposit_required = $request->boolean('table_deposit_required');
            $exception->save();
            return $this->success($exception, 'Table deposit requirement updated for ' . $request->date);
        } else {
            // Update the base slot's table_deposit_required column directly
            $slot->update(['table_deposit_required' => $request->boolean('table_deposit_required')]);
            return $this->success(['table_deposit_required' => $slot->table_deposit_required], 'Table deposit requirement updated for slot');
        }
    }

}

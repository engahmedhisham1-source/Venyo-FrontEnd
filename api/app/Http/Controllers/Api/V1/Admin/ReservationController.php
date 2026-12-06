<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReservationController extends BaseController
{
    /**
     * List all reservations with filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Reservation::with(['user:id,name,phone', 'restaurant:id,name_en']);

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by restaurant
        if ($request->filled('restaurant_id')) {
            $query->where('restaurant_id', $request->restaurant_id);
        }

        // Filter by date range
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('reservation_date', [$request->start_date, $request->end_date]);
        }

        // DataTables search
        $search = $request->input('search.value', $request->input('search', ''));
        if (!empty($search) && is_string($search)) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', fn($u) => $u->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%"))
                    ->orWhereHas('restaurant', fn($r) => $r->where('name_en', 'like', "%{$search}%"))
                    ->orWhere('id', $search);
            });
        }

        // Total records (before filtering)
        $totalRecords = Reservation::count();
        $filteredRecords = $query->count();

        // DataTables server-side ordering
        $orderColumnIndex = (int) $request->input('order.0.column', 0);
        $orderDir = $request->input('order.0.dir', 'desc') === 'asc' ? 'asc' : 'desc';

        $columnMap = [
            0 => 'id',
            3 => 'reservation_date',
            4 => 'reservation_time',
            5 => 'guests_count',
            6 => 'status',
        ];

        $orderColumn = $columnMap[$orderColumnIndex] ?? 'reservation_date';
        $query->orderBy($orderColumn, $orderDir);

        // If ordering by date, add secondary sort by time
        if ($orderColumn === 'reservation_date') {
            $query->orderBy('reservation_time', $orderDir);
        }

        // Pagination
        $start = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 15);
        $reservations = $query->skip($start)->take($length)->get();

        // Return DataTables server-side format
        return response()->json([
            'draw' => (int) $request->input('draw', 1),
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $reservations,
        ]);
    }

    /**
     * Show reservation details.
     */
    public function show(int $id): JsonResponse
    {
        $reservation = Reservation::with([
            'user:id,name,email,phone',
            'restaurant:id,name_en,name_ar',
            'timeSlot',
            'orders.items.menuItem:id,name_en,name_ar,price',
            'review',
        ])->find($id);

        if (!$reservation) {
            return $this->error('Reservation not found', 404);
        }

        return $this->success($reservation, 'Reservation details retrieved successfully');
    }

    /**
     * Update reservation status.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $reservation = Reservation::findOrFail($id);

        if ($request->has('status')) {
            $reservation->status = $request->status;
            $reservation->save();
        }

        return $this->success($reservation, 'Reservation updated successfully');
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatisticsController extends BaseController
{
    public function index(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant)
            return $this->error('Restaurant not found', 404);

        $today = now()->toDateString();

        // Release E1: past-time accepted bookings that the host still must close.
        $openBookingsCount = $restaurant->reservations()
            ->openPast(now('Africa/Cairo'))
            ->count();

        // Release 2 (exact numbers): only really-submitted reservations are counted
        // (unfinished "hold" bookings are ignored), and guests are counted only for
        // reservations that are confirmed or completed (not canceled, rejected, no-show).
        $stats = [
            'open_bookings_count' => $openBookingsCount,
            'overview' => [
                'total_reservations' => $restaurant->reservations()->submitted()->count(),
                'completed_reservations' => $restaurant->reservations()->where('status', 'completed')->count(),
                'today_reservations' => $restaurant->reservations()->submitted()
                    ->where('reservation_date', $today)
                    ->whereIn('status', ['pending', 'accepted', 'completed'])->count(),
                'canceled_reservations' => $restaurant->reservations()->submitted()->where('status', 'canceled')->count(),
                'no_show_reservations' => $restaurant->reservations()->where('status', 'no_show')->count(),
                'total_guests' => $restaurant->reservations()->where('status', 'completed')->sum('guests_count'),
                'today_guests' => $restaurant->reservations()
                    ->where('reservation_date', $today)
                    ->whereIn('status', ['accepted', 'completed'])->sum('guests_count'),
                'avg_rating' => (float) $restaurant->reviews()->avg('rating'),
            ],
            'status_distribution' => $restaurant->reservations()->submitted()
                ->selectRaw('status, count(*) as count')
                ->groupBy('status')
                ->get()
                ->pluck('count', 'status'),
            'daily_trends' => $restaurant->reservations()
                ->selectRaw('DATE(reservation_date) as date, SUM(guests_count) as count')
                ->whereIn('status', ['accepted', 'completed'])
                ->where('reservation_date', '>=', now()->subDays(30))
                ->groupBy('date')
                ->orderBy('date')
                ->get(),
            'recent_reservations' => $restaurant->reservations()
                // Only what the dashboard shows. The restaurant must never receive the diner's
                // email, Google id, private admin note or birthday.
                ->with('user:id,name,phone')
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get(),
            'recent_reviews' => $restaurant->reviews()
                ->with('user:id,name')
                ->latest()
                ->limit(5)
                ->get(),
            'visit_trends' => $restaurant->visits()
                ->selectRaw('DATE(created_at) as date, count(*) as count')
                ->where('created_at', '>=', now()->subDays(30))
                ->groupBy('date')
                ->orderBy('date')
                ->get(),
        ];

        return $this->success($stats, 'Restaurant statistics retrieved successfully');
    }
}

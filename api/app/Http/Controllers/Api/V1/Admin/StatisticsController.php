<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\User;
use App\Models\Restaurant;
use App\Models\Reservation;
use App\Models\Invoice;
use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StatisticsController extends BaseController
{
    /**
     * Get dashboard summary statistics.
     */
    public function summary(Request $request): JsonResponse
    {
        $startDate = $request->input('start_date', now()->startOfMonth());
        $endDate = $request->input('end_date', now());

        $stats = [
            'overview' => [
                'total_users' => User::count(),
                'total_restaurants' => Restaurant::count(),
                'active_restaurants' => Restaurant::where('is_active', true)->count(),
                'total_reservations' => Reservation::count(),
                'total_revenue' => Invoice::where('status', 'paid')->sum('amount'),
                'pending_invoices' => Invoice::whereIn(DB::raw('TRIM(LOWER(status))'), ['unpaid', 'pending'])->count(),
                'pending_revenue' => Invoice::whereIn(DB::raw('TRIM(LOWER(status))'), ['unpaid', 'pending'])->sum('amount'),
                'active_subscriptions' => \App\Models\Subscription::where('status', 'active')->count(),
            ],
            'today' => [
                'reservations' => Reservation::whereDate('created_at', today())->count(),
                'new_users' => User::whereDate('created_at', today())->count(),
                'revenue' => Invoice::where('status', 'paid')->whereDate('paid_at', today())->sum('amount'),
            ],
            'reservations_by_status' => Reservation::selectRaw('status, count(*) as count')
                ->groupBy('status')
                ->get()
                ->pluck('count', 'status'),
            'monthly_trends' => Reservation::selectRaw('MONTH(created_at) as month, count(*) as count')
                ->whereYear('created_at', now()->year)
                ->groupBy('month')
                ->orderBy('month')
                ->get(),
            'top_restaurants' => Restaurant::with(['subArea.area'])
                ->withCount('reservations')
                ->orderBy('reservations_count', 'desc')
                ->limit(5)
                ->get(),
            'revenue_by_month' => Invoice::selectRaw('MONTH(created_at) as month, sum(amount) as total')
                ->where('status', 'paid')
                ->whereYear('created_at', now()->year)
                ->groupBy('month')
                ->orderBy('month')
                ->get(),
        ];

        return $this->success($stats, 'Dashboard statistics retrieved successfully');
    }

    /**
     * Reservation analytics - rejection rates, peak hours, conversion.
     */
    public function reservations(Request $request): JsonResponse
    {
        $startDate = \Illuminate\Support\Carbon::parse($request->input('start_date', now()->startOfMonth()))->startOfDay();
        $endDate = \Illuminate\Support\Carbon::parse($request->input('end_date', now()))->endOfDay();

        // Most rejecting restaurants
        $mostRejections = Restaurant::select('restaurants.id', 'restaurants.name_en', 'restaurants.logo_path')
            ->withCount(['reservations as total_count' => fn($q) => $q->whereBetween('created_at', [$startDate, $endDate])])
            ->withCount(['reservations as rejected_count' => fn($q) => $q->where('status', 'rejected')->whereBetween('created_at', [$startDate, $endDate])])
            ->having('total_count', '>', 0)
            ->having('rejected_count', '>', 0)
            ->orderByRaw('rejected_count / total_count DESC')
            ->limit(10)
            ->get()
            ->map(function ($r) {
                $r->rejection_rate = $r->total_count > 0 ? round(($r->rejected_count / $r->total_count) * 100, 1) : 0;
                return $r;
            });

        // Most cancellations
        $mostCancellations = Restaurant::select('restaurants.id', 'restaurants.name_en', 'restaurants.logo_path')
            ->withCount(['reservations as canceled_count' => fn($q) => $q->where('status', 'canceled')->whereBetween('created_at', [$startDate, $endDate])])
            ->having('canceled_count', '>', 0)
            ->orderBy('canceled_count', 'desc')
            ->limit(10)
            ->get();

        // Peak hours (hour of day)
        $peakHours = Reservation::selectRaw('HOUR(reservation_time) as hour, count(*) as count')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('hour')
            ->orderBy('hour')
            ->get();

        // Peak days (day of week)
        $peakDays = Reservation::selectRaw('DAYOFWEEK(reservation_date) as day, count(*) as count')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        // Status breakdown
        $statusBreakdown = Reservation::selectRaw('status, count(*) as count')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('status')
            ->get()
            ->pluck('count', 'status');

        // Conversion rate
        $total = Reservation::whereBetween('created_at', [$startDate, $endDate])->count();
        $confirmed = Reservation::where('status', 'confirmed')->whereBetween('created_at', [$startDate, $endDate])->count();
        $completed = Reservation::where('status', 'completed')->whereBetween('created_at', [$startDate, $endDate])->count();

        $stats = [
            'most_rejections' => $mostRejections,
            'most_cancellations' => $mostCancellations,
            'peak_hours' => $peakHours,
            'peak_days' => $peakDays,
            'status_breakdown' => $statusBreakdown,
            'conversion' => [
                'total' => $total,
                'confirmed' => $confirmed,
                'completed' => $completed,
                'confirmation_rate' => $total > 0 ? round(($confirmed / $total) * 100, 1) : 0,
                'completion_rate' => $confirmed > 0 ? round(($completed / $confirmed) * 100, 1) : 0,
            ],
            'avg_party_size' => Reservation::whereBetween('created_at', [$startDate, $endDate])->avg('guests_count'),
        ];

        return $this->success($stats, 'Reservation analytics retrieved successfully');
    }

    /**
     * Revenue analytics.
     */
    public function revenue(Request $request): JsonResponse
    {
        $startDate = \Illuminate\Support\Carbon::parse($request->input('start_date', now()->startOfYear()))->startOfDay();
        $endDate = \Illuminate\Support\Carbon::parse($request->input('end_date', now()))->endOfDay();

        // Monthly revenue
        $monthlyRevenue = Invoice::selectRaw('YEAR(created_at) as year, MONTH(created_at) as month, sum(amount) as total')
            ->where('status', 'paid')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('year', 'month')
            ->orderBy('year')
            ->orderBy('month')
            ->get();

        // Revenue by plan
        $revenueByPlan = Invoice::join('subscriptions', 'invoices.subscription_id', '=', 'subscriptions.id')
            ->join('plans', 'subscriptions.plan_id', '=', 'plans.id')
            ->selectRaw('plans.name_en as plan_name, sum(invoices.amount) as total')
            ->where('invoices.status', 'paid')
            ->whereBetween('invoices.created_at', [$startDate, $endDate])
            ->groupBy('plans.id', 'plans.name_en')
            ->get();

        // Active subscriptions count
        $activeSubscriptions = Subscription::where('status', 'active')
            ->where('expires_at', '>', now())
            ->count();

        // MRR (Monthly Recurring Revenue)
        $mrr = Subscription::where('status', 'active')
            ->where('expires_at', '>', now())
            ->join('plans', 'subscriptions.plan_id', '=', 'plans.id')
            ->sum('plans.price');

        $stats = [
            'total_revenue' => Invoice::where('status', 'paid')->whereBetween('created_at', [$startDate, $endDate])->sum('amount'),
            'pending_revenue' => Invoice::where('status', 'pending')->sum('amount'),
            'monthly_revenue' => $monthlyRevenue,
            'revenue_by_plan' => $revenueByPlan,
            'active_subscriptions' => $activeSubscriptions,
            'mrr' => $mrr,
            'avg_invoice_value' => Invoice::where('status', 'paid')->whereBetween('created_at', [$startDate, $endDate])->avg('amount'),
        ];

        return $this->success($stats, 'Revenue analytics retrieved successfully');
    }

    /**
     * Restaurant performance analytics.
     */
    public function restaurants(Request $request): JsonResponse
    {
        $startDate = \Illuminate\Support\Carbon::parse($request->input('start_date', now()->startOfMonth()))->startOfDay();
        $endDate = \Illuminate\Support\Carbon::parse($request->input('end_date', now()))->endOfDay();

        // Best rated
        $bestRated = Restaurant::where('reviews_count', '>', 0)
            ->orderBy('rating', 'desc')
            ->limit(10)
            ->get(['id', 'name_en', 'logo_path', 'rating', 'reviews_count']);

        // Most reservations
        $mostReservations = Restaurant::withCount(['reservations' => fn($q) => $q->whereBetween('created_at', [$startDate, $endDate])])
            ->orderBy('reservations_count', 'desc')
            ->limit(10)
            ->get(['id', 'name_en', 'logo_path']);

        // Never activated (registered but never went active)
        $neverActivated = Restaurant::where('is_active', false)
            ->whereDoesntHave('reservations')
            ->count();

        // Distribution by area
        $byArea = Restaurant::join('sub_areas', 'restaurants.sub_area_id', '=', 'sub_areas.id')
            ->join('areas', 'sub_areas.area_id', '=', 'areas.id')
            ->selectRaw('areas.name_en as area, count(*) as count')
            ->groupBy('areas.id', 'areas.name_en')
            ->orderBy('count', 'desc')
            ->get();

        // Distribution by cuisine
        $byCuisine = DB::table('cuisine_restaurant')
            ->join('cuisine_types', 'cuisine_restaurant.cuisine_type_id', '=', 'cuisine_types.id')
            ->selectRaw('cuisine_types.name_en as cuisine, count(*) as count')
            ->groupBy('cuisine_types.id', 'cuisine_types.name_en')
            ->orderBy('count', 'desc')
            ->limit(10)
            ->get();

        $stats = [
            'total' => Restaurant::count(),
            'active' => Restaurant::where('is_active', true)->count(),
            'inactive' => Restaurant::where('is_active', false)->count(),
            'never_activated' => $neverActivated,
            'best_rated' => $bestRated,
            'most_reservations' => $mostReservations,
            'by_area' => $byArea,
            'by_cuisine' => $byCuisine,
        ];

        return $this->success($stats, 'Restaurant analytics retrieved successfully');
    }

    /**
     * User analytics.
     */
    public function users(Request $request): JsonResponse
    {
        $startDate = \Illuminate\Support\Carbon::parse($request->input('start_date', now()->startOfMonth()))->startOfDay();
        $endDate = \Illuminate\Support\Carbon::parse($request->input('end_date', now()))->endOfDay();

        // New registrations over time
        $registrations = User::selectRaw('DATE(created_at) as date, count(*) as count')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Active users (made reservation in last 30 days)
        $activeUsers = User::whereHas('reservations', fn($q) => $q->where('created_at', '>=', now()->subDays(30)))
            ->count();

        // Top users by reservations
        $topUsers = User::withCount('reservations')
            ->orderBy('reservations_count', 'desc')
            ->limit(10)
            ->get(['id', 'name', 'email', 'avatar_path']);

        $stats = [
            'total' => User::count(),
            'active' => User::where('is_active', true)->count(),
            'inactive' => User::where('is_active', false)->count(),
            'new_this_period' => User::whereBetween('created_at', [$startDate, $endDate])->count(),
            'active_last_30_days' => $activeUsers,
            'registrations' => $registrations,
            'top_users' => $topUsers,
        ];

        return $this->success($stats, 'User analytics retrieved successfully');
    }
}

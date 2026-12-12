<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\Customer\CustomerRestaurantResource;
use App\Http\Resources\MenuCategoryResource;
use App\Models\Restaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class RestaurantController extends BaseController
{
    /**
     * List all restaurants with advanced filtering and searching.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $restaurants = QueryBuilder::for(Restaurant::class)
            ->allowedFilters([
                AllowedFilter::callback('name', function ($query, $value) {
                    $query->where(function ($q) use ($value) {
                        $q->where('name_en', 'LIKE', "%{$value}%")
                            ->orWhere('name_ar', 'LIKE', "%{$value}%")
                            ->orWhere('slug', 'LIKE', "%{$value}%");
                    });
                }),
                AllowedFilter::callback('area_id', function ($query, $value) {
                    $decoded = \App\Models\Area::decodeId($value);
                    if ($decoded) {
                        $query->whereHas('subArea', function ($q) use ($decoded) {
                            $q->where('area_id', $decoded);
                        });
                    }
                }),
                AllowedFilter::callback('sub_area_id', function ($query, $value) {
                    $decoded = \App\Models\SubArea::decodeId($value);
                    if ($decoded)
                        $query->where('sub_area_id', $decoded);
                }),
                AllowedFilter::callback('restaurant_type_id', function ($query, $value) {
                    $decoded = \App\Models\RestaurantType::decodeId($value);
                    if ($decoded)
                        $query->where('restaurant_type_id', $decoded);
                }),
                AllowedFilter::callback('cuisine_type_id', function ($query, $value) {
                    $decoded = \App\Models\CuisineType::decodeId($value);
                    if ($decoded) {
                        $query->whereHas('cuisines', function ($q) use ($decoded) {
                            $q->where('cuisine_type_id', $decoded);
                        });
                    }
                }),
                AllowedFilter::callback('is_promoted', function ($query, $value) {
                    if ($value) {
                        $query->promoted();
                    }
                }),
            ])
            ->allowedSorts(['created_at', 'rating'])
            ->with(['activePromotion'])
            ->withBoostRank()
            ->where('is_active', true)
            // Release C2 (B165, B174): without an explicit "sort", the diner's choice in "order" applies:
            // relevance (default), most_booked, top_rated or newest.
            ->when(!$request->filled('sort'), fn($q) => $this->applyOrder($q, (string) $request->get('order', 'relevance')))
            ->with(['area', 'subArea', 'type', 'cuisines', 'photos', 'facilities', 'reviews.user'])
            ->when(auth('sanctum')->check(), function ($query) {
                $query->withExists([
                    'favorites' => function ($query) {
                        $query->where('user_id', auth('sanctum')->id());
                    }
                ]);
            })
            ->paginate($request->get('limit', 15))
            ->through(fn($restaurant) => new CustomerRestaurantResource($restaurant));

        return $this->paginate($restaurants, 'Restaurants retrieved successfully');
    }

    /**
     * Release C2 (B165, B170, B174): the search order.
     *  relevance   Premier, Promoted, Featured, then free restaurants; inside each level higher rating
     *              first, then more reviews. (Release D2: "Badge-friendly" restaurants, B170, slot in after
     *              Featured, before the other free restaurants.)
     *  most_booked completed bookings in the last 90 days
     *  top_rated   rating, then number of reviews
     *  newest      newest restaurants first
     */
    private function applyOrder($query, string $order)
    {
        switch ($order) {
            case 'most_booked':
                $since = now()->subDays(90)->toDateString();
                $query->orderByRaw(
                    "(SELECT COUNT(*) FROM reservations rb WHERE rb.restaurant_id = restaurants.id AND rb.status = 'completed' AND rb.reservation_date >= ? AND rb.reservation_date <= ?) DESC",
                    [$since, now()->toDateString()]
                );
                break;
            case 'top_rated':
                break;
            case 'newest':
                return $query->orderByDesc('restaurants.created_at')->orderByDesc('restaurants.id');
            default:
                $query->orderBy('boost_rank');
        }

        return $query->orderByDesc('restaurants.rating')
            ->orderByDesc('restaurants.reviews_count')
            ->orderByDesc('restaurants.id');
    }

    /**
     * Get a specific restaurant by slug.
     *
     * @param string $slug
     * @return JsonResponse
     */
    public function show(string $slug): JsonResponse
    {
        $restaurant = Restaurant::where('slug', $slug)
            ->where('is_active', true)
            ->with([
                'area',
                'subArea',
                'type',
                'cuisines',
                'photos',
                'facilities',
                'reviews.user',
                'slots'
            ])
            ->when(auth('sanctum')->check(), function ($query) {
                $query->withExists([
                    'favorites' => function ($query) {
                        $query->where('user_id', auth('sanctum')->id());
                    }
                ]);
            })
            ->first();

        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }

        return $this->success(new CustomerRestaurantResource($restaurant), 'Restaurant details retrieved successfully');
    }

    /**
     * Get a restaurant's menu for read-only browsing (public).
     *
     * Same payload as the pre-order menu, but keyed by restaurant slug and
     * open to guests — the browse page never submits an order.
     *
     * @param string $slug
     * @return JsonResponse
     */
    public function menu(string $slug): JsonResponse
    {
        $restaurant = Restaurant::where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }

        $categories = $restaurant->menuCategories()
            ->with([
                'menuItems' => function ($query) {
                    $query->where('is_available', true);
                }
            ])
            ->orderBy('sort_order', 'asc')
            ->get();

        return $this->success([
            'restaurant' => [
                'name_en' => $restaurant->name_en,
                'name_ar' => $restaurant->name_ar,
                'slug' => $restaurant->slug,
                'logo_url' => $restaurant->logo_url,
            ],
            'categories' => MenuCategoryResource::collection($categories),
        ], 'Menu retrieved successfully');
    }

    /**
     * Get promoted restaurants for the home section.
     *
     * @return JsonResponse
     */
    // public function promoted(): JsonResponse
    // {
    //     $restaurants = Restaurant::where('is_promoted', true)
    //         ->where('is_active', true)
    //         ->where('is_profile_complete', true)
    //         ->with(['area', 'subArea', 'type', 'cuisine', 'photos', 'facilities', 'reviews.user'])
    //         ->when(auth('sanctum')->check(), function ($query) {
    //             $query->withExists([
    //                 'favorites' => function ($query) {
    //                     $query->where('user_id', auth('sanctum')->id());
    //                 }
    //             ]);
    //         })
    //         ->limit(10)
    //         ->get();

    //     return $this->success(CustomerRestaurantResource::collection($restaurants), 'Promoted restaurants retrieved successfully');
    // }

    /**
     * Get consolidated data for the home page.
     *
     * @return JsonResponse
     */
    public function home(): JsonResponse
    {
        $baseQuery = Restaurant::where('is_active', true)
            ->with(['area', 'subArea', 'type', 'cuisines', 'photos', 'facilities', 'reviews.user'])
            ->when(auth('sanctum')->check(), function ($query) {
                $query->withExists([
                    'favorites' => function ($query) {
                        $query->where('user_id', auth('sanctum')->id());
                    }
                ]);
            });

        // 1. Hero/Main Section - Show up to 8 restaurants with promoted first, then by rating
        $today = now()->toDateString();
        // Release C2 (B174): Premier restaurants lead the home page carousel, then Promoted, Featured, then the rest;
        // inside each level higher rating first, then more reviews.
        $promoted = (clone $baseQuery)
            ->with(['activePromotion'])
            ->withBoostRank()
            ->orderBy('boost_rank')
            ->orderByDesc('rating')
            ->orderByDesc('reviews_count')
            ->orderByDesc('created_at')
            ->limit(8)
            ->get();

        // 2. Latest Section - Top 8 latest restaurants
        $latest = (clone $baseQuery)->latest()->limit(8)->get();

        return $this->success([
            'hero' => CustomerRestaurantResource::collection($promoted),
            'latest' => CustomerRestaurantResource::collection($latest),
        ], 'Home data retrieved successfully');
    }

    /**
     * Get available slots for a restaurant on a specific date.
     *
     * @param Request $request
     * @param string $slug
     * @return JsonResponse
     */
    public function availableSlots(Request $request, string $slug): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date|after_or_equal:today',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $restaurant = Restaurant::where('slug', $slug)->first();

        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }

        $reservationService = app(\App\Services\ReservationService::class);
        // Release B: a signed-in diner who is a Regular or VIP of this restaurant can also book
        // the slots the restaurant keeps for its Regulars and VIPs. Signing in stays optional here.
        $user = auth('sanctum')->user();
        $userId = $user instanceof \App\Models\User ? $user->id : null;

        $slots = $reservationService->getAvailableSlots(
            $restaurant->id,
            $request->input('date'),
            $userId
        );

        return $this->success($slots, 'Available slots retrieved successfully');
    }
    /**
     * Track a visit to a restaurant detail page.
     *
     * @param string $slug
     * @return JsonResponse
     */
    public function trackVisit(string $slug): JsonResponse
    {
        $restaurant = Restaurant::where('slug', $slug)->first();

        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }

        $ip = request()->ip();
        $userId = auth('sanctum')->id();
        $date = now()->toDateString();

        // Check for existing visit from this IP or User for this restaurant today
        $query = \App\Models\RestaurantVisit::where('restaurant_id', $restaurant->id)
            ->whereDate('created_at', $date);

        if ($userId) {
            $query->where(function ($q) use ($ip, $userId) {
                $q->where('user_id', $userId)
                    ->orWhere('ip_address', $ip);
            });
        } else {
            $query->where('ip_address', $ip);
        }

        if (!$query->exists()) {
            \App\Models\RestaurantVisit::create([
                'restaurant_id' => $restaurant->id,
                'ip_address' => $ip,
                'user_id' => $userId
            ]);
        }

        return $this->success(null, 'Visit tracked successfully');
    }
}

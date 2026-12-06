<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends BaseController
{
    /**
     * List all reviews with filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Review::with(['user', 'restaurant']);

        // Filter by restaurant
        if ($request->filled('restaurant_id')) {
            $query->where('restaurant_id', $request->restaurant_id);
        }

        // Filter by rating
        if ($request->filled('rating')) {
            $query->where('rating', $request->rating);
        }

        // Filter by visibility
        if ($request->filled('is_visible')) {
            $query->where('is_visible', (bool) $request->is_visible);
        }

        $reviews = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('limit', 15));

        return $this->paginate($reviews, 'Reviews retrieved successfully');
    }

    /**
     * Show review details.
     */
    public function show(int $id): JsonResponse
    {
        $review = Review::with(['user', 'restaurant'])->find($id);

        if (!$review) {
            return $this->error('Review not found', 404);
        }

        return $this->success($review, 'Review details retrieved successfully');
    }

    /**
     * Toggle review visibility.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $review = Review::findOrFail($id);

        if ($request->has('is_visible')) {
            $review->is_visible = $request->is_visible;
        } else {
            $review->is_visible = !$review->is_visible;
        }

        $review->save();

        return $this->success($review, 'Review updated successfully');
    }

    /**
     * Delete review.
     */
    public function destroy(int $id): JsonResponse
    {
        $review = Review::findOrFail($id);
        $review->delete();

        return $this->success(null, 'Review deleted successfully');
    }
}

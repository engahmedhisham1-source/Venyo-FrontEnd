<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PhotoController extends BaseController
{
    /**
     * Upload a photo for the restaurant.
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
            'image' => 'required|image|mimes:jpeg,jpg,png,webp|max:5120', // Explicit mimes (Fix #6)
            'type' => 'nullable|in:logo,cover,gallery',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $type = $request->input('type', 'gallery');
        $path = $request->file('image')->store('restaurants/' . $restaurant->id . '/photos', 'public');
        $fullUrl = url(\Illuminate\Support\Facades\Storage::url($path));

        // For logo and cover, store directly on restaurant model
        if ($type === 'logo') {
            // Delete old logo if exists
            if ($restaurant->logo_path) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($restaurant->logo_path);
            }
            $restaurant->update(['logo_path' => $path]);
            return $this->success(['url' => $fullUrl, 'type' => 'logo'], 'Logo uploaded successfully', 201);
        }

        if ($type === 'cover') {
            // Delete old cover if exists
            if ($restaurant->cover_path) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($restaurant->cover_path);
            }
            $restaurant->update(['cover_path' => $path]);
            return $this->success(['url' => $fullUrl, 'type' => 'cover'], 'Cover photo uploaded successfully', 201);
        }

        // Gallery photo
        $photo = $restaurant->photos()->create([
            'photo_path' => $path,
            'sort_order' => $restaurant->photos()->count(),
        ]);

        return $this->success(['url' => $photo->url, 'id' => $photo->id, 'type' => 'gallery'], 'Photo uploaded successfully', 201);
    }

    /**
     * Delete a photo.
     *
     * @param int $id
     * @param Request $request
     * @return JsonResponse
     */
    public function destroy(string $id, Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        $realId = \App\Models\RestaurantPhoto::decodeId($id);
        $photo = $restaurant->photos()->find($realId);

        if (!$photo) {
            return $this->error('Photo not found', 404);
        }

        \Illuminate\Support\Facades\Storage::disk('public')->delete($photo->photo_path);
        $photo->delete();

        return $this->success(null, 'Photo deleted successfully');
    }

    /**
     * Set a photo as cover.
     *
     * @param int $id
     * @param Request $request
     * @return JsonResponse
     */
    public function setCover(string $id, Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        $realId = \App\Models\RestaurantPhoto::decodeId($id);

        $photo = $restaurant->photos()->find($realId);
        if (!$photo) {
            return $this->error('Photo not found', 404);
        }

        // Reset all covers
        $restaurant->photos()->update(['is_cover' => false]);

        $photo->update(['is_cover' => true]);

        return $this->success(null, 'Cover photo updated successfully');
    }
}

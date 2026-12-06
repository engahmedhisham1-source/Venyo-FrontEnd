<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Banner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class BannerController extends BaseController
{
    public function index(): JsonResponse
    {
        $banners = Banner::orderBy('sort_order')->orderByDesc('id')->get();
        return $this->success($banners, 'Banners retrieved successfully');
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title'       => 'required|string|max:255',
            'tag'         => 'nullable|string|max:255',
            'subtitle'    => 'nullable|string|max:255',
            'button_text' => 'nullable|string|max:255',
            'button_link' => 'nullable|string|max:255',
            'sort_order'  => 'nullable|integer|min:0',
            'is_active'   => 'nullable|boolean',
            'image'       => 'required|image|mimes:jpeg,jpg,png,webp|max:5120',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $path = $request->file('image')->store('banners', 'public');

        $banner = Banner::create([
            'title'       => $request->input('title'),
            'tag'         => $request->input('tag'),
            'subtitle'    => $request->input('subtitle'),
            'button_text' => $request->input('button_text'),
            'button_link' => $request->input('button_link'),
            'sort_order'  => (int) $request->input('sort_order', 0),
            'is_active'   => $request->boolean('is_active', true),
            'image_path'  => $path,
        ]);

        Cache::forget('public_banners');
        return $this->success($banner, 'Banner created successfully', 201);
    }

    public function show(int $id): JsonResponse
    {
        $banner = Banner::find($id);
        if (!$banner) {
            return $this->error('Banner not found', 404);
        }
        return $this->success($banner, 'Banner retrieved successfully');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $banner = Banner::find($id);
        if (!$banner) {
            return $this->error('Banner not found', 404);
        }

        $validator = Validator::make($request->all(), [
            'title'       => 'sometimes|required|string|max:255',
            'tag'         => 'nullable|string|max:255',
            'subtitle'    => 'nullable|string|max:255',
            'button_text' => 'nullable|string|max:255',
            'button_link' => 'nullable|string|max:255',
            'sort_order'  => 'nullable|integer|min:0',
            'is_active'   => 'nullable|boolean',
            'image'       => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $data = $request->only(['title', 'tag', 'subtitle', 'button_text', 'button_link']);

        if ($request->has('sort_order')) {
            $data['sort_order'] = (int) $request->input('sort_order');
        }
        if ($request->has('is_active')) {
            $data['is_active'] = $request->boolean('is_active');
        }

        if ($request->hasFile('image')) {
            if ($banner->image_path) {
                Storage::disk('public')->delete($banner->image_path);
            }
            $data['image_path'] = $request->file('image')->store('banners', 'public');
        }

        $banner->update($data);

        Cache::forget('public_banners');
        return $this->success($banner->fresh(), 'Banner updated successfully');
    }

    public function destroy(int $id): JsonResponse
    {
        $banner = Banner::find($id);
        if (!$banner) {
            return $this->error('Banner not found', 404);
        }

        if ($banner->image_path) {
            Storage::disk('public')->delete($banner->image_path);
        }
        $banner->delete();

        Cache::forget('public_banners');
        return $this->success(null, 'Banner deleted successfully');
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Faq;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class FaqController extends BaseController
{
    public function index(): JsonResponse
    {
        $faqs = Faq::orderBy('sort_order')->orderBy('id')->get();
        return $this->success($faqs, 'FAQs retrieved successfully');
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question'   => 'required|string|max:500',
            'answer'     => 'required|string|max:5000',
            'sort_order' => 'nullable|integer|min:0',
            'is_active'  => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $faq = Faq::create([
            'question'   => $request->input('question'),
            'answer'     => $request->input('answer'),
            'sort_order' => (int) $request->input('sort_order', 0),
            'is_active'  => $request->boolean('is_active', true),
        ]);

        Cache::forget('public_faqs');
        return $this->success($faq, 'FAQ created successfully', 201);
    }

    public function show(int $id): JsonResponse
    {
        $faq = Faq::find($id);
        if (!$faq) {
            return $this->error('FAQ not found', 404);
        }
        return $this->success($faq, 'FAQ retrieved successfully');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $faq = Faq::find($id);
        if (!$faq) {
            return $this->error('FAQ not found', 404);
        }

        $validator = Validator::make($request->all(), [
            'question'   => 'sometimes|required|string|max:500',
            'answer'     => 'sometimes|required|string|max:5000',
            'sort_order' => 'nullable|integer|min:0',
            'is_active'  => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $data = $request->only(['question', 'answer']);
        if ($request->has('sort_order')) {
            $data['sort_order'] = (int) $request->input('sort_order');
        }
        if ($request->has('is_active')) {
            $data['is_active'] = $request->boolean('is_active');
        }

        $faq->update($data);

        Cache::forget('public_faqs');
        return $this->success($faq->fresh(), 'FAQ updated successfully');
    }

    public function destroy(int $id): JsonResponse
    {
        $faq = Faq::find($id);
        if (!$faq) {
            return $this->error('FAQ not found', 404);
        }

        $faq->delete();

        Cache::forget('public_faqs');
        return $this->success(null, 'FAQ deleted successfully');
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactMessageController extends BaseController
{
    /**
     * List all contact messages.
     */
    public function index(Request $request): JsonResponse
    {
        $query = ContactMessage::query();

        // Filter by read status
        if ($request->has('is_read')) {
            $query->where('is_read', $request->is_read);
        }

        $messages = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('limit', 15));

        return $this->paginate($messages, 'Contact messages retrieved successfully');
    }

    /**
     * Show message details.
     */
    public function show(int $id): JsonResponse
    {
        $message = ContactMessage::find($id);

        if (!$message) {
            return $this->error('Message not found', 404);
        }

        return $this->success($message, 'Message details retrieved successfully');
    }

    /**
     * Mark message as read.
     */
    public function markAsRead(int $id): JsonResponse
    {
        $message = ContactMessage::findOrFail($id);
        $message->update(['is_read' => true]);

        return $this->success($message, 'Message marked as read');
    }
}

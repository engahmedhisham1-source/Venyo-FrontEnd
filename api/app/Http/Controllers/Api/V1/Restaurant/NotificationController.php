<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends BaseController
{
    /**
     * Get all notifications for the restaurant owner.
     */
    public function index(Request $request): JsonResponse
    {
        $owner = $request->user();
        $restaurant = $owner->restaurant;

        $notifications = $owner->notifications()
            ->orderBy('created_at', 'desc')
            ->take(50)
            ->get();

        // Live reservation status so Accept/Reject only show while still pending
        // (notification payloads are snapshotted at create time).
        $statusByHash = [];
        if ($restaurant) {
            $hashedIds = [];
            foreach ($notifications as $notification) {
                $data = $notification->data ?? [];
                if (($data['type'] ?? null) === 'reservation.created' && !empty($data['reservation_id'])) {
                    $hashedIds[] = $data['reservation_id'];
                }
            }
            $hashedIds = array_values(array_unique($hashedIds));

            $idByHash = [];
            foreach ($hashedIds as $hash) {
                try {
                    $decoded = Reservation::decodeId($hash);
                    if ($decoded) {
                        $idByHash[$hash] = (int) $decoded;
                    }
                } catch (\Throwable $e) {
                    // ignore invalid hashes
                }
            }

            if ($idByHash) {
                $statuses = $restaurant->reservations()
                    ->whereIn('id', array_values($idByHash))
                    ->pluck('status', 'id');

                foreach ($idByHash as $hash => $id) {
                    if (isset($statuses[$id])) {
                        $statusByHash[$hash] = $statuses[$id];
                    }
                }
            }
        }

        $payload = $notifications->map(function ($notification) use ($statusByHash) {
            $item = $notification->toArray();
            $data = $item['data'] ?? [];
            if (($data['type'] ?? null) === 'reservation.created' && !empty($data['reservation_id'])) {
                $hash = $data['reservation_id'];
                if (isset($statusByHash[$hash])) {
                    $item['data']['status'] = $statusByHash[$hash];
                }
            }
            return $item;
        });

        return $this->success($payload);
    }

    /**
     * Get unread notification count.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $owner = $request->user();
        $count = $owner->unreadNotifications()->count();

        return $this->success(['count' => $count]);
    }

    /**
     * Mark a single notification as read.
     */
    public function markAsRead(Request $request, string $id): JsonResponse
    {
        $owner = $request->user();
        $notification = $owner->notifications()->find($id);

        if (!$notification) {
            return $this->notFound('Notification not found');
        }

        $notification->markAsRead();

        return $this->success(null, 'Notification marked as read');
    }

    /**
     * Mark all notifications as read.
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        $owner = $request->user();
        $owner->unreadNotifications->markAsRead();

        return $this->success(null, 'All notifications marked as read');
    }
}

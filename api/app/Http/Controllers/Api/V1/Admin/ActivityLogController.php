<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

class ActivityLogController extends BaseController
{
    /**
     * List activity logs with filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Activity::with(['causer', 'subject']);

        // Filter by subject type
        if ($request->has('subject_type')) {
            $query->where('subject_type', 'like', '%' . $request->subject_type . '%');
        }

        // Filter by causer (admin/user who made the change)
        if ($request->has('causer_id')) {
            $query->where('causer_id', $request->causer_id);
        }

        // Filter by date range
        if ($request->has('start_date') && $request->has('end_date')) {
            $query->whereBetween('created_at', [$request->start_date, $request->end_date]);
        }

        // Filter by event type
        if ($request->has('event')) {
            $query->where('event', $request->event);
        }

        $logs = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('limit', 20));

        return $this->paginate($logs, 'Activity logs retrieved successfully');
    }
}

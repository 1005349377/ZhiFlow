<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeadAssignmentResource;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeadAssignmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $visibleLeadIds = Lead::query()
            ->visibleToWithCreator($request->user())
            ->pluck('id');

        $query = LeadAssignment::query()
            ->with(['fromUser:id,name', 'toUser:id,name', 'assignedByUser:id,name'])
            ->whereIn('lead_id', $visibleLeadIds);

        if ($request->filled('lead_id')) {
            $query->where('lead_id', (int) $request->query('lead_id'));
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->orderByDesc('id')->paginate($perPage);

        return ApiResponse::success(
            LeadAssignmentResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }
}

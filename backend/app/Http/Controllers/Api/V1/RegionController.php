<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RegionResource;
use App\Models\Region;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RegionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Region::query()->orderBy('code');

        if ($request->filled('parent_code')) {
            $query->where('parent_code', (string) $request->query('parent_code'));
        } elseif ($request->filled('level')) {
            $level = (string) $request->query('level');
            if (in_array($level, [
                Region::LEVEL_PROVINCE,
                Region::LEVEL_CITY,
                Region::LEVEL_DISTRICT,
            ], true)) {
                $query->where('level', $level);
            } else {
                $query->where('level', Region::LEVEL_PROVINCE);
            }
        } else {
            $query->where('level', Region::LEVEL_PROVINCE);
        }

        return ApiResponse::success(RegionResource::collection($query->get()));
    }
}

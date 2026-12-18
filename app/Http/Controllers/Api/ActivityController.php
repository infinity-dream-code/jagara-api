<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreActivityRequest;
use App\Http\Requests\Api\UpdateActivityShareRequest;
use App\Http\Resources\ActivityResource;
use App\Services\Activity\ActivityService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function __construct(
        private readonly ActivityService $activityService,
    ) {
    }

    public function store(StoreActivityRequest $request): JsonResponse
    {
        $activity = $this->activityService->store(
            $request->user(),
            $request->validated()
        );

        return ApiResponse::success(
            new ActivityResource($activity),
            'Aktivitas tersimpan.',
            201
        );
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 15);
        $page = $this->activityService->listForUser($request->user(), $perPage);

        return ApiResponse::success([
            'items' => ActivityResource::collection($page->getCollection())->resolve(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        return ApiResponse::success(
            $this->activityService->summaryForUser($request->user())
        );
    }

    public function updateShare(UpdateActivityShareRequest $request): JsonResponse
    {
        $user = $this->activityService->updateShareSetting(
            $request->user(),
            (bool) $request->validated('enabled')
        );

        return ApiResponse::success([
            'share_activity_with_community' => (bool) $user->share_activity_with_community,
        ], $user->share_activity_with_community
            ? 'Berbagi aktivitas ke komunitas family diaktifkan.'
            : 'Berbagi aktivitas ke komunitas family dimatikan.');
    }
}

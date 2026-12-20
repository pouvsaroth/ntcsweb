<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\ChangeStaffPositionRequest;
use App\Http\Resources\StaffPositionHistoryResource;
use App\Http\Responses\ApiResponse;
use App\Models\Staff;
use App\Models\StaffPositionHistory;
use App\Services\Staff\StaffPositionService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** HRM > Staff > Position history: the positions a staff member held, and giving them a new one. */
final class StaffPositionHistoryController extends Controller
{
    public function index(Staff $staff): JsonResponse
    {
        $this->authorize('view', $staff);

        return ApiResponse::success(StaffPositionHistoryResource::collection($this->history($staff)));
    }

    /** A new position from start_date; the current one ends the day before. */
    public function store(ChangeStaffPositionRequest $request, Staff $staff, StaffPositionService $positions): JsonResponse
    {
        $positions->change(
            $staff,
            (int) $request->validated('position_id'),
            $request->validated('start_date'),
            $request->validated('note'),
            $request->user()->getKey(),
        );

        return ApiResponse::success(StaffPositionHistoryResource::collection($this->history($staff)), status: Response::HTTP_CREATED);
    }

    /** Newest first. */
    private function history(Staff $staff)
    {
        return StaffPositionHistory::query()
            ->with(['position', 'changedBy'])
            ->where('staff_id', $staff->getKey())
            ->orderByDesc('start_date')->orderByDesc('id')
            ->get();
    }
}

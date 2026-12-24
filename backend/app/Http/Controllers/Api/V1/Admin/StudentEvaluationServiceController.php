<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\StudentEvaluationAnswer;
use App\Models\StudentEvaluationQuestion as Question;
use App\Models\StudentEvaluationService;
use App\Support\Authorization\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Student evaluation > Services: what students rate with the form's
 * "service" questions (Reception, Cashier, IT support ...). Students rate
 * every active one. A service students have rated can only be turned off.
 */
final class StudentEvaluationServiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::STUDENT_EVALUATIONS_VIEW), 403);

        return ApiResponse::success(StudentEvaluationService::query()->orderBy('sort_order')->orderBy('name')->get()->map(fn ($s) => $this->row($s))->values());
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::STUDENT_EVALUATIONS_MANAGE), 403);

        return ApiResponse::created($this->row(StudentEvaluationService::query()->create($this->validated($request))));
    }

    public function update(Request $request, StudentEvaluationService $studentEvaluationService): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::STUDENT_EVALUATIONS_MANAGE), 403);
        $studentEvaluationService->update($this->validated($request, $studentEvaluationService));

        return ApiResponse::success($this->row($studentEvaluationService));
    }

    public function destroy(Request $request, StudentEvaluationService $studentEvaluationService): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::STUDENT_EVALUATIONS_MANAGE), 403);

        if (StudentEvaluationAnswer::query()->where('target', Question::TARGET_SERVICE)->where('target_id', $studentEvaluationService->id)->exists()) {
            throw ValidationException::withMessages(['service' => __('Students have rated this service, so it cannot be deleted. Turn it off instead.')]);
        }
        $studentEvaluationService->delete();

        return ApiResponse::noContent();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?StudentEvaluationService $service = null): array
    {
        return $request->validate([
            'name' => [$service ? 'sometimes' : 'required', 'string', 'max:150', Rule::unique('tenant.student_evaluation_services', 'name')->ignore($service?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ]);
    }

    /** @return array<string, mixed> */
    private function row(StudentEvaluationService $service): array
    {
        return [
            'id' => $service->id,
            'name' => $service->name,
            'description' => $service->description,
            'is_active' => $service->is_active,
            'sort_order' => $service->sort_order,
        ];
    }
}

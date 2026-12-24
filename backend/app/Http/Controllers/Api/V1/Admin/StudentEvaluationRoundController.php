<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\SchoolClass;
use App\Models\StudentEvaluationForm;
use App\Models\StudentEvaluationRound;
use App\Services\StudentEvaluation\EvaluationResults;
use App\Services\StudentEvaluation\EvaluationSubmission;
use App\Services\StudentEvaluation\EvaluationTargets;
use App\Support\Authorization\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Student evaluation > Rounds: a form open to students between two dates,
 * for every studying student or chosen classes, and its results. Once
 * students have answered, the round keeps its form and can't be deleted.
 */
final class StudentEvaluationRoundController extends Controller
{
    public function __construct(
        private readonly EvaluationTargets $targets,
        private readonly EvaluationSubmission $submission,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->allow($request, Permissions::STUDENT_EVALUATIONS_VIEW);

        $rounds = StudentEvaluationRound::query()
            ->with(['form:id,name', 'classes:id,name'])
            ->withCount('responses')
            ->orderByDesc('opens_on')->orderByDesc('id')
            ->get();

        return ApiResponse::success($rounds->map(fn (StudentEvaluationRound $round) => $this->row($round, true))->values());
    }

    public function store(Request $request): JsonResponse
    {
        $this->allow($request, Permissions::STUDENT_EVALUATIONS_MANAGE);
        $data = $this->validated($request, null);

        $round = DB::connection('tenant')->transaction(function () use ($data, $request) {
            $round = StudentEvaluationRound::query()->create([...collect($data)->except('class_ids')->all(), 'created_by' => $request->user()->id]);
            $round->classes()->sync($data['all_classes'] ? [] : $data['class_ids']);

            return $round;
        });

        return ApiResponse::created($this->row($round->load(['form:id,name', 'classes:id,name'])->loadCount('responses'), true));
    }

    public function update(Request $request, StudentEvaluationRound $studentEvaluationRound): JsonResponse
    {
        $this->allow($request, Permissions::STUDENT_EVALUATIONS_MANAGE);
        $data = $this->validated($request, $studentEvaluationRound);

        if ((int) $data['student_evaluation_form_id'] !== $studentEvaluationRound->student_evaluation_form_id && $studentEvaluationRound->responses()->exists()) {
            throw ValidationException::withMessages(['student_evaluation_form_id' => __('Students have already answered this round, so its form can no longer change.')]);
        }

        DB::connection('tenant')->transaction(function () use ($studentEvaluationRound, $data) {
            $studentEvaluationRound->update(collect($data)->except('class_ids')->all());
            $studentEvaluationRound->classes()->sync($data['all_classes'] ? [] : $data['class_ids']);
        });

        return ApiResponse::success($this->row($studentEvaluationRound->load(['form:id,name', 'classes:id,name'])->loadCount('responses'), true));
    }

    public function destroy(Request $request, StudentEvaluationRound $studentEvaluationRound): JsonResponse
    {
        $this->allow($request, Permissions::STUDENT_EVALUATIONS_MANAGE);

        if ($studentEvaluationRound->responses()->exists()) {
            throw ValidationException::withMessages(['round' => __('Students have already answered this round, so it cannot be deleted. Close it instead.')]);
        }
        $studentEvaluationRound->delete();

        return ApiResponse::noContent();
    }

    /** Averages, choices and comments per target; names only with student-evaluations.view-names. */
    public function results(Request $request, StudentEvaluationRound $studentEvaluationRound, EvaluationResults $results): JsonResponse
    {
        $this->allow($request, Permissions::STUDENT_EVALUATIONS_VIEW);
        $withNames = $request->user()->hasPermission(Permissions::STUDENT_EVALUATIONS_VIEW_NAMES);

        return ApiResponse::success([
            ...$results->build($studentEvaluationRound, $withNames),
            'status' => $studentEvaluationRound->statusOn($this->submission->today()),
            'with_names' => $withNames,
        ]);
    }

    /** The classes a round can be for: upcoming, running, and finished within the last 3 months. */
    public function classOptions(Request $request): JsonResponse
    {
        $this->allow($request, Permissions::STUDENT_EVALUATIONS_VIEW);

        $classes = SchoolClass::query()
            ->whereIn('status', [SchoolClass::STATUS_UPCOMING, SchoolClass::STATUS_ACTIVE, SchoolClass::STATUS_COMPLETED])
            ->where(fn ($q) => $q->where('status', '!=', SchoolClass::STATUS_COMPLETED)->orWhereDate('end_date', '>=', now()->subMonths(3)->toDateString()))
            ->orderBy('name')
            ->get(['id', 'name', 'status'])
            ->map(fn (SchoolClass $c) => ['id' => $c->id, 'name' => $c->name, 'status' => $c->status]);

        return ApiResponse::success($classes);
    }

    private function allow(Request $request, string $permission): void
    {
        abort_unless($request->user()->hasPermission($permission), 403);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?StudentEvaluationRound $round): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'student_evaluation_form_id' => ['required', 'integer', Rule::exists('tenant.student_evaluation_forms', 'id')],
            'opens_on' => ['required', 'date_format:Y-m-d'],
            'closes_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:opens_on'],
            'all_classes' => ['required', 'boolean'],
            'class_ids' => ['nullable', 'array', 'max:500'],
            'class_ids.*' => ['integer', 'distinct', Rule::exists('tenant.classes', 'id')],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $form = StudentEvaluationForm::query()->with('questions')->find($data['student_evaluation_form_id']);
        $keepsForm = $round !== null && $round->student_evaluation_form_id === $form->id;
        if (! $keepsForm && ! $form->is_active) {
            throw ValidationException::withMessages(['student_evaluation_form_id' => __('This form is turned off.')]);
        }
        if ($form->questions->isEmpty()) {
            throw ValidationException::withMessages(['student_evaluation_form_id' => __('This form has no questions yet.')]);
        }
        $data['class_ids'] ??= [];
        if (! $data['all_classes'] && $data['class_ids'] === []) {
            throw ValidationException::withMessages(['class_ids' => __('Pick at least one class, or choose every class.')]);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function row(StudentEvaluationRound $round, bool $withCounts): array
    {
        return [
            'id' => $round->id,
            'name' => $round->name,
            'student_evaluation_form_id' => $round->student_evaluation_form_id,
            'form_name' => $round->form?->name,
            'opens_on' => $round->opens_on->toDateString(),
            'closes_on' => $round->closes_on->toDateString(),
            'all_classes' => $round->all_classes,
            'classes' => $round->classes->map(fn (SchoolClass $c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'note' => $round->note,
            'status' => $round->statusOn($this->submission->today()),
            'submitted' => $round->responses_count ?? 0,
            'eligible' => $withCounts ? count(array_unique([...$this->targets->studentIds($round), ...$round->responses()->pluck('student_id')->map(fn ($id) => (int) $id)->all()])) : null,
        ];
    }
}

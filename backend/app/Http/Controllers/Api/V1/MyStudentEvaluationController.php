<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Student;
use App\Models\StudentEvaluationQuestion as Question;
use App\Models\StudentEvaluationResponse;
use App\Models\StudentEvaluationRound;
use App\Services\StudentEvaluation\EvaluationSubmission;
use App\Services\StudentEvaluation\EvaluationTargets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Student self-service: "my evaluations." The open rounds meant for this
 * student (EvaluationTargets) and the ones they already sent; the form of
 * one round with what they rate in it (the school, their teachers, courses
 * and the services); and sending it, once (EvaluationSubmission).
 * Identity-gated through `$user->student`, like MyStudentFeedbackController
 * — no permission is required or checked here.
 */
final class MyStudentEvaluationController extends Controller
{
    public function __construct(
        private readonly EvaluationTargets $targets,
        private readonly EvaluationSubmission $submission,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $student = $this->studentOrFail($request);
        $today = $this->submission->today();
        $sent = StudentEvaluationResponse::query()->where('student_id', $student->id)->pluck('submitted_at', 'student_evaluation_round_id');

        $rounds = StudentEvaluationRound::query()
            ->where(fn ($q) => $q
                ->where(fn ($open) => $open->whereDate('opens_on', '<=', $today)->whereDate('closes_on', '>=', $today))
                ->orWhereIn('id', $sent->keys()))
            ->orderByDesc('opens_on')->orderByDesc('id')
            ->limit(50)
            ->get()
            ->filter(fn (StudentEvaluationRound $round) => $sent->has($round->id) || $this->targets->covers($round, $student->id))
            ->map(fn (StudentEvaluationRound $round) => [
                'id' => $round->id,
                'name' => $round->name,
                'opens_on' => $round->opens_on->toDateString(),
                'closes_on' => $round->closes_on->toDateString(),
                'status' => $round->statusOn($today),
                'submitted_at' => $sent->get($round->id)?->toIso8601String(),
            ])
            ->values();

        return ApiResponse::success($rounds);
    }

    public function show(Request $request, StudentEvaluationRound $studentEvaluationRound): JsonResponse
    {
        $student = $this->studentOrFail($request);
        $round = $studentEvaluationRound->load('form.questions');
        $submitted = $round->responses()->where('student_id', $student->id)->first();
        abort_unless($submitted !== null || $this->targets->covers($round, $student->id), 404);

        $targets = $submitted === null ? $this->targets->forStudent($round, $student->id) : [];
        $sections = [];
        foreach (Question::TARGETS as $type) {
            $questions = $round->form->questions->where('target', $type)->values();
            if ($questions->isEmpty() || ($submitted === null && ($targets[$type] ?? []) === [])) {
                continue;
            }
            $sections[] = [
                'target' => $type,
                'targets' => $targets[$type] ?? [],
                'questions' => $questions->map(fn (Question $q) => [
                    'id' => $q->id, 'section' => $q->section, 'question' => $q->question, 'type' => $q->type,
                    'options' => $q->options ?? [], 'is_required' => $q->is_required,
                ])->values(),
            ];
        }

        return ApiResponse::success([
            'id' => $round->id,
            'name' => $round->name,
            'description' => $round->form->description,
            'note' => $round->note,
            'opens_on' => $round->opens_on->toDateString(),
            'closes_on' => $round->closes_on->toDateString(),
            'status' => $round->statusOn($this->submission->today()),
            'submitted_at' => $submitted?->submitted_at?->toIso8601String(),
            'sections' => $submitted === null ? $sections : [],
        ]);
    }

    public function store(Request $request, StudentEvaluationRound $studentEvaluationRound): JsonResponse
    {
        $student = $this->studentOrFail($request);
        $data = $request->validate([
            'answers' => ['present', 'array', 'max:2000'],
            'answers.*.question_id' => ['required', 'integer'],
            'answers.*.target_id' => ['nullable', 'integer'],
            'answers.*.rating' => ['nullable', 'integer', 'between:1,5'],
            'answers.*.choice' => ['nullable', 'string', 'max:255'],
            'answers.*.text' => ['nullable', 'string', 'max:2000'],
        ]);

        $response = $this->submission->submit($studentEvaluationRound->load('form.questions'), $student, $data['answers']);

        return ApiResponse::created(['id' => $studentEvaluationRound->id, 'submitted_at' => $response->submitted_at->toIso8601String()]);
    }

    private function studentOrFail(Request $request): Student
    {
        $student = $request->user()?->student;
        if ($student === null) {
            throw ValidationException::withMessages(['student' => 'This account is not linked to a student record.']);
        }

        return $student;
    }
}

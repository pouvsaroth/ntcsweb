<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\StudentEvaluationForm;
use App\Models\StudentEvaluationQuestion as Question;
use App\Models\StudentEvaluationService;
use App\Services\StudentEvaluation\DefaultEvaluationForm;
use App\Support\Authorization\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Student evaluation > Forms: forms and their questions. `questions`
 * replaces the whole list when sent (a question sent back with its id keeps
 * it). Once students have answered a round that uses the form, only its
 * name, description and active switch can change.
 */
final class StudentEvaluationFormController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->allow($request, Permissions::STUDENT_EVALUATIONS_VIEW);

        $forms = StudentEvaluationForm::query()->with('questions')->withCount('rounds')->orderByDesc('is_active')->orderBy('name')->get();

        return ApiResponse::success($forms->map(fn (StudentEvaluationForm $form) => $this->row($form))->values());
    }

    public function store(Request $request): JsonResponse
    {
        $this->allow($request, Permissions::STUDENT_EVALUATIONS_MANAGE);
        $data = $this->validated($request, true);

        $form = DB::connection('tenant')->transaction(function () use ($data, $request) {
            $form = StudentEvaluationForm::query()->create([...collect($data)->except('questions')->all(), 'created_by' => $request->user()->id]);
            $this->syncQuestions($form, $data['questions'] ?? []);

            return $form;
        });

        return ApiResponse::created($this->row($form->load('questions')->loadCount('rounds')));
    }

    /** The ready-made form for a computer school, in English or Khmer; adds Reception, Cashier and IT support when there are no services yet. */
    public function storeDefault(Request $request): JsonResponse
    {
        $this->allow($request, Permissions::STUDENT_EVALUATIONS_MANAGE);
        $locale = $request->validate(['locale' => ['nullable', 'string', 'max:10']])['locale'] ?? app()->getLocale();
        $default = DefaultEvaluationForm::for($locale);

        $form = DB::connection('tenant')->transaction(function () use ($default, $request) {
            $form = StudentEvaluationForm::query()->create([
                'name' => $default['name'], 'description' => $default['description'], 'created_by' => $request->user()->id,
            ]);
            $this->syncQuestions($form, $default['questions']);
            if (! StudentEvaluationService::query()->exists()) {
                foreach ($default['services'] as $order => $name) {
                    StudentEvaluationService::query()->create(['name' => $name, 'sort_order' => $order]);
                }
            }

            return $form;
        });

        return ApiResponse::created($this->row($form->load('questions')->loadCount('rounds')));
    }

    public function update(Request $request, StudentEvaluationForm $studentEvaluationForm): JsonResponse
    {
        $this->allow($request, Permissions::STUDENT_EVALUATIONS_MANAGE);
        $data = $this->validated($request, false);

        DB::connection('tenant')->transaction(function () use ($studentEvaluationForm, $data) {
            $studentEvaluationForm->update(collect($data)->except('questions')->all());
            if (array_key_exists('questions', $data)) {
                if ($studentEvaluationForm->hasAnswers() && $this->questionsChanged($studentEvaluationForm, $data['questions'])) {
                    throw ValidationException::withMessages(['questions' => __('Students have already answered this form, so its questions can no longer change. Copy it into a new form instead.')]);
                }
                $this->syncQuestions($studentEvaluationForm, $data['questions']);
            }
        });

        return ApiResponse::success($this->row($studentEvaluationForm->load('questions')->loadCount('rounds')));
    }

    public function destroy(Request $request, StudentEvaluationForm $studentEvaluationForm): JsonResponse
    {
        $this->allow($request, Permissions::STUDENT_EVALUATIONS_MANAGE);

        if ($studentEvaluationForm->rounds()->exists()) {
            throw ValidationException::withMessages(['form' => __('A round uses this form, so it cannot be deleted. Turn it off instead.')]);
        }
        $studentEvaluationForm->delete();

        return ApiResponse::noContent();
    }

    private function allow(Request $request, string $permission): void
    {
        abort_unless($request->user()->hasPermission($permission), 403);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'questions' => ['sometimes', 'array', 'max:100'],
            'questions.*.id' => ['nullable', 'integer'],
            'questions.*.target' => ['required', Rule::in(Question::TARGETS)],
            'questions.*.section' => ['nullable', 'string', 'max:255'],
            'questions.*.question' => ['required', 'string', 'max:2000'],
            'questions.*.type' => ['required', Rule::in(Question::TYPES)],
            'questions.*.options' => ['nullable', 'array', 'max:10'],
            'questions.*.options.*' => ['string', 'max:255', 'distinct'],
            'questions.*.is_required' => ['sometimes', 'boolean'],
        ]);
        foreach ($data['questions'] ?? [] as $i => $question) {
            $options = array_values(array_filter(array_map('trim', $question['options'] ?? []), fn ($o) => $o !== ''));
            if ($question['type'] === Question::TYPE_CHOICE && count($options) < 2) {
                throw ValidationException::withMessages(["questions.{$i}.options" => __('Give at least two choices.')]);
            }
            $data['questions'][$i]['options'] = $question['type'] === Question::TYPE_CHOICE ? $options : null;
        }

        return $data;
    }

    /** @param  list<array<string, mixed>>  $questions */
    private function questionsChanged(StudentEvaluationForm $form, array $questions): bool
    {
        $now = $form->questions->map(fn (Question $q) => $this->shape($q->toArray()))->values()->all();
        ksort($questions);

        return $now !== array_map(fn ($q) => $this->shape($q), array_values($questions));
    }

    /** @param  array<string, mixed>  $q */
    private function shape(array $q): array
    {
        return [
            'target' => $q['target'], 'section' => ($q['section'] ?? null) ?: null, 'question' => $q['question'], 'type' => $q['type'],
            'options' => $q['type'] === Question::TYPE_CHOICE ? array_values($q['options'] ?? []) : null, 'is_required' => (bool) ($q['is_required'] ?? true),
        ];
    }

    /** @param  list<array<string, mixed>>  $questions */
    private function syncQuestions(StudentEvaluationForm $form, array $questions): void
    {
        ksort($questions); // validate() can put questions with an id first
        $keep = collect($questions)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();
        $form->questions()->getQuery()->whereNotIn('id', $keep)->delete();

        foreach (array_values($questions) as $order => $question) {
            $attributes = [
                'target' => $question['target'],
                'section' => ($question['section'] ?? null) ?: null,
                'question' => $question['question'],
                'type' => $question['type'],
                'options' => $question['options'] ?? null,
                'is_required' => $question['is_required'] ?? true,
                'sort_order' => $order,
            ];
            $existing = isset($question['id']) ? Question::query()->where('student_evaluation_form_id', $form->id)->find($question['id']) : null;
            $existing !== null ? $existing->update($attributes) : $form->questions()->create($attributes);
        }
    }

    /** @return array<string, mixed> */
    private function row(StudentEvaluationForm $form): array
    {
        return [
            'id' => $form->id,
            'name' => $form->name,
            'description' => $form->description,
            'is_active' => $form->is_active,
            'rounds_count' => $form->rounds_count ?? 0,
            'locked' => $form->hasAnswers(),
            'questions' => $form->questions->map(fn (Question $q) => [
                'id' => $q->id,
                'target' => $q->target,
                'section' => $q->section,
                'question' => $q->question,
                'type' => $q->type,
                'options' => $q->options ?? [],
                'is_required' => $q->is_required,
            ])->values(),
        ];
    }
}

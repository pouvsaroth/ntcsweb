<?php

declare(strict_types=1);

namespace App\Services\StudentEvaluation;

use App\Models\Student;
use App\Models\StudentEvaluationQuestion as Question;
use App\Models\StudentEvaluationResponse;
use App\Models\StudentEvaluationRound;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A student sends their answers to an open round, once. Every question is
 * asked about each of its targets (EvaluationTargets); a required question
 * needs an answer for every target. Error keys: answers.<question id>.<target
 * id, or "school">.
 */
final class EvaluationSubmission
{
    public function __construct(
        private readonly EvaluationTargets $targets,
        private readonly TenantContext $context,
    ) {}

    public function today(): string
    {
        return Carbon::now($this->context->get()?->timezone ?: 'Asia/Phnom_Penh')->toDateString();
    }

    /**
     * @param  list<array{question_id: int|string, target_id?: int|string|null, rating?: int|string|null, choice?: string|null, text?: string|null}>  $answers
     */
    public function submit(StudentEvaluationRound $round, Student $student, array $answers): StudentEvaluationResponse
    {
        if ($round->statusOn($this->today()) !== StudentEvaluationRound::STATUS_OPEN) {
            throw ValidationException::withMessages(['round' => __('This evaluation is not open.')]);
        }
        if (! $this->targets->covers($round, $student->id)) {
            throw ValidationException::withMessages(['round' => __('This evaluation is not for you.')]);
        }

        $targets = $this->targets->forStudent($round, $student->id);
        $given = [];
        foreach ($answers as $answer) {
            $given[(int) $answer['question_id'].'|'.($answer['target_id'] ?? '')] = $answer;
        }

        $rows = [];
        $errors = [];
        foreach ($round->form->questions as $question) {
            foreach ($targets[$question->target] ?? [] as $target) {
                $key = $question->id.'|'.($target['id'] ?? '');
                $errorKey = 'answers.'.$question->id.'.'.($target['id'] ?? 'school');
                $answer = $given[$key] ?? [];
                $row = $this->value($question, $answer);
                if ($row === false) {
                    $errors[$errorKey] = __('Pick one of the choices.');

                    continue;
                }
                if ($row === null) {
                    if ($question->is_required) {
                        $errors[$errorKey] = __('Please answer this question.');
                    }

                    continue;
                }
                $rows[] = [
                    'student_evaluation_question_id' => $question->id,
                    'target' => $question->target,
                    'target_id' => $target['id'],
                    'class_id' => $target['class_id'],
                    ...$row,
                ];
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::connection('tenant')->transaction(function () use ($round, $student, $rows) {
            // Locks the round so one student can't send twice at once.
            StudentEvaluationRound::query()->whereKey($round->id)->lockForUpdate()->first();
            if ($round->responses()->where('student_id', $student->id)->exists()) {
                throw ValidationException::withMessages(['round' => __('You have already sent this evaluation.')]);
            }
            $response = $round->responses()->create(['student_id' => $student->id, 'submitted_at' => now()]);
            foreach ($rows as $row) {
                $response->answers()->create($row);
            }

            return $response;
        });
    }

    /**
     * The answer's stored values; null when not answered; false when the
     * choice isn't one of the question's options.
     *
     * @param  array<string, mixed>  $answer
     * @return array{rating: int|null, choice: string|null, text: string|null}|null|false
     */
    private function value(Question $question, array $answer): array|null|false
    {
        return match ($question->type) {
            Question::TYPE_RATING => is_numeric($answer['rating'] ?? null) && (int) $answer['rating'] >= 1 && (int) $answer['rating'] <= 5
                ? ['rating' => (int) $answer['rating'], 'choice' => null, 'text' => null]
                : null,
            Question::TYPE_CHOICE => blank($answer['choice'] ?? null)
                ? null
                : (in_array($answer['choice'], $question->options ?? [], true) ? ['rating' => null, 'choice' => (string) $answer['choice'], 'text' => null] : false),
            default => blank(trim((string) ($answer['text'] ?? '')))
                ? null
                : ['rating' => null, 'choice' => null, 'text' => mb_substr(trim((string) $answer['text']), 0, 2000)],
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Services\StudentEvaluation;

use App\Models\CoursePackage;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentEvaluationAnswer;
use App\Models\StudentEvaluationQuestion as Question;
use App\Models\StudentEvaluationRound;
use App\Models\StudentEvaluationService;
use Illuminate\Support\Collection;

/**
 * The results of a student evaluation round, per target (the school, each
 * teacher, course and service): per question the average rating and how
 * many gave each star, how many picked each choice, and the comments.
 * Names of who answered are only included when asked for ($withNames:
 * student-evaluations.view-names); teachers never get them.
 */
final class EvaluationResults
{
    public function __construct(private readonly EvaluationTargets $targets) {}

    /** @return array<string, mixed> */
    public function build(StudentEvaluationRound $round, bool $withNames, ?int $teacherId = null): array
    {
        $round->loadMissing('form.questions');
        $answers = StudentEvaluationAnswer::query()
            ->join('student_evaluation_responses as r', 'r.id', '=', 'student_evaluation_answers.student_evaluation_response_id')
            ->where('r.student_evaluation_round_id', $round->id)
            ->when($teacherId !== null, fn ($q) => $q->where('student_evaluation_answers.target', Question::TARGET_TEACHER)->where('student_evaluation_answers.target_id', $teacherId))
            ->get(['student_evaluation_answers.*', 'r.student_id']);

        $students = $withNames
            ? Student::query()->withTrashed()->whereIn('id', $answers->pluck('student_id')->unique())->get(['id', 'first_name', 'last_name', 'student_code'])->keyBy('id')
            : collect();
        // A teacher doesn't get the class of a comment either: in a small class it names the student.
        $classNames = $teacherId === null
            ? SchoolClass::query()->whereIn('id', $answers->pluck('class_id')->filter()->unique())->pluck('name', 'id')
            : collect();
        $names = $this->targetNames($answers);

        $targets = [];
        foreach (Question::TARGETS as $type) {
            if ($teacherId !== null && $type !== Question::TARGET_TEACHER) {
                continue;
            }
            $questions = $round->form->questions->where('target', $type)->values();
            if ($questions->isEmpty()) {
                continue;
            }
            $ofType = $answers->where('target', $type);
            $targets[$type] = $ofType->groupBy(fn ($a) => (string) ($a->target_id ?? ''))
                ->map(function (Collection $forTarget, string $id) use ($type, $questions, $names, $students, $classNames, $withNames) {
                    return [
                        'id' => $id === '' ? null : (int) $id,
                        'name' => $id === '' ? null : ($names[$type][(int) $id] ?? null),
                        'responses' => $forTarget->pluck('student_evaluation_response_id')->unique()->count(),
                        'average' => $this->average($forTarget->whereNotNull('rating')),
                        'questions' => $questions->map(fn (Question $q) => $this->question($q, $forTarget->where('student_evaluation_question_id', $q->id), $students, $classNames, $withNames))->values()->all(),
                    ];
                })
                ->sortBy(fn ($t) => [$t['name'] === null ? 0 : 1, (string) $t['name']])
                ->values()
                ->all();
        }

        $result = [
            'round' => [
                'id' => $round->id,
                'name' => $round->name,
                'form_name' => $round->form->name,
                'opens_on' => $round->opens_on->toDateString(),
                'closes_on' => $round->closes_on->toDateString(),
            ],
            'responses' => $answers->pluck('student_evaluation_response_id')->unique()->count(),
            'targets' => (object) $targets,
        ];

        if ($teacherId === null) {
            $eligible = $this->targets->studentIds($round);
            $answered = $round->responses()->pluck('student_id')->map(fn ($id) => (int) $id)->all();
            $result['eligible'] = count(array_unique([...$eligible, ...$answered]));
            $result['submitted'] = count($answered);
            if ($withNames) {
                $result['pending'] = $this->pending($round, array_values(array_diff($eligible, $answered)));
            }
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function question(Question $question, Collection $answers, Collection $students, Collection $classNames, bool $withNames): array
    {
        $row = [
            'id' => $question->id,
            'section' => $question->section,
            'question' => $question->question,
            'type' => $question->type,
            'count' => $answers->count(),
        ];
        if ($question->type === Question::TYPE_RATING) {
            $row['average'] = $this->average($answers);
            $row['stars'] = collect(range(1, 5))->mapWithKeys(fn ($star) => [$star => $answers->where('rating', $star)->count()])->all();
        } elseif ($question->type === Question::TYPE_CHOICE) {
            $row['choices'] = collect($question->options ?? [])
                ->mapWithKeys(fn ($option) => [$option => $answers->where('choice', $option)->count()])
                ->all();
        } else {
            $row['comments'] = $answers->sortByDesc('id')->map(function ($a) use ($students, $classNames, $withNames) {
                $comment = ['text' => $a->text, 'class_name' => $classNames[$a->class_id] ?? null];
                if ($withNames) {
                    $student = $students->get($a->student_id);
                    $comment['student'] = $student ? ['id' => $student->id, 'name' => $student->fullName(), 'code' => $student->student_code] : null;
                }

                return $comment;
            })->values()->all();
        }

        return $row;
    }

    private function average(Collection $answers): ?float
    {
        return $answers->isEmpty() ? null : round((float) $answers->avg('rating'), 2);
    }

    /** @return array<string, array<int, string>> */
    private function targetNames(Collection $answers): array
    {
        $ids = fn (string $type) => $answers->where('target', $type)->pluck('target_id')->filter()->unique()->all();

        return [
            Question::TARGET_TEACHER => Staff::query()->withTrashed()->whereIn('id', $ids(Question::TARGET_TEACHER))->get(['id', 'first_name', 'last_name'])
                ->mapWithKeys(fn (Staff $s) => [$s->id => $s->fullName()])->all(),
            Question::TARGET_COURSE => CoursePackage::query()->withTrashed()->whereIn('id', $ids(Question::TARGET_COURSE))->pluck('name', 'id')->all(),
            Question::TARGET_SERVICE => StudentEvaluationService::query()->whereIn('id', $ids(Question::TARGET_SERVICE))->pluck('name', 'id')->all(),
        ];
    }

    /**
     * Students the round is for who haven't answered yet, with their classes.
     *
     * @param  list<int>  $studentIds
     * @return list<array<string, mixed>>
     */
    private function pending(StudentEvaluationRound $round, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }
        $classes = $this->targets->enrollments($round)
            ->whereIn('student_id', $studentIds)
            ->with('schoolClass:id,name')
            ->get(['student_id', 'class_id'])
            ->groupBy('student_id')
            ->map(fn (Collection $rows) => $rows->pluck('schoolClass.name')->filter()->unique()->values()->all());

        return Student::query()->whereIn('id', $studentIds)->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'student_code', 'phone'])
            ->map(fn (Student $s) => [
                'id' => $s->id,
                'name' => $s->fullName(),
                'code' => $s->student_code,
                'phone' => $s->phone,
                'classes' => $classes->get($s->id, []),
            ])->all();
    }
}

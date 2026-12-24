<?php

declare(strict_types=1);

namespace App\Services\StudentEvaluation;

use App\Models\Enrollment;
use App\Models\Staff;
use App\Models\StudentEvaluationQuestion as Question;
use App\Models\StudentEvaluationRound;
use App\Models\StudentEvaluationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who answers a student evaluation round, and what each student rates:
 * - every round: the school, once, and every active service;
 * - their teachers and assistants (class_teachers) and their courses
 *   (the enrollment's course package, and the courses a monthly student
 *   studied around the round) of the classes the round covers.
 *
 * A round for all classes covers every studying enrollment (active or
 * ready for the exam); a round for chosen classes also covers students who
 * just completed them.
 */
final class EvaluationTargets
{
    /** @return Builder<Enrollment> */
    public function enrollments(StudentEvaluationRound $round): Builder
    {
        $statuses = [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_EXAM_READY];
        if (! $round->all_classes) {
            $statuses[] = Enrollment::STATUS_COMPLETED;
        }

        return Enrollment::query()
            ->whereIn('status', $statuses)
            ->whereNotNull('class_id')
            ->when(! $round->all_classes, fn ($q) => $q->whereIn('class_id', DB::connection('tenant')
                ->table('student_evaluation_round_classes')
                ->where('student_evaluation_round_id', $round->id)
                ->select('class_id')));
    }

    /** @return list<int> */
    public function studentIds(StudentEvaluationRound $round): array
    {
        return $this->enrollments($round)->distinct()->pluck('student_id')->map(fn ($id) => (int) $id)->all();
    }

    public function covers(StudentEvaluationRound $round, int $studentId): bool
    {
        return $this->enrollments($round)->where('student_id', $studentId)->exists();
    }

    /**
     * What this student rates, by target. School: one target with no id.
     *
     * @return array<string, list<array{id: int|null, name: string|null, class_id: int|null, class_name: string|null, role?: string}>>
     */
    public function forStudent(StudentEvaluationRound $round, int $studentId): array
    {
        $enrollments = $this->enrollments($round)
            ->where('student_id', $studentId)
            ->with(['schoolClass:id,name', 'coursePackage:id,name', 'courseAssignments.coursePackage:id,name'])
            ->get();

        return [
            Question::TARGET_SCHOOL => [['id' => null, 'name' => null, 'class_id' => null, 'class_name' => null]],
            Question::TARGET_TEACHER => $this->teachers($enrollments),
            Question::TARGET_COURSE => $this->courses($round, $enrollments),
            Question::TARGET_SERVICE => StudentEvaluationService::query()
                ->where('is_active', true)
                ->orderBy('sort_order')->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (StudentEvaluationService $s) => ['id' => $s->id, 'name' => $s->name, 'class_id' => null, 'class_name' => null])
                ->all(),
        ];
    }

    /**
     * Each teacher once, with the first class they teach this student.
     *
     * @param  Collection<int, Enrollment>  $enrollments
     * @return list<array<string, mixed>>
     */
    private function teachers(Collection $enrollments): array
    {
        $classes = $enrollments->pluck('schoolClass', 'class_id')->filter();
        if ($classes->isEmpty()) {
            return [];
        }
        $links = DB::connection('tenant')->table('class_teachers')
            ->whereIn('class_id', $classes->keys())
            ->orderByRaw("CASE WHEN role = 'teacher' THEN 0 ELSE 1 END")
            ->orderBy('class_id')
            ->get(['class_id', 'staff_id', 'role']);
        $staff = Staff::query()->whereIn('id', $links->pluck('staff_id')->unique())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        $teachers = [];
        foreach ($links as $link) {
            $person = $staff->get($link->staff_id);
            if ($person === null || isset($teachers[$link->staff_id])) {
                continue;
            }
            $teachers[$link->staff_id] = [
                'id' => (int) $link->staff_id,
                'name' => $person->fullName(),
                'class_id' => (int) $link->class_id,
                'class_name' => $classes->get($link->class_id)?->name,
                'role' => (string) $link->role,
            ];
        }

        return array_values($teachers);
    }

    /**
     * Each course once: the enrollment's package, and a monthly student's
     * courses that ran within a month before the round or during it.
     *
     * @param  Collection<int, Enrollment>  $enrollments
     * @return list<array<string, mixed>>
     */
    private function courses(StudentEvaluationRound $round, Collection $enrollments): array
    {
        $from = $round->opens_on->copy()->subMonth()->toDateString();
        $to = $round->closes_on->toDateString();
        $courses = [];
        $add = function ($package, Enrollment $enrollment) use (&$courses) {
            if ($package === null || isset($courses[$package->id])) {
                return;
            }
            $courses[$package->id] = [
                'id' => (int) $package->id,
                'name' => $package->name,
                'class_id' => $enrollment->class_id !== null ? (int) $enrollment->class_id : null,
                'class_name' => $enrollment->schoolClass?->name,
            ];
        };

        foreach ($enrollments as $enrollment) {
            $add($enrollment->coursePackage, $enrollment);
            foreach ($enrollment->courseAssignments as $assignment) {
                $starts = $assignment->start_date?->toDateString();
                $ends = $assignment->end_date?->toDateString();
                if (($starts === null || $starts <= $to) && ($ends === null || $ends >= $from)) {
                    $add($assignment->coursePackage, $enrollment);
                }
            }
        }

        return array_values($courses);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Academic;

use App\Models\CoursePackage;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentEvaluationRound;
use App\Models\User;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;

/**
 * Student evaluation: the admin sets up a form and a round, students rate
 * the school, their teachers, course and the services once, and the results
 * show averages and comments — names only to roles allowed to see them,
 * never to teachers.
 */
class StudentEvaluationTest extends TestCase
{
    use HasAcademicAdmin, RefreshDatabase;

    private const ALL = [Permissions::STUDENT_EVALUATIONS_VIEW, Permissions::STUDENT_EVALUATIONS_MANAGE, Permissions::STUDENT_EVALUATIONS_VIEW_NAMES];

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = $this->actingAsAdminWithPermissions(self::ALL);
        $this->inSchool();
    }

    /** @return array{0: Student, 1: User} */
    private function studentIn(SchoolClass $class, ?CoursePackage $package = null, string $status = Enrollment::STATUS_ACTIVE): array
    {
        $user = User::factory()->forTenant($this->tenant)->create();
        $student = Student::factory()->create(['user_id' => $user->id, 'first_name' => 'Sok', 'last_name' => 'Dara']);
        Enrollment::factory()->forClass($class)->forStudent($student)->create(['course_package_id' => $package?->id, 'status' => $status]);

        return [$student, $user];
    }

    private function defaultForm(): array
    {
        return $this->postJson('/api/v1/student-evaluation-forms/default', ['locale' => 'en'])->assertCreated()->json('data');
    }

    private function round(array $form, array $overrides = []): array
    {
        return $this->postJson('/api/v1/student-evaluation-rounds', [
            'name' => 'December 2026', 'student_evaluation_form_id' => $form['id'],
            'opens_on' => now()->subDay()->toDateString(), 'closes_on' => now()->addWeek()->toDateString(),
            'all_classes' => true, ...$overrides,
        ])->assertCreated()->json('data');
    }

    /** An answer to every question of every section: 4 stars, the first choice, and a comment. */
    private function answers(array $evaluation, int $rating = 4): array
    {
        $answers = [];
        foreach ($evaluation['sections'] as $section) {
            foreach ($section['targets'] as $target) {
                foreach ($section['questions'] as $q) {
                    $answers[] = ['question_id' => $q['id'], 'target_id' => $target['id']]
                        + match ($q['type']) {
                            'rating' => ['rating' => $rating],
                            'choice' => ['choice' => $q['options'][0]],
                            default => ['text' => 'Good '.$section['target']],
                        };
                }
            }
        }

        return $answers;
    }

    public function test_a_student_rates_the_school_teachers_course_and_services_once(): void
    {
        $teacher = Staff::factory()->withUser(User::factory()->forTenant($this->tenant)->create())->create(['first_name' => 'Chan', 'last_name' => 'Rith']);
        $assistant = Staff::factory()->create(['first_name' => 'Mey', 'last_name' => 'Lin']);
        $class = SchoolClass::factory()->withTeacher($teacher)->withAssistantTeacher($assistant)->create(['name' => 'Word A']);
        $word = CoursePackage::factory()->create(['name' => 'MS Word']);
        [$student, $user] = $this->studentIn($class, $word);
        [, $otherUser] = $this->studentIn(SchoolClass::factory()->create());

        $form = $this->defaultForm();
        $this->assertSame(['school', 'teacher', 'course', 'service'], array_values(array_unique(array_column($form['questions'], 'target'))));
        $this->assertSame(['Reception', 'Cashier', 'IT support'], array_column($this->getJson('/api/v1/student-evaluation-services')->json('data'), 'name'));

        // A round for the Word A class only.
        $round = $this->round($form, ['all_classes' => false, 'class_ids' => [$class->id]]);
        $this->assertSame('open', $round['status']);
        $this->assertSame(1, $round['eligible']);

        // The other student doesn't see it.
        $this->actingAsTenantUser($otherUser);
        $this->assertSame([], $this->getJson('/api/v1/my-evaluations')->assertOk()->json('data'));
        $this->getJson("/api/v1/my-evaluations/{$round['id']}")->assertNotFound();

        $this->actingAsTenantUser($user);
        $this->assertSame([[$round['id'], 'open', null]], array_map(fn ($r) => [$r['id'], $r['status'], $r['submitted_at']], $this->getJson('/api/v1/my-evaluations')->json('data')));
        $evaluation = $this->getJson("/api/v1/my-evaluations/{$round['id']}")->assertOk()->json('data');
        $sections = collect($evaluation['sections'])->keyBy('target');
        $this->assertSame(['Chan Rith', 'Mey Lin'], array_column($sections['teacher']['targets'], 'name'));
        $this->assertSame(['MS Word'], array_column($sections['course']['targets'], 'name'));
        $this->assertCount(3, $sections['service']['targets']);

        // Required questions need an answer for every target; a choice must be one of the options.
        $missing = array_values(array_filter($this->answers($evaluation), fn ($a) => ! ($a['target_id'] === $teacher->id && isset($a['rating']))));
        $firstTeacherRating = collect($sections['teacher']['questions'])->firstWhere('type', 'rating')['id'];
        $this->postJson("/api/v1/my-evaluations/{$round['id']}", ['answers' => $missing])->assertJsonValidationErrors("answers.{$firstTeacherRating}.{$teacher->id}");
        $choice = collect($sections['school']['questions'])->firstWhere('type', 'choice')['id'];
        $bad = array_map(fn ($a) => $a['question_id'] === $choice ? [...$a, 'choice' => 'Never'] : $a, $this->answers($evaluation));
        $this->postJson("/api/v1/my-evaluations/{$round['id']}", ['answers' => $bad])->assertJsonValidationErrors("answers.{$choice}.school");

        // Sent once.
        $this->postJson("/api/v1/my-evaluations/{$round['id']}", ['answers' => $this->answers($evaluation)])->assertCreated();
        $this->postJson("/api/v1/my-evaluations/{$round['id']}", ['answers' => $this->answers($evaluation)])->assertJsonValidationErrors('round');
        $after = $this->getJson("/api/v1/my-evaluations/{$round['id']}")->assertOk()->json('data');
        $this->assertNotNull($after['submitted_at']);
        $this->assertSame([], $after['sections']);

        // The admin sees averages, comments with the student's name, and nobody pending.
        $this->actingAsTenantUser($this->manager);
        $results = $this->getJson("/api/v1/student-evaluation-rounds/{$round['id']}/results")->assertOk()->json('data');
        $this->assertSame([1, 1, []], [$results['eligible'], $results['submitted'], $results['pending']]);
        $teacherRow = collect($results['targets']['teacher'])->firstWhere('id', $teacher->id);
        $this->assertEquals(4, $teacherRow['average']);
        $comment = collect($teacherRow['questions'])->firstWhere('type', 'text')['comments'][0];
        $this->assertSame(['Good teacher', 'Word A', 'Sok Dara'], [$comment['text'], $comment['class_name'], $comment['student']['name']]);
        $this->assertSame(['Yes' => 1, 'Maybe' => 0, 'No' => 0], collect($results['targets']['school'][0]['questions'])->firstWhere('type', 'choice')['choices']);

        // Its form's questions are now locked; the round can't be deleted.
        $this->putJson("/api/v1/student-evaluation-forms/{$form['id']}", ['questions' => array_slice($form['questions'], 1)])->assertJsonValidationErrors('questions');
        $this->putJson("/api/v1/student-evaluation-forms/{$form['id']}", ['name' => 'Renamed', 'questions' => $form['questions']])->assertOk()->assertJsonPath('data.locked', true);
        $this->deleteJson("/api/v1/student-evaluation-rounds/{$round['id']}")->assertJsonValidationErrors('round');

        // The teacher sees their results only once the round has closed, without names or classes.
        $this->actingAsTenantUser($teacher->user);
        $this->assertSame([], $this->getJson('/api/v1/my-student-evaluation-results')->assertOk()->json('data'));
        StudentEvaluationRound::query()->whereKey($round['id'])->update(['closes_on' => now()->subDay()->toDateString()]);
        $mine = $this->getJson('/api/v1/my-student-evaluation-results')->assertOk()->json('data');
        $this->assertCount(1, $mine);
        $this->assertEquals([1, 4], [$mine[0]['responses'], $mine[0]['average']]);
        $mineComment = collect($mine[0]['questions'])->firstWhere('type', 'text')['comments'][0];
        $this->assertSame(['text' => 'Good teacher', 'class_name' => null], $mineComment);

        // A closed round takes no more answers.
        $this->actingAsTenantUser($otherUser);
        $this->postJson("/api/v1/my-evaluations/{$round['id']}", ['answers' => []])->assertJsonValidationErrors('round');
    }

    public function test_results_without_the_names_permission_hide_who_answered(): void
    {
        $class = SchoolClass::factory()->withTeacher(Staff::factory()->create())->create();
        [, $user] = $this->studentIn($class);
        [, $waiting] = $this->studentIn($class);
        $round = $this->round($this->defaultForm());

        $this->actingAsTenantUser($user);
        $evaluation = $this->getJson("/api/v1/my-evaluations/{$round['id']}")->json('data');
        $this->postJson("/api/v1/my-evaluations/{$round['id']}", ['answers' => $this->answers($evaluation, 5)])->assertCreated();

        $this->actingAsTenantUser($this->manager);
        $named = $this->getJson("/api/v1/student-evaluation-rounds/{$round['id']}/results")->json('data');
        $this->assertSame([2, 1, 1], [$named['eligible'], $named['submitted'], count($named['pending'])]);

        $this->actingAsAdminWithPermissions([Permissions::STUDENT_EVALUATIONS_VIEW]);
        $results = $this->getJson("/api/v1/student-evaluation-rounds/{$round['id']}/results")->assertOk()->json('data');
        $this->assertFalse($results['with_names']);
        $this->assertArrayNotHasKey('pending', $results);
        $comment = collect($results['targets']['school'][0]['questions'])->firstWhere('type', 'text')['comments'][0];
        $this->assertArrayNotHasKey('student', $comment);
        $this->postJson('/api/v1/student-evaluation-forms/default')->assertForbidden();
    }

    public function test_rounds_and_forms_need_the_permissions(): void
    {
        $form = $this->defaultForm();
        $round = $this->round($form);

        // Chosen classes need at least one class; a form in use can't be deleted.
        $this->postJson('/api/v1/student-evaluation-rounds', [
            'name' => 'X', 'student_evaluation_form_id' => $form['id'], 'opens_on' => '2026-12-01', 'closes_on' => '2026-12-10', 'all_classes' => false,
        ])->assertJsonValidationErrors('class_ids');
        $this->deleteJson("/api/v1/student-evaluation-forms/{$form['id']}")->assertJsonValidationErrors('form');
        $this->deleteJson("/api/v1/student-evaluation-rounds/{$round['id']}")->assertNoContent();

        $this->actingAsAdminWithPermissions([]);
        $this->getJson('/api/v1/student-evaluation-rounds')->assertForbidden();
        $this->getJson('/api/v1/student-evaluation-forms')->assertForbidden();
        $this->postJson('/api/v1/student-evaluation-services', ['name' => 'Library'])->assertForbidden();
    }
}

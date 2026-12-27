<?php

declare(strict_types=1);

namespace Tests\Feature\Academic;

use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Support\Authorization\Permissions;
use Database\Factories\StudentEducationFactory;
use Database\Factories\StudentGuardianFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;

/** Students > Guardians and Education history tabs. */
class StudentDetailTabsTest extends TestCase
{
    use HasAcademicAdmin, RefreshDatabase;

    private function student(string $first, string $last, ?string $enrollment = Enrollment::STATUS_ACTIVE): Student
    {
        $student = Student::factory()->create(['first_name' => $first, 'last_name' => $last, 'english_name' => null, 'email' => null]);
        if ($enrollment !== null) {
            Enrollment::factory()->forClass(SchoolClass::factory()->create())->create(['student_id' => $student->id, 'status' => $enrollment]);
        }

        return $student;
    }

    public function test_the_list_has_only_studying_students_including_those_with_nothing_recorded(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::STUDENTS_VIEW]);
        $with = $this->student('Anna', 'Sok');
        $without = $this->student('Bora', 'Chan');
        $this->student('Dara', 'Stopped', Enrollment::STATUS_STOPPED);
        $this->student('Eang', 'Noclass', null);
        StudentGuardianFactory::new()->forStudent($with)->count(2)->create();
        StudentEducationFactory::new()->forStudent($with)->create();

        $guardians = collect($this->getJson('/api/v1/students?filter[studying]=1&include=guardians')->assertOk()->json('data'))->keyBy('id');
        $this->assertEqualsCanonicalizing([$with->id, $without->id], $guardians->keys()->all());
        $this->assertCount(2, $guardians[$with->id]['guardians']);
        $this->assertSame([], $guardians[$without->id]['guardians']);

        $educations = collect($this->getJson('/api/v1/students?filter[studying]=1&include=educations')->assertOk()->json('data'))->keyBy('id');
        $this->assertCount(1, $educations[$with->id]['educations']);
        $this->assertSame([], $educations[$without->id]['educations']);

        // The plain Students list is unchanged.
        $this->getJson('/api/v1/students')->assertOk()->assertJsonCount(4, 'data')->assertJsonMissingPath('data.0.guardians');
    }

    public function test_the_full_name_can_be_searched(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::STUDENTS_VIEW]);
        $anna = $this->student('Anna', 'Sok');
        $this->student('Anna', 'Chan');

        $this->getJson('/api/v1/students?filter[studying]=1&include=guardians&search=anna%20sok')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $anna->id);
    }

    public function test_a_guardian_is_added_changed_and_deleted(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::STUDENTS_UPDATE]);
        $student = $this->student('Anna', 'Sok');
        $url = "/api/v1/students/{$student->id}/guardians";

        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['guardian_name', 'guardian_type', 'phone']);
        $id = $this->postJson($url, ['guardian_name' => 'Sok Father', 'guardian_type' => 'FATHER', 'phone' => '012345678'])->assertCreated()->json('data.id');
        $this->putJson("$url/$id", ['guardian_name' => 'Sok Dad', 'guardian_type' => 'FATHER', 'phone' => '012345678', 'email' => null])
            ->assertOk()->assertJsonPath('data.guardian_name', 'Sok Dad');

        // Not through another student.
        $other = $this->student('Bora', 'Chan');
        $this->deleteJson("/api/v1/students/{$other->id}/guardians/$id")->assertNotFound();

        $this->deleteJson("$url/$id")->assertSuccessful();
        $this->assertSame(0, $student->guardians()->count());
    }

    public function test_a_school_is_added_changed_and_deleted(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::STUDENTS_UPDATE]);
        $student = $this->student('Anna', 'Sok');
        $url = "/api/v1/students/{$student->id}/educations";
        $input = ['school_name' => 'Old School', 'address' => 'Phnom Penh', 'start_date' => '2020-01-01', 'end_date' => null, 'skill' => 'Grade 9', 'detail' => 'Finished'];

        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['school_name', 'address', 'start_date', 'skill', 'detail']);
        $id = $this->postJson($url, $input)->assertCreated()->assertJsonPath('data.start_date', '2020-01-01')->json('data.id');
        $this->putJson("$url/$id", ['end_date' => '2022-01-01'] + $input)->assertOk()->assertJsonPath('data.end_date', '2022-01-01');

        $other = $this->student('Bora', 'Chan');
        $this->putJson("/api/v1/students/{$other->id}/educations/$id", $input)->assertNotFound();

        $this->deleteJson("$url/$id")->assertSuccessful();
        $this->assertSame(0, $student->educations()->count());
    }

    public function test_changing_needs_the_update_permission(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::STUDENTS_VIEW]);
        $student = $this->student('Anna', 'Sok');
        $guardian = StudentGuardianFactory::new()->forStudent($student)->create();
        $education = StudentEducationFactory::new()->forStudent($student)->create();

        $this->postJson("/api/v1/students/{$student->id}/guardians", [])->assertForbidden();
        $this->deleteJson("/api/v1/students/{$student->id}/guardians/{$guardian->id}")->assertForbidden();
        $this->postJson("/api/v1/students/{$student->id}/educations", [])->assertForbidden();
        $this->deleteJson("/api/v1/students/{$student->id}/educations/{$education->id}")->assertForbidden();
    }
}

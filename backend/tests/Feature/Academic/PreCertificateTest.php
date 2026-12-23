<?php

declare(strict_types=1);

namespace Tests\Feature\Academic;

use App\Models\AcademicYear;
use App\Models\Book;
use App\Models\PreCertificate;
use App\Models\Student;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;

/**
 * Examination > Pre Certificate — certificates with details typed by hand
 * (PreCertificateController), printed and marked Issued like the
 * Certificate tab.
 */
class PreCertificateTest extends TestCase
{
    use HasAcademicAdmin, RefreshDatabase;

    private const ALL = [
        Permissions::EXAM_APPLICATIONS_VIEW,
        Permissions::EXAM_APPLICATIONS_CREATE,
        Permissions::EXAM_APPLICATIONS_UPDATE,
        Permissions::EXAM_APPLICATIONS_DELETE,
    ];

    public function test_a_pre_certificate_is_added_edited_listed_and_deleted(): void
    {
        $this->actingAsAdminWithPermissions(self::ALL);
        $student = Student::factory()->create(['english_name' => 'Sok Dara']);
        $book = Book::factory()->create(['title' => 'Excel 2024']);
        $year = AcademicYear::factory()->create(['name' => '2026-2027']);

        $id = $this->postJson('/api/v1/pre-certificates', [
            'student_id' => $student->id,
            'book_id' => $book->id,
            'course' => 'Computer',
            'exam_date' => '2026-12-20',
            'mention' => 'very_good',
            'score' => 92.5,
            'academic_year_id' => $year->id,
            'file_code' => 'NTS-000900',
        ])->assertCreated()
            ->assertJsonPath('data.book.title', 'Excel 2024')
            ->assertJsonPath('data.student.english_name', 'Sok Dara')
            ->assertJsonPath('data.score', '92.5')
            ->assertJsonPath('data.academic_year.name', '2026-2027')
            ->json('data.id');

        $this->putJson("/api/v1/pre-certificates/{$id}", [
            'student_id' => $student->id,
            'exam_date' => '2026-12-21',
            'mention' => 'excellent',
        ])->assertOk()->assertJsonPath('data.mention', 'excellent')->assertJsonPath('data.book', null);

        $this->getJson('/api/v1/pre-certificates?search=Sok')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.exam_date', '2026-12-21');
        $this->getJson('/api/v1/pre-certificates?search=nobody')->assertOk()->assertJsonCount(0, 'data');

        $this->deleteJson("/api/v1/pre-certificates/{$id}")->assertNoContent();
        $this->assertSame(0, PreCertificate::query()->count());
    }

    public function test_a_fail_mention_and_a_missing_student_are_refused(): void
    {
        $this->actingAsAdminWithPermissions(self::ALL);

        $this->postJson('/api/v1/pre-certificates', ['exam_date' => '2026-12-20', 'mention' => 'fail'])
            ->assertUnprocessable()->assertJsonValidationErrors(['student_id', 'mention']);
    }

    public function test_issued_and_temporary_dates_are_recorded_and_filtered(): void
    {
        $this->actingAsAdminWithPermissions(self::ALL);
        $first = PreCertificate::query()->create(['student_id' => Student::factory()->create()->id, 'exam_date' => '2026-12-01', 'mention' => 'good']);
        $second = PreCertificate::query()->create(['student_id' => Student::factory()->create()->id, 'exam_date' => '2026-12-02', 'mention' => 'good']);
        $today = now()->toDateString();

        $this->postJson('/api/v1/pre-certificates/issued', ['ids' => [$second->id], 'issued_date' => $today, 'temporary' => true])->assertOk();
        $this->assertSame($today, $second->fresh()->temporary_issued_date->toDateString());
        $this->assertNull($second->fresh()->issued_date);

        $this->postJson('/api/v1/pre-certificates/issued', ['ids' => [$first->id], 'issued_date' => $today, 'remark' => 'Given by hand'])->assertOk();
        $this->assertSame('Given by hand', $first->fresh()->issued_remark);

        $notIssued = collect($this->getJson('/api/v1/pre-certificates?issued=no')->json('data'))->pluck('id')->all();
        $this->assertSame([$second->id], $notIssued);

        $this->postJson('/api/v1/pre-certificates/issued', ['ids' => [$first->id], 'issued_date' => now()->addDay()->toDateString()])
            ->assertUnprocessable();
    }

    public function test_viewing_alone_cannot_add_or_issue(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::EXAM_APPLICATIONS_VIEW]);
        $certificate = PreCertificate::query()->create(['student_id' => Student::factory()->create()->id, 'exam_date' => '2026-12-01', 'mention' => 'good']);

        $this->getJson('/api/v1/pre-certificates')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/pre-certificates', ['student_id' => $certificate->student_id, 'exam_date' => '2026-12-01', 'mention' => 'good'])->assertForbidden();
        $this->postJson('/api/v1/pre-certificates/issued', ['ids' => [$certificate->id], 'issued_date' => now()->toDateString()])->assertForbidden();
        $this->deleteJson("/api/v1/pre-certificates/{$certificate->id}")->assertForbidden();
    }
}

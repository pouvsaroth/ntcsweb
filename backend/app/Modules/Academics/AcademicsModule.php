<?php

declare(strict_types=1);

namespace App\Modules\Academics;

use App\Models\Tenant;
use App\Modules\Module;
use Database\Seeders\TeacherPositionSeeder;

/**
 * The school: programs, classes, students, enrollments, attendance, exams.
 * See docs/architecture/multi-product.md (module registry).
 */
final class AcademicsModule extends Module
{
    public function code(): string
    {
        return 'academics';
    }

    public function label(): string
    {
        return 'Academics';
    }

    public function labelKm(): string
    {
        return 'សិក្សា';
    }

    public function menus(): array
    {
        return [
            'academic-programs' => ['Academic programs', 'កម្មវិធីសិក្សា'],
            'academic-years' => ['Academic years', 'ឆ្នាំសិក្សា'],
            'academic-terms' => ['Terms / semesters', 'ឆមាស'],
            'grade-levels' => ['Grade levels', 'កម្រិតថ្នាក់'],
            'curriculum' => ['Curriculum', 'ការរៀបចំកម្មវិធីសិក្សា'],
            'school-calendar' => ['School calendar', 'ប្រតិទិនសាលា'],
            'promotion-rules' => ['Promotion rules', 'លក្ខខណ្ឌឡើងថ្នាក់'],
            'student-promotions' => ['Promote students', 'ដំឡើងថ្នាក់សិស្ស'],
            'academic-reports' => ['Academic reports', 'របាយការណ៍សិក្សា'],
            'programs' => ['Programs', 'កម្មវិធី'],
            'course-packages' => ['Course packages', 'កញ្ចប់វគ្គសិក្សា'],
            // Were the Library module; courses, timetable and curriculum use them.
            'books' => ['Books', 'សៀវភៅ'],
            'book-categories' => ['Book categories', 'ប្រភេទសៀវភៅ'],
            'classes' => ['Classes', 'ថ្នាក់'],
            'timetable' => ['Timetable', 'កាលវិភាគ'],
            'lesson-plans' => ['Lesson plans', 'ផែនការបង្រៀន'],
            'classrooms' => ['Classrooms', 'បន្ទប់រៀន'],
            'buildings' => ['Buildings', 'អគារ'],
            'students' => ['Students', 'សិស្ស'],
            'enrollments' => ['Enrollments', 'ការចុះឈ្មោះចូលរៀន'],
            'attendance' => ['Student attendance', 'វត្តមានសិស្ស'],
            'make-up-class-requests' => ['Make-up class requests', 'សំណើរៀនសង'],
            'exam-applications' => ['Exam applications', 'ពាក្យប្រឡង'],
            'exam-scores' => ['Exam scores', 'ពិន្ទុប្រឡង'],
            'examination' => ['Examination', 'ការប្រឡង'],
            'assessment' => ['Assessment setup', 'ការកំណត់ការវាយតម្លៃ'],
            'exam-schedules' => ['Exam schedule', 'កាលវិភាគប្រឡង'],
            'gradebook' => ['Gradebook', 'សៀវភៅពិន្ទុ'],
            'student-feedback' => ['Student feedback', 'មតិសិស្ស'],
            'student-evaluations' => ['Student evaluation', 'ការវាយតម្លៃដោយសិស្ស'],
        ];
    }

    public function dashboardPermissions(): array
    {
        return [
            'dashboard.cards.register-student',
            'dashboard.cards.enrollment',
            'dashboard.cards.classes',
            'dashboard.cards.student-attendance',
            'dashboard.cards.registration-pending',
            'dashboard.attendance.view',
        ];
    }

    /** A class's teacher is a Staff member holding the "Teacher" position. */
    public function seed(Tenant $tenant): void
    {
        (new TeacherPositionSeeder)->ensureTeacherPosition($tenant);
    }
}

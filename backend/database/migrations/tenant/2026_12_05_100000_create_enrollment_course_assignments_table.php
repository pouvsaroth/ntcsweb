<?php

use App\Support\Tenancy\SchoolTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned. Invoices > Monthly students: which course a student who pays
 * by month studies, and from when to when — e.g. one $15/month enrollment
 * that studies MS Word for two weeks, then Excel for the rest of the month.
 * The payment stays on the enrollment; these rows only say what is being
 * studied. No end date = still studying it. See EnrollmentCourseAssignment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_course_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
            $table->foreignId('course_package_id')->constrained('course_packages')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['enrollment_id', 'start_date']);
        });

        $db = DB::connection($this->getConnection());
        SchoolTables::secure($db, 'enrollment_course_assignments');
        SchoolTables::grantAppRole($db);
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_course_assignments');
    }
};

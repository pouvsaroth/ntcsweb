<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned. A student who pays by month and finishes one course (scored,
 * or Not Exam) can go on studying a new course in the same class: a new
 * enrollment with its own Enrollment Code that carries the monthly billing
 * on (EnrollmentService::continueMonthly()).
 * - continues_enrollment_id: the enrollment it follows on from.
 * - billing_start_on / billing_months_before: where the monthly cycle
 *   started and how many months were already billed before this
 *   enrollment, so Next Payment keeps the same day each month
 *   (MonthlyBillingScheduleService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->foreignId('continues_enrollment_id')->nullable()->after('course_package_id')->constrained('enrollments')->nullOnDelete();
            $table->date('billing_start_on')->nullable()->after('start_study_on');
            $table->unsignedSmallInteger('billing_months_before')->default(0)->after('billing_start_on');
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('continues_enrollment_id');
            $table->dropColumn(['billing_start_on', 'billing_months_before']);
        });
    }
};

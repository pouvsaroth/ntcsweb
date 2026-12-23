<?php

use App\Support\Tenancy\SchoolTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned. Examination > Pre Certificate: a certificate given to a
 * student before (or without) the Exams / Grades flow, with its details
 * typed by hand — book, course, exam date, mention, score. Printed on the
 * same certificate designs as Examination > Certificate, and marked
 * Issued (or given a Temporary issue date) the same way.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pre_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('book_id')->nullable()->constrained('books')->nullOnDelete();
            $table->string('course', 150)->nullable();
            $table->date('exam_date');
            $table->string('mention', 12);
            $table->decimal('score', 5, 2)->nullable();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->string('file_code', 40)->nullable();
            $table->text('note')->nullable();
            $table->date('temporary_issued_date')->nullable();
            $table->date('issued_date')->nullable();
            $table->string('issued_remark', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->timestamps();

            $table->index('student_id');
            $table->index('exam_date');
        });

        $db = DB::connection($this->getConnection());
        SchoolTables::secure($db, 'pre_certificates');
        SchoolTables::grantAppRole($db);
    }

    public function down(): void
    {
        Schema::dropIfExists('pre_certificates');
    }
};

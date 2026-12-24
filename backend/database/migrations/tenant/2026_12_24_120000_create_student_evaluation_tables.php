<?php

use App\Support\Tenancy\SchoolTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned. Student evaluation: students rate the school, their
 * teachers, their course and the school's services.
 * - student_evaluation_forms / _questions: the questions, each about one
 *   target (school, teacher, course, service): rated 1–5, one choice of a
 *   list, or answered in words.
 * - student_evaluation_services: what "services" means here (reception,
 *   cashier, IT support ...).
 * - student_evaluation_rounds (+ _round_classes): a form open to students
 *   from one date to another, for every studying student or chosen classes.
 * - student_evaluation_responses / _answers: one response per student per
 *   round; each answer is one question about one target (`target_id`: the
 *   teacher's staff id, the course package id, the service id; null for the
 *   school). Teachers only ever see totals and comments, never names.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_evaluation_forms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('student_evaluation_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_evaluation_form_id')->constrained('student_evaluation_forms')->cascadeOnDelete();
            $table->string('target', 20);
            $table->string('section', 255)->nullable();
            $table->text('question');
            $table->string('type', 20);
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['student_evaluation_form_id', 'sort_order']);
        });

        Schema::create('student_evaluation_services', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('student_evaluation_rounds', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->foreignId('student_evaluation_form_id')->constrained('student_evaluation_forms')->restrictOnDelete();
            $table->date('opens_on');
            $table->date('closes_on');
            $table->boolean('all_classes')->default(true);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['opens_on', 'closes_on']);
        });

        Schema::create('student_evaluation_round_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_evaluation_round_id')->constrained('student_evaluation_rounds')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();

            $table->unique(['student_evaluation_round_id', 'class_id']);
            $table->index('class_id');
        });

        Schema::create('student_evaluation_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_evaluation_round_id')->constrained('student_evaluation_rounds')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->timestamp('submitted_at');
            $table->timestamps();

            $table->unique(['student_evaluation_round_id', 'student_id']);
            $table->index('student_id');
        });

        Schema::create('student_evaluation_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_evaluation_response_id')->constrained('student_evaluation_responses')->cascadeOnDelete();
            $table->foreignId('student_evaluation_question_id')->constrained('student_evaluation_questions')->restrictOnDelete();
            $table->string('target', 20);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->unsignedBigInteger('class_id')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('choice', 255)->nullable();
            $table->text('text')->nullable();
            $table->timestamps();

            $table->index('student_evaluation_response_id');
            $table->index(['student_evaluation_question_id', 'target', 'target_id']);
            $table->index(['target', 'target_id']);
        });

        $db = DB::connection($this->getConnection());
        foreach ([
            'student_evaluation_forms', 'student_evaluation_questions', 'student_evaluation_services', 'student_evaluation_rounds',
            'student_evaluation_round_classes', 'student_evaluation_responses', 'student_evaluation_answers',
        ] as $table) {
            SchoolTables::secure($db, $table);
        }
        SchoolTables::grantAppRole($db);
    }

    public function down(): void
    {
        Schema::dropIfExists('student_evaluation_answers');
        Schema::dropIfExists('student_evaluation_responses');
        Schema::dropIfExists('student_evaluation_round_classes');
        Schema::dropIfExists('student_evaluation_rounds');
        Schema::dropIfExists('student_evaluation_services');
        Schema::dropIfExists('student_evaluation_questions');
        Schema::dropIfExists('student_evaluation_forms');
    }
};

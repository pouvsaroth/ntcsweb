<?php

use App\Support\Tenancy\SchoolTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned. Political Party > Party Structure: who sits in each box, from
 * HRM staff — Head / Deputy / Member with an optional title, from a start
 * date to an end date (no end = current; ended rows stay as history). A box
 * that repeats per branch keeps its members per party branch
 * (`party_branch_id`, required there, empty elsewhere). A box with members
 * cannot be deleted; deleting a branch or a staff record removes their rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_unit_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('party_unit_id')->constrained('party_units')->restrictOnDelete();
            $table->foreignId('party_branch_id')->nullable()->constrained('party_branches')->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('role', 10);
            $table->string('title')->nullable();
            $table->date('started_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->text('remark')->nullable();
            $table->timestamps();

            $table->index(['party_unit_id', 'party_branch_id']);
        });

        $db = DB::connection($this->getConnection());
        SchoolTables::secure($db, 'party_unit_members');
        SchoolTables::grantAppRole($db);
    }

    public function down(): void
    {
        Schema::dropIfExists('party_unit_members');
    }
};

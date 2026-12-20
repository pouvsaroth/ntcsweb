<?php

use App\Support\Tenancy\SchoolTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HRM > Staff > Position history: each position a staff member held, from
 * `start_date` to `end_date` (none: the one they hold now). Giving a new
 * position ends the open one the day before the new one starts — see
 * StaffPositionService. Every staff member's current position is filled in
 * here as their first row, from their hire date (or the day they were added).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_position_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->foreignId('position_id')->constrained('positions')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->text('note')->nullable();
            // No DB-level foreign key: users live in the central database.
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->timestamps();

            $table->index(['staff_id', 'start_date']);
        });

        $db = DB::connection($this->getConnection());
        SchoolTables::secure($db, 'staff_position_histories');
        SchoolTables::grantAppRole($db);

        // Migrations may run as a superuser, which skips the per-school row
        // policy — so the staff are filtered to this school explicitly.
        $current = SchoolTables::CURRENT;
        $db->statement(<<<SQL
            INSERT INTO staff_position_histories (staff_id, position_id, start_date, created_at, updated_at)
            SELECT s.id, s.position_id, COALESCE(s.hire_date, s.created_at::date, CURRENT_DATE), now(), now()
            FROM staff s
            WHERE s.position_id IS NOT NULL AND s.tenant_id = {$current}
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_position_histories');
    }
};

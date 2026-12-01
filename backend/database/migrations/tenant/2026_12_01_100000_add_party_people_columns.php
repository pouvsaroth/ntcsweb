<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned. Political Party > Candidates & Agents (owner, 2026-12-01):
 * party people are kept in HRM > Staff under a party position.
 *
 * - positions.party_role: null = employee, else candidate | agent. Staff in
 *   a party position are left out of the employee lists (attendance, leave,
 *   payroll, org chart, pickers).
 * - staff.phone: optional, since a login (which needs the phone) is now a choice.
 * - commune_members: the candidate list's own columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->string('party_role', 10)->nullable();
        });
        Schema::table('staff', function (Blueprint $table) {
            $table->string('phone', 32)->nullable()->change();
        });
        Schema::table('commune_members', function (Blueprint $table) {
            $table->string('address')->nullable();
            $table->string('office_code', 20)->nullable();
            $table->string('education')->nullable();
        });
    }

    /** staff.phone stays optional: staff saved without one would block the change back. */
    public function down(): void
    {
        Schema::table('commune_members', function (Blueprint $table) {
            $table->dropColumn(['address', 'office_code', 'education']);
        });
        Schema::table('positions', function (Blueprint $table) {
            $table->dropColumn('party_role');
        });
    }
};

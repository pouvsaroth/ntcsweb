<?php

use App\Support\Tenancy\SchoolTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned. Political Party > Candidates & Agents, Agents: the party's
 * polling and counting agents, by commune and election office, per election
 * year. Each is an HRM staff member, on the list once per year (and can be
 * a candidate too). Place ids point at the central geography tables (no
 * foreign key). Their papers are party_papers (by year and staff member).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_agents', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('election_year');
            $table->unsignedBigInteger('province_id');
            $table->unsignedBigInteger('district_id');
            $table->unsignedBigInteger('commune_id');
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('address')->nullable();
            $table->string('office_code', 20)->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();

            $table->unique(['election_year', 'staff_id']);
            $table->index(['election_year', 'province_id', 'district_id', 'commune_id']);
        });

        $db = DB::connection($this->getConnection());
        SchoolTables::secure($db, 'party_agents');
        SchoolTables::grantAppRole($db);
    }

    public function down(): void
    {
        Schema::dropIfExists('party_agents');
    }
};

<?php

use App\Support\Tenancy\SchoolTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned, one row (see PartyReportSetting::current()). Political Party
 * > Candidates & Agents, Summary: what the printed lists say at the top and
 * who signs them. All optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_report_settings', function (Blueprint $table) {
            $table->id();
            $table->string('party_name')->nullable(); // empty: the organisation's name
            $table->string('motto')->nullable();
            $table->string('candidate_ref', 50)->nullable(); // after "លេខ៖....." on the summary and candidate lists
            $table->string('agent_ref', 50)->nullable(); // the same on agent lists and approvals
            $table->string('approver_name')->nullable(); // signs the summary for the province's election working group
            $table->timestamps();
        });

        $db = DB::connection($this->getConnection());
        SchoolTables::secure($db, 'party_report_settings');
        SchoolTables::grantAppRole($db);
    }

    public function down(): void
    {
        Schema::dropIfExists('party_report_settings');
    }
};

<?php

use App\Support\Tenancy\SchoolTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned. Political Party > Candidates & Agents: the papers received
 * from a person for an election year. A party_papers row means that paper is
 * ticked; its scans / photos (none, or several such as an ID card's two
 * sides) are private files on the `local` disk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_papers', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('election_year');
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('type', 20); // id_card | office | membership_form | other
            $table->timestamps();

            $table->unique(['election_year', 'staff_id', 'type']);
        });

        Schema::create('party_paper_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('party_paper_id')->constrained('party_papers')->cascadeOnDelete();
            $table->string('file_path', 500);
            $table->string('file_name');
            $table->string('mime', 150)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();

            $table->index('party_paper_id');
        });

        $db = DB::connection($this->getConnection());
        SchoolTables::secure($db, 'party_papers');
        SchoolTables::secure($db, 'party_paper_files');
        SchoolTables::grantAppRole($db);
    }

    public function down(): void
    {
        Schema::dropIfExists('party_paper_files');
        Schema::dropIfExists('party_papers');
    }
};

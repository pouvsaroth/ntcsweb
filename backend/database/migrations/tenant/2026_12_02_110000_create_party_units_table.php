<?php

use App\Support\Tenancy\SchoolTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned. Political Party > Party Structure: the boxes of the party's
 * chart (Congress, President, councils, committees, departments ...) as a
 * tree. `placement` draws a box below its parent or beside it (an adviser
 * next to the President). A `per_branch` box, and everything under it, is
 * repeated for every party branch (the provincial / district / commune
 * executive committees). A box with boxes under it cannot be deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('party_units')->restrictOnDelete();
            $table->string('name_km');
            $table->string('name_en')->nullable();
            $table->string('kind', 12);
            $table->string('placement', 6)->default('below');
            $table->boolean('per_branch')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->text('remark')->nullable();
            $table->timestamps();

            $table->index(['parent_id', 'sort_order']);
        });

        $db = DB::connection($this->getConnection());
        SchoolTables::secure($db, 'party_units');
        SchoolTables::grantAppRole($db);
    }

    public function down(): void
    {
        Schema::dropIfExists('party_units');
    }
};

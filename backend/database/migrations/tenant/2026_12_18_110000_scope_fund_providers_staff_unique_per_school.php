<?php

use App\Support\Tenancy\SchoolTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `fund_providers.staff_id` was added as a plain unique index. Unique indexes
 * must be per school: re-securing the table rewrites it to
 * (tenant_id, staff_id). Safe to run again; already-scoped indexes are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        SchoolTables::secure(DB::connection($this->getConnection()), 'fund_providers');
    }

    public function down(): void
    {
        // Nothing to undo: the per-school index is the correct shape.
    }
};

<?php

use App\Support\Tenancy\SchoolTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fund > Providers:
 * - `staff_id`: a provider added from HRM > Staff. Their name, gender and
 *   phone follow the staff record; one provider per staff member.
 * - `fund_provider_duties`: a duty provider gives `amount` to one fund every
 *   month from `from_month` (until `to_month`, or with no end). Providers by
 *   month shows what each still owes. Months are stored as their 1st day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fund_providers', function (Blueprint $table) {
            $table->foreignId('staff_id')->nullable()->unique()->after('code')->constrained('staff')->nullOnDelete();
        });

        Schema::create('fund_provider_duties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fund_provider_id')->constrained('fund_providers')->cascadeOnDelete();
            $table->foreignId('fund_id')->constrained('funds')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('from_month');
            $table->date('to_month')->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['fund_provider_id', 'from_month']);
            $table->index('fund_id');
        });

        $db = DB::connection($this->getConnection());
        SchoolTables::secure($db, 'fund_provider_duties');
        SchoolTables::grantAppRole($db);
    }

    public function down(): void
    {
        Schema::dropIfExists('fund_provider_duties');
        Schema::table('fund_providers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('staff_id');
        });
    }
};

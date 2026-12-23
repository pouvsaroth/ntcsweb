<?php

use App\Support\Tenancy\SchoolTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned. Political Party > Gift stock: the gifts the party keeps
 * (rice, skirts, soy sauce ...) and every movement of them.
 * - party_stock_items: what is kept, counted in its `unit` (sack, piece ...).
 * - party_stock_moves: one receipt (`in`, a gift from someone) or issue
 *   (`out`, given to someone) on a date. The person is a party person
 *   (`staff_id`, HRM > Staff) or anyone else by name, phone and place.
 * - party_stock_move_lines: each item and quantity of a move.
 * The stock of an item is what came in minus what went out; an issue can
 * never take more than is in stock (PartyStockService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_stock_items', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('unit', 30);
            $table->string('category', 60)->nullable();
            $table->text('note')->nullable();
            $table->string('status', 10)->default('active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique('name');
        });

        Schema::create('party_stock_moves', function (Blueprint $table) {
            $table->id();
            $table->string('type', 3);
            $table->date('moved_on');
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('person_name', 150)->nullable();
            $table->string('person_phone', 40)->nullable();
            $table->string('person_place', 255)->nullable();
            $table->string('purpose', 255)->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['type', 'moved_on']);
            $table->index('staff_id');
        });

        Schema::create('party_stock_move_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('party_stock_move_id')->constrained('party_stock_moves')->cascadeOnDelete();
            $table->foreignId('party_stock_item_id')->constrained('party_stock_items')->restrictOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index('party_stock_item_id');
        });

        $db = DB::connection($this->getConnection());
        foreach (['party_stock_items', 'party_stock_moves', 'party_stock_move_lines'] as $table) {
            SchoolTables::secure($db, $table);
        }
        SchoolTables::grantAppRole($db);
    }

    public function down(): void
    {
        Schema::dropIfExists('party_stock_move_lines');
        Schema::dropIfExists('party_stock_moves');
        Schema::dropIfExists('party_stock_items');
    }
};

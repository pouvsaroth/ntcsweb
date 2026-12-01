<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned. Political Party > Candidates & Agents (owner, 2026-12-01):
 *
 * - village_id: the village picked in the commune (central geography, no
 *   foreign key). `address` keeps its Khmer name, or what an imported file
 *   says when that is not a village we know.
 * - joined_on: the day they became a party member.
 */
return new class extends Migration
{
    private const TABLES = ['commune_members', 'party_agents'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedBigInteger('village_id')->nullable();
                $table->date('joined_on')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['village_id', 'joined_on']);
            });
        }
    }
};

<?php

use App\Support\Authorization\PermissionRegistry;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds the `hide-tab.*` marks Settings > Roles already offered but the server
 * refused: the Marketing tabs, Certificate designs and Geofences (see
 * TabVisibility). Nothing is granted: every role keeps every tab.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistry::class)->sync();
    }

    public function down(): void
    {
        // sync() removes permissions that left the catalog; nothing to undo by hand.
    }
};

<?php

use App\Support\Authorization\PermissionRegistry;
use Illuminate\Database\Migrations\Migration;

/**
 * Political Party > Candidates & Agents now has a Summary tab: adds its
 * `hide-tab.*` mark so Settings > Roles shows a Show box for it (see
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

<?php

use App\Support\Authorization\PermissionRegistry;
use Illuminate\Database\Migrations\Migration;

/**
 * Approval Flow moved under E-Approvals as one menu with tabs (Groups, Flow
 * Setting): adds their `hide-tab.*` marks so Settings > Roles shows a Show
 * box per tab (see TabVisibility). Nothing is granted: every role keeps
 * every tab.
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

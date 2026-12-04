<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('master_core_roles')) {
            return;
        }

        if (Schema::hasColumn('master_core_roles', 'deleted_at')) {
            return;
        }

        Schema::table('master_core_roles', function (Blueprint $table): void {
            $table->softDeletes('deleted_at');
            $table->index('deleted_at', 'mc_roles_deleted_at_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('master_core_roles') || ! Schema::hasColumn('master_core_roles', 'deleted_at')) {
            return;
        }

        // Preserve trashed roles if this feature is rolled back; removing the column would silently restore them.
        if (DB::table('master_core_roles')->whereNotNull('deleted_at')->exists()) {
            throw new RuntimeException('Cannot remove role trash support while trashed roles exist. Restore or review them before rollback.');
        }

        Schema::table('master_core_roles', function (Blueprint $table): void {
            $table->dropIndex('mc_roles_deleted_at_index');
            $table->dropColumn('deleted_at');
        });
    }
};

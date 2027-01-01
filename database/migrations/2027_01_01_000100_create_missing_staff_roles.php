<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

/**
 * Looking users up by a role that does not exist throws, so every staff role
 * must be present. Existing roles and their permissions are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['super_admin', 'owner', 'hq_admin', 'ops_manager', 'mkt_manager', 'branch_manager', 'cashier', 'barista'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    public function down(): void
    {
        // Roles may already be assigned to people, so they are kept.
    }
};

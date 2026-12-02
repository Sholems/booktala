<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Role::findByName('admin', 'web')->givePermissionTo('property.delete');
    }

    public function down(): void
    {
        Role::findByName('admin', 'web')->revokePermissionTo('property.delete');
    }
};

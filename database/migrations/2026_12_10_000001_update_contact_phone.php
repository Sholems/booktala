<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        Setting::set('phone', '+2348105514520');
    }

    public function down(): void
    {
        // Keep the current contact number when rolling back other changes.
    }
};

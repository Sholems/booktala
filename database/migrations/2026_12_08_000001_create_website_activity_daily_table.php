<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_activity_daily', function (Blueprint $table) {
            $table->date('day');
            $table->string('page', 240);
            $table->string('event', 24);
            $table->string('source', 12);
            $table->string('screen', 8);
            $table->unsignedBigInteger('total')->default(0);
            $table->primary(['day', 'page', 'event', 'source', 'screen'], 'website_activity_daily_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_activity_daily');
    }
};

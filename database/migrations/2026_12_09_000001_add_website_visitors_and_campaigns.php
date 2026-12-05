<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Website activity, part two: a daily count of distinct visitors and a daily
 * tally per marketing campaign (UTM tags). Both hold counts only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_visitors_daily', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedBigInteger('visitors')->default(0);
        });

        Schema::create('website_campaign_daily', function (Blueprint $table) {
            $table->date('day');
            $table->string('utm_source', 60);
            $table->string('utm_medium', 60);
            $table->string('utm_campaign', 60);
            $table->string('event', 24);
            $table->unsignedBigInteger('total')->default(0);
            $table->primary(['day', 'utm_source', 'utm_medium', 'utm_campaign', 'event'], 'website_campaign_daily_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_campaign_daily');
        Schema::dropIfExists('website_visitors_daily');
    }
};

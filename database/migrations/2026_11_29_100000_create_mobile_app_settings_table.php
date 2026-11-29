<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Single-row version policy consumed by the Quisat mobile app force-update gate
 * (GET /api/v1/app/version).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('ios_store_url')->nullable();
            $table->string('android_store_url')->nullable();
            // Latest = current store release (optional "update available" prompt).
            $table->string('latest_version_ios', 20)->nullable();
            $table->string('latest_version_android', 20)->nullable();
            // Minimum = oldest build still allowed (blocking update screen).
            $table->string('minimum_version_ios', 20)->nullable();
            $table->string('minimum_version_android', 20)->nullable();
            $table->text('update_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_app_settings');
    }
};

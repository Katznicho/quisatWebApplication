<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parent_guardians', function (Blueprint $table) {
            // The community services this parent chose to see. Null with no
            // services_chosen_at means they have not chosen yet.
            $table->json('chosen_services')->nullable()->after('universal_code');
            $table->timestamp('services_chosen_at')->nullable()->after('chosen_services');
        });
    }

    public function down(): void
    {
        Schema::table('parent_guardians', function (Blueprint $table) {
            $table->dropColumn(['chosen_services', 'services_chosen_at']);
        });
    }
};

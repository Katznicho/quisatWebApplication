<?php

use App\Services\SignupBlocklist;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('blocked_signups')) {
            Schema::create('blocked_signups', function (Blueprint $table) {
                $table->id();
                $table->string('type', 16);
                $table->string('value');
                $table->string('reason')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['type', 'value']);
            });
        }

        app(SignupBlocklist::class)->ensureDefaults();
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_signups');
    }
};

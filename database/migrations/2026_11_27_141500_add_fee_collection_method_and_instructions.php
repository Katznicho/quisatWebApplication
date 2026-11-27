<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fees', function (Blueprint $table) {
            if (! Schema::hasColumn('fees', 'collection_method')) {
                $table->string('collection_method')->nullable()->after('external_student_code');
            }
            if (! Schema::hasColumn('fees', 'payment_instructions')) {
                $table->text('payment_instructions')->nullable()->after('collection_method');
            }
        });

        if (Schema::hasColumn('fees', 'collection_method') && Schema::hasColumn('fees', 'external_payment_system')) {
            DB::table('fees')
                ->whereNull('collection_method')
                ->whereNotNull('external_payment_system')
                ->update(['collection_method' => DB::raw('external_payment_system')]);
        }
    }

    public function down(): void
    {
        Schema::table('fees', function (Blueprint $table) {
            foreach (['payment_instructions', 'collection_method'] as $column) {
                if (Schema::hasColumn('fees', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

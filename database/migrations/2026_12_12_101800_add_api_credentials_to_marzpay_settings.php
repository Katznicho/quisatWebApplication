<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marzpay_settings')) {
            return;
        }

        Schema::table('marzpay_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('marzpay_settings', 'marzpay_api_key')) {
                $table->longText('marzpay_api_key')->nullable()->after('card_charge_value');
            }
            if (! Schema::hasColumn('marzpay_settings', 'marzpay_api_secret')) {
                $table->longText('marzpay_api_secret')->nullable()->after('marzpay_api_key');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('marzpay_settings')) {
            return;
        }

        Schema::table('marzpay_settings', function (Blueprint $table) {
            foreach (['marzpay_api_key', 'marzpay_api_secret'] as $column) {
                if (Schema::hasColumn('marzpay_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

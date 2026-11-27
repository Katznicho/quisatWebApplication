<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            if (! Schema::hasColumn('conversations', 'description')) {
                $table->text('description')->nullable()->after('title');
            }
        });

        Schema::table('conversation_participants', function (Blueprint $table) {
            if (! Schema::hasColumn('conversation_participants', 'is_admin')) {
                $table->boolean('is_admin')->default(false)->after('is_active');
            }
            if (! Schema::hasColumn('conversation_participants', 'muted_at')) {
                $table->timestamp('muted_at')->nullable()->after('is_admin');
            }
        });

        Schema::table('messages', function (Blueprint $table) {
            if (! Schema::hasColumn('messages', 'reply_to_id')) {
                $table->foreignId('reply_to_id')->nullable()->after('sender_id')->constrained('messages')->nullOnDelete();
            }
            if (! Schema::hasColumn('messages', 'edited_at')) {
                $table->timestamp('edited_at')->nullable()->after('content');
            }
            if (! Schema::hasColumn('messages', 'hidden_for')) {
                $table->json('hidden_for')->nullable()->after('edited_at');
            }
            if (! Schema::hasColumn('messages', 'reactions')) {
                $table->json('reactions')->nullable()->after('hidden_for');
            }
            if (! Schema::hasColumn('messages', 'is_pinned')) {
                $table->boolean('is_pinned')->default(false)->after('reactions');
            }
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            if (Schema::hasColumn('messages', 'reply_to_id')) {
                $table->dropConstrainedForeignId('reply_to_id');
            }
            foreach (['is_pinned', 'reactions', 'hidden_for', 'edited_at'] as $column) {
                if (Schema::hasColumn('messages', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('conversation_participants', function (Blueprint $table) {
            foreach (['muted_at', 'is_admin'] as $column) {
                if (Schema::hasColumn('conversation_participants', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('conversations', function (Blueprint $table) {
            if (Schema::hasColumn('conversations', 'description')) {
                $table->dropColumn('description');
            }
        });
    }
};

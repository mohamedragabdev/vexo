<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The unique index prevents exact (sender_id, receiver_id) duplicates.
     * It is a backstop only: the reverse-order pair is prevented at the
     * application level by Conversation::findOrCreateBetween(), which
     * checks both directions before creating a conversation.
     */
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->unique(['sender_id', 'receiver_id'], 'conversations_pair_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique('conversations_pair_unique');
        });
    }
};

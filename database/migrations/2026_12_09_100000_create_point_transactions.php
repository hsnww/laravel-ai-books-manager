<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * محفظة نقاط المحادثة مع الكتاب (إضافي فقط): دفتر حركات، ورصيد على المستخدم،
 * والنقاط المخصومة على كل جواب.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('point_transactions')) {
            Schema::create('point_transactions', function (Blueprint $table) {
                $table->id();
                $table->integer('user_id')->index();
                $table->integer('amount');
                $table->integer('balance_after');
                $table->string('type', 20)->index();
                $table->unsignedBigInteger('book_chat_message_id')->nullable()->index();
                $table->decimal('cost_usd', 10, 6)->nullable();
                $table->decimal('paid_usd', 10, 2)->nullable();
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasColumn('users', 'points_balance')) {
            Schema::table('users', fn (Blueprint $table) => $table->integer('points_balance')->default(0));
        }
        if (! Schema::hasColumn('book_chat_messages', 'points')) {
            Schema::table('book_chat_messages', fn (Blueprint $table) => $table->integer('points')->nullable());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('point_transactions');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('points_balance'));
        Schema::table('book_chat_messages', fn (Blueprint $table) => $table->dropColumn('points'));
    }
};

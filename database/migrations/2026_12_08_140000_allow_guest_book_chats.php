<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * محادثة الزائر غير المسجل: user_id يقبل الفراغ، ومفتاح الزائر (من جلسته) يحدد محادثاته.
 * لا يُحذف شيء ولا تتغير بيانات قائمة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('book_chats', function (Blueprint $table) {
            $table->integer('user_id')->nullable()->change();
        });
        if (! Schema::hasColumn('book_chats', 'guest_key')) {
            Schema::table('book_chats', function (Blueprint $table) {
                $table->string('guest_key', 64)->nullable()->after('user_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('book_chats', 'guest_key')) {
            Schema::table('book_chats', function (Blueprint $table) {
                $table->dropColumn('guest_key');
            });
        }
    }
};

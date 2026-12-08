<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** الجزء العام من الجواب (من خارج الكتاب)، منفصلًا عما جاء من الكتاب، ليُعرض ويُراجع وحده */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('book_chat_messages', 'general')) {
            Schema::table('book_chat_messages', function (Blueprint $table) {
                $table->text('general')->nullable()->after('content');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('book_chat_messages', 'general')) {
            Schema::table('book_chat_messages', function (Blueprint $table) {
                $table->dropColumn('general');
            });
        }
    }
};

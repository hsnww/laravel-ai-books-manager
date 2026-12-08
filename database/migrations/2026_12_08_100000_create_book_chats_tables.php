<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المحادثة مع الكتاب: كل محادثة ورسائلها محفوظة لدراستها من الإدارة (الجودة، التكلفة، محاولات الإساءة).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_chats', function (Blueprint $table) {
            $table->id();
            // users.id وbooks.id من جداول قديمة بنوع int: بلا مفاتيح أجنبية (كجداول البحث والمعالجة)
            $table->integer('user_id')->index();
            $table->integer('book_id')->index();
            $table->string('language', 40);
            $table->unsignedInteger('messages_count')->default(0);
            $table->decimal('cost', 10, 6)->default(0);
            $table->timestamps();
            $table->index(['user_id', 'book_id', 'updated_at']);
        });

        Schema::create('book_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_chat_id')->constrained()->cascadeOnDelete();
            $table->string('role', 12); // user | assistant
            $table->text('content');
            $table->json('sources')->nullable();
            $table->string('provider', 20)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost', 10, 6)->default(0);
            // exhaustive | verbatim | leak | error: ما رُدّ دون جواب النموذج أو حُجب
            $table->string('flag', 20)->nullable()->index();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_chat_messages');
        Schema::dropIfExists('book_chats');
    }
};

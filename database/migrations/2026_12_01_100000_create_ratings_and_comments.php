<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * التقييمات: للجميع، تقييم واحد لكل جهاز لكل عنصر (يُعدَّل ولا يتكرر):
 *   kind = book (الكتاب كله، بلا لغة ولا فصل) | text | summary | key_points (فصل بلغة).
 * التعليقات: للمسجلين، على صفحة الكتاب بلغتها، بمراجعة أو بدونها حسب إعدادات الموقع.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ratings', function (Blueprint $table) {
            $table->id();
            $table->integer('book_id');
            $table->string('kind', 20);
            $table->string('language', 30)->default('');
            $table->unsignedInteger('chapter')->default(0);
            $table->unsignedTinyInteger('stars');
            $table->string('device', 64);              // sha256 لمعرّف الجهاز (ملف تعريف دائم)
            $table->integer('user_id')->nullable();          // users.id عمود int
            $table->string('ip_hash', 64)->nullable();  // للحد من التكرار بمسح ملفات التعريف
            $table->timestamps();

            $table->unique(['book_id', 'kind', 'language', 'chapter', 'device'], 'ratings_target_device_unique');
            $table->index(['book_id', 'kind', 'language', 'chapter'], 'ratings_target_index');
            $table->foreign('book_id')->references('id')->on('books')->cascadeOnDelete();
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->integer('book_id');
            $table->integer('user_id');
            $table->string('language', 30);
            $table->text('body');
            $table->string('status', 20)->default('pending')->index(); // pending, approved, rejected
            $table->string('ip', 45)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['book_id', 'language', 'status']);
            $table->foreign('book_id')->references('id')->on('books')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
        Schema::dropIfExists('ratings');
    }
};

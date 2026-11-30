<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * أغلفة الكتب: غلاف لكل (كتاب، لغة). التصميم (ألوان ونمط ونصوص) محفوظ JSON
 * ليُعاد رسمه دون استدعاء Claude مرة أخرى، والصورة PNG (400×600) في covers/{book}/{lang}.png
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_covers', function (Blueprint $table) {
            $table->id();
            $table->integer('book_id');
            $table->string('language', 50)->comment('لغة نصوص الغلاف: Arabic, English...');
            $table->json('design')->comment('الألوان والنمط والتخطيط والنصوص');
            $table->string('path')->comment('مسار PNG على قرص public');
            $table->string('source', 20)->default('free')->comment('claude | free');
            $table->string('model')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->timestamps();

            $table->unique(['book_id', 'language']);
            $table->foreign('book_id')->references('id')->on('books')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_covers');
    }
};

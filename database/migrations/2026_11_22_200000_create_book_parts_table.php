<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * أجزاء كتاب PDF بعد تقسيمه يدويًا: نطاق الصفحات، والعنوان، وحالة قراءة النص بالذكاء الاصطناعي.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_parts', function (Blueprint $table) {
            $table->id();
            $table->integer('book_id');
            $table->foreign('book_id')->references('id')->on('books')->cascadeOnDelete();
            $table->unsignedInteger('number');          // ترتيب الجزء: يصبح بادئة الملف 0001_
            $table->string('title', 255);
            $table->unsignedInteger('start_page');
            $table->unsignedInteger('end_page');
            $table->string('pdf_path');                  // نسبي إلى قرص public
            $table->string('text_path')->nullable();     // نسبي إلى قرص public بعد الاستخراج
            $table->enum('status', ['pending', 'queued', 'processing', 'done', 'failed', 'skipped'])->default('pending');
            $table->unsignedInteger('pages_done')->default(0);
            $table->text('error')->nullable();
            $table->string('model')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->timestamps();

            $table->unique(['book_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_parts');
    }
};

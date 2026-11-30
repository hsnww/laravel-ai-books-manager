<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * كتالوج الكتب في مصادر خارجية (Standard Ebooks حاليًا): تُجمع معلوماتها أولًا،
 * ولا يُنشأ كتاب في النظام إلا عند "جلب النص" (book_id بعدها).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_books', function (Blueprint $table) {
            $table->id();
            $table->string('source', 40)->default('standardebooks')->index();
            $table->string('url', 500)->unique();
            $table->string('single_page_url', 500);
            $table->string('title', 500);
            $table->string('title_ar', 500)->nullable();
            $table->json('authors')->nullable();      // [{name, name_ar, birth, death}]
            $table->json('translators')->nullable();  // [{name, name_ar}]
            $table->json('subjects')->nullable();
            $table->json('collections')->nullable();
            $table->integer('publication_year')->nullable();
            $table->integer('author_death_year')->nullable(); // وفاة آخر المؤلفين إن عُرفت سنوات وفاتهم كلهم
            $table->unsignedInteger('words')->nullable();
            $table->text('description')->nullable();
            $table->text('short_description_ar')->nullable();
            $table->text('summary_ar')->nullable();
            $table->string('public_domain_note', 500)->nullable();
            $table->string('status', 20)->default('new')->index(); // new, queued, downloading, imported, failed
            $table->text('error')->nullable();
            $table->unsignedInteger('sections')->nullable();
            // books.id عمود int (لا bigint) منذ جدول الكتب الأول
            $table->integer('book_id')->nullable();
            $table->foreign('book_id')->references('id')->on('books')->nullOnDelete();
            $table->timestamp('downloaded_at')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_books');
    }
};

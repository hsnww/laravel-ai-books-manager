<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تحسين محركات البحث لموقع الكتاب:
 * - books.slug: معرّف الكتاب المقروء في الرابط (/books/كليلة-ودمنة/...) بدل book3175_2026...
 * - seo_metas: قيم يدوية تتجاوز ما يُولَّد تلقائيًا (العنوان، الوصف، الكلمات المفتاحية، منع الفهرسة)
 *   لصفحة محددة: كتاب + لغة + نوع الصفحة + مفتاحها (رقم الفصل أو المقال).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->string('slug', 191)->nullable()->unique()->after('book_identify')->comment('معرف الكتاب في الرابط');
        });

        Schema::create('seo_metas', function (Blueprint $table) {
            $table->id();
            $table->integer('book_id');
            $table->string('language', 50)->comment('لغة المحتوى: Arabic, English...');
            $table->string('page', 30)->comment('book, chapter, summaries, summary, key_points, key_point, articles, article');
            $table->string('page_key', 50)->default('')->comment('رقم الفصل أو معرف المقال، فارغ لصفحات الفهرس');
            $table->string('title', 255)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('keywords', 500)->nullable();
            $table->boolean('noindex')->default(false);
            $table->timestamps();

            $table->unique(['book_id', 'language', 'page', 'page_key'], 'seo_metas_page_unique');
            $table->foreign('book_id')->references('id')->on('books')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_metas');

        Schema::table('books', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};

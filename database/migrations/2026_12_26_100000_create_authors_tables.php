<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المؤلفون والمترجمون: كيان مستقل بنبذة وتواريخ وجنسية ولغة، وأسماء ونبذة بكل لغات كتبه.
 * اسم المؤلف في books_info.author يبقى كما هو نصًا للعرض. جداول جديدة فقط: لا يمس جدولًا قائمًا.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authors', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('wikidata_qid', 20)->nullable()->unique();
            $table->json('names');                       // {"Arabic": "ابن خلدون", "English": "Ibn Khaldun", ...}
            $table->json('bio')->nullable();             // {"Arabic": "...", "English": "...", ...}
            $table->json('nationality')->nullable();     // {"Arabic": "تونسي", "English": "Tunisian", ...}
            $table->smallInteger('birth_year')->nullable();   // ميلادي؛ سالب = قبل الميلاد
            $table->smallInteger('death_year')->nullable();
            $table->smallInteger('birth_year_hijri')->nullable();
            $table->smallInteger('death_year_hijri')->nullable();
            $table->string('language', 30)->nullable();  // لغة الكتابة الأساسية (Arabic, English...)
            $table->timestamps();
        });

        // كتاب واحد قد يكون له أكثر من مؤلف ومترجم؛ والشخص نفسه قد يكون مؤلف الكتاب ومترجمه
        Schema::create('book_author', function (Blueprint $table) {
            $table->integer('book_id');
            $table->foreignId('author_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('author'); // author | translator
            $table->unsignedTinyInteger('position')->default(0);
            $table->primary(['book_id', 'author_id', 'role']);
            $table->index('author_id');
        });

        // ما اقترحه الذكاء الاصطناعي وWikidata لمؤلفي الكتاب، ينتظر اعتماد المدير
        Schema::create('author_suggestions', function (Blueprint $table) {
            $table->integer('book_id')->primary();
            $table->json('people');
            $table->string('provider', 30)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('author_suggestions');
        Schema::dropIfExists('book_author');
        Schema::dropIfExists('authors');
    }
};

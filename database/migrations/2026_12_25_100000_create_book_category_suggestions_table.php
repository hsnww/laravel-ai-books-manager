<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تصنيفات يقترحها الذكاء الاصطناعي للكتاب، تنتظر مراجعة المدير قبل أن تُحفظ في book_category.
 * جدول جديد فقط: لا يمس جدولًا قائمًا.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_category_suggestions', function (Blueprint $table) {
            $table->integer('book_id')->primary();
            $table->json('category_ids');          // [] = لم يناسبه تصنيف
            $table->string('provider', 30)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_category_suggestions');
    }
};

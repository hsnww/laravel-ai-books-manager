<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * لغة الكتاب الأصلية (رمز ISO 639-1 مثل ru أو zh): تختلف عن book_language (لغة النص المرفوع)
 * في الكتب المترجمة. فارغة = لغة النص المرفوع نفسها. إضافة فقط، بلا تعديل بيانات.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->string('original_language', 10)->nullable()->after('book_language');
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn('original_language');
        });
    }
};

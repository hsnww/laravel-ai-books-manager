<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * فهرس مركّب (book_id, target_language) لجداول المخرجات: "لغات الكتاب" تُسأل عشرات المرات
 * في الرئيسية والمكتبة، وبفهرس book_id وحده تقرأ كل صفوف الكتاب (بنصوصها الطويلة).
 * إضافة فقط: لا يتغير شيء في البيانات.
 */
return new class extends Migration
{
    private const TABLES = ['summarized_texts', 'translated_texts', 'enhanced_texts', 'formatting_improved_texts'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasIndex($table, "idx_{$table}_book_language")) {
                Schema::table($table, fn (Blueprint $t) => $t->index(['book_id', 'target_language'], "idx_{$table}_book_language"));
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasIndex($table, "idx_{$table}_book_language")) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex("idx_{$table}_book_language"));
            }
        }
    }
};

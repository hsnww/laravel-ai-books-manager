<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * (إضافي فقط)
 * - أجزاء الكتاب الواحد: كل جزء كتاب مستقل، يربطها book_series، ورقم الجزء volume_number.
 * - الكتب المثبتة من الإدارة أعلى الرئيسية والمكتبة لكل الزوار: featured_at (الأحدث تثبيتًا أولًا).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('book_series')) {
            Schema::create('book_series', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->timestamps();
            });
        }
        Schema::table('books', function (Blueprint $table) {
            if (! Schema::hasColumn('books', 'series_id')) {
                $table->unsignedBigInteger('series_id')->nullable()->index();
                $table->unsignedSmallInteger('volume_number')->nullable();
            }
            if (! Schema::hasColumn('books', 'featured_at')) {
                $table->timestamp('featured_at')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('books', fn (Blueprint $table) => $table->dropColumn(['series_id', 'volume_number', 'featured_at']));
        Schema::dropIfExists('book_series');
    }
};

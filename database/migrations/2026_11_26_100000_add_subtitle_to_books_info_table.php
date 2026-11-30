<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * عنوان فرعي (نص وصفي تحت العنوان) لكل لغة، مثل:
 * "كيف تجني المال من يوتيوب" + "اكسب نقوداً، وسوّق لنفسك، ..."
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books_info', function (Blueprint $table) {
            $table->string('subtitle', 500)->nullable()->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('books_info', function (Blueprint $table) {
            $table->dropColumn('subtitle');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * روابط المؤلفين القديمة: حين يتغير رابط مؤلف (أو يُدمج في غيره) يُحوَّل رابطه القديم إلى الجديد (301)،
 * فلا تنكسر روابط فهرستها محركات البحث أو شاركها الزوار. جدول جديد فقط.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('author_slug_redirects', function (Blueprint $table) {
            $table->string('slug', 120)->primary();
            $table->foreignId('author_id')->constrained('authors')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('author_slug_redirects');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * محرك القراءة المعتمد لكل جزء، ونسخة نصية مستقلة لكل محرك قرأه (للمقارنة والاعتماد).
 * input_tokens/output_tokens تصبح مجموع ما استُهلك عبر كل القراءات.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('book_parts', function (Blueprint $table) {
            $table->string('engine', 20)->nullable()->after('status');   // المحرك الذي نُسخ نصه إلى extracted_texts
            $table->json('versions')->nullable()->after('text_path');    // {engine: {path, model, input_tokens, output_tokens, read_at}}
        });
    }

    public function down(): void
    {
        Schema::table('book_parts', function (Blueprint $table) {
            $table->dropColumn(['engine', 'versions']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('summarized_texts', function (Blueprint $table) {
            $table->integer('id')->primary()->autoIncrement();
            $table->integer('book_id')->comment('معرف الكتاب');
            $table->string('original_file')->comment('اسم الملف الأصلي');
            $table->string('title', 500)->default('')->comment('عنوان النص الملخص');
            $table->longText('summarized_text')->comment('النص الملخص');
            $table->string('target_language', 50)->comment('لغة النص الملخص');
            $table->string('summary_length', 50)->default('medium')->comment('طول الملخص (short/medium/long)');
            $table->timestamp('processing_date')->nullable()->useCurrent();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            
            // Indexes
            $table->index('book_id', 'idx_book_id');
            $table->index('original_file', 'idx_original_file');
            $table->index('target_language', 'idx_target_language');
            $table->index('processing_date', 'idx_processing_date');
            $table->index('updated_at', 'idx_summarized_texts_updated_at');
            $table->index('title', 'idx_title');
            
            // Foreign key constraint
            $table->foreign('book_id')->references('id')->on('books')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('summarized_texts');
    }
};

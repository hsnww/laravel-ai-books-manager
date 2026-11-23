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
        Schema::create('books_info', function (Blueprint $table) {
            $table->integer('id')->primary()->autoIncrement();
            $table->integer('book_id')->comment('معرف الكتاب من جدول books');
            $table->string('title', 500)->comment('عنوان الكتاب');
            $table->string('author', 500)->comment('اسم المؤلف');
            $table->text('book_summary')->nullable()->comment('نبذة عن الكتاب');
            $table->string('language', 50)->comment('لغة النبذة');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            
            // Indexes
            $table->index('book_id', 'idx_book_id');
            $table->index('title', 'idx_title');
            $table->index('author', 'idx_author');
            $table->index('language', 'idx_language');
            $table->index('created_at', 'idx_created_at');
            $table->index('updated_at', 'idx_books_info_updated_at');
            $table->index(['book_id', 'language'], 'idx_books_info_book_language');
            
            // Foreign key constraint
            $table->foreign('book_id')->references('id')->on('books')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('books_info');
    }
};

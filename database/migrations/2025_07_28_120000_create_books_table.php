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
        Schema::create('books', function (Blueprint $table) {
            $table->integer('id')->primary()->autoIncrement();
            $table->string('book_identify')->comment('معرف الكتاب الفريد من النظام');
            $table->integer('user_id')->nullable();
            $table->string('book_language', 50)->default('arabic')->comment('لغة الكتاب الأصلية');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            
            // Indexes
            $table->index('created_at', 'idx_books_created_at');
            $table->index('updated_at', 'idx_books_updated_at');
            $table->index('user_id', 'idx_books_user_id');
            $table->index('book_identify', 'idx_book_identify');
            $table->index('book_language', 'idx_book_language');
            
            // Foreign key constraint - will be added after users table is fixed
            // $table->foreign('user_id', 'fk_books_user')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('books');
    }
};

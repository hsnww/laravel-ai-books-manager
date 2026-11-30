<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تصنيفات الكتب (للتصفية في المكتبة) وتثبيت الكتب لكل مستخدم (وصول سريع لكتبه المتكررة).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->json('names');                 // {"ar": "اقتصاد", "en": "Economics", ...}
            $table->string('icon', 40)->nullable(); // أيقونة Font Awesome
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        // كتاب واحد قد ينتمي لأكثر من تصنيف (رواية تاريخية: أدب + تاريخ)
        Schema::create('book_category', function (Blueprint $table) {
            $table->unsignedInteger('book_id');
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->primary(['book_id', 'category_id']);
            $table->index('category_id');
        });

        Schema::create('book_pins', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('book_id');
            $table->timestamp('created_at')->nullable();
            $table->primary(['user_id', 'book_id']);
        });

        $now = now();
        $defaults = [
            ['economics', 'اقتصاد', 'Economics', 'fa-chart-line'],
            ['politics', 'سياسة', 'Politics', 'fa-landmark'],
            ['literature', 'أدب', 'Literature', 'fa-feather-alt'],
            ['history', 'تاريخ', 'History', 'fa-scroll'],
            ['management', 'إدارة', 'Management', 'fa-briefcase'],
            ['technology', 'تكنولوجيا', 'Technology', 'fa-microchip'],
            ['stories', 'قصص', 'Stories', 'fa-book-reader'],
            ['medicine', 'طب', 'Medicine', 'fa-heartbeat'],
            ['science', 'علوم', 'Science', 'fa-flask'],
        ];
        foreach ($defaults as $i => [$slug, $ar, $en, $icon]) {
            DB::table('categories')->insert([
                'slug' => $slug, 'names' => json_encode(['ar' => $ar, 'en' => $en], JSON_UNESCAPED_UNICODE),
                'icon' => $icon, 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('book_pins');
        Schema::dropIfExists('book_category');
        Schema::dropIfExists('categories');
    }
};

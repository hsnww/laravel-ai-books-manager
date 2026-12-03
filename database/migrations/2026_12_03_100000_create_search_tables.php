<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * البحث في محتوى الكتب:
 *  - search_chunks: قطع نصية (نحو 1500 حرف) من كل محتوى الكتاب، مع نسخة مطبّعة عليها فهرس FULLTEXT (ngram).
 *  - search_logs: سجل البحث للرقابة على الإساءة ومعرفة ما يبحث عنه القراء.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_chunks', function (Blueprint $table) {
            $table->id();
            $table->integer('book_id')->index();
            $table->string('kind', 20)->comment('original|enhanced|translated|summary|key_points|article|reading_guide|glossary|info');
            $table->unsignedBigInteger('source_id')->nullable()->comment('الصف المصدر (null للنص الأصلي من الملفات)');
            $table->string('file')->nullable()->comment('ملف الفصل (original_file)');
            $table->unsignedSmallInteger('chapter')->nullable();
            $table->string('language', 50);
            $table->unsignedSmallInteger('position')->default(0)->comment('ترتيب القطعة داخل مصدرها');
            $table->string('title', 500)->default('');
            $table->boolean('full_text')->default(false)->comment('نص كامل يخضع لحقوق النشر (أصلي/محسّن/مترجم)');
            $table->boolean('hidden')->default(false)->comment('فصل مخفي (hidden_chapters)');
            $table->text('text');
            $table->text('norm');

            $table->index(['book_id', 'kind', 'language']);
        });

        if (DB::getDriverName() === 'mysql') {
            // ngram يطابق أجزاء الكلمات ("كتاب" في "بالكتاب") بلا تجذيع، لكل اللغات.
            // قائمة كلمات التوقف الافتراضية (الإنجليزية، وفيها "a" و"i") تُسقط مع ngram كل مقطع
            // يحويها، فتتعطل الإنجليزية؛ لذلك تُعطَّل عند إنشاء الفهرس (يُحفظ الإعداد مع الفهرس).
            // تنبيه: أي إعادة بناء للفهرس لاحقًا يجب أن تُعطّلها بالطريقة نفسها.
            DB::statement('SET SESSION innodb_ft_enable_stopword = 0');
            DB::statement('ALTER TABLE search_chunks ADD FULLTEXT search_chunks_norm_ft (norm) WITH PARSER ngram');
            DB::statement('SET SESSION innodb_ft_enable_stopword = 1');
        }

        Schema::create('search_logs', function (Blueprint $table) {
            $table->id();
            $table->string('query', 200);
            $table->string('scope', 20);
            $table->string('scope_key', 120)->nullable()->comment('slug التصنيف أو الكتاب');
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->char('ip_hash', 64)->index()->comment('HMAC للـ IP، لا الـ IP نفسه');
            $table->unsignedInteger('results')->default(0);
            $table->unsignedInteger('ms')->default(0);
            $table->boolean('cached')->default(false);
            $table->string('rejected', 30)->nullable()->comment('سبب الرفض: invalid | repeated | captcha');
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_logs');
        Schema::dropIfExists('search_chunks');
    }
};

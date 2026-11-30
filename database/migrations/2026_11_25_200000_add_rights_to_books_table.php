<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * حالة حقوق الكتاب: تحدد ما يُنشر منه للعامة.
 *   protected     (الافتراضي) النص الكامل والترجمات لمن يدير الكتب فقط؛ المنشور: الملخصات والنقاط والمقالات والمعلومات
 *   public_domain ملك عام: النص منشور (عدا الفصول المخفية، كمقدمة محقق حديث)
 *   licensed      بإذن صاحب الحقوق: النص منشور، ووثيقة الإذن في rights_note
 * مدة الحماية: 50 سنة بعد وفاة آخر صاحب حق للكتب العربية، و70 لغيرها (Book::protectedUntil).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->string('rights_status', 20)->default('protected')->after('book_language');
            $table->smallInteger('rights_death_year')->nullable()->after('rights_status')
                ->comment('سنة وفاة آخر صاحب حق في هذه الطبعة: المؤلف أو المترجم أو المحقق');
            $table->string('publisher')->nullable()->after('rights_death_year');
            $table->smallInteger('publication_year')->nullable()->after('publisher');
            $table->string('purchase_url', 500)->nullable()->after('publication_year');
            $table->text('rights_note')->nullable()->after('purchase_url')->comment('مصدر الطبعة أو وثيقة الإذن');
            $table->json('hidden_chapters')->nullable()->after('rights_note')->comment('فصول لا يُنشر نصها حتى في الملك العام');
            $table->unsignedBigInteger('rights_confirmed_by')->nullable()->after('hidden_chapters');
            $table->timestamp('rights_confirmed_at')->nullable()->after('rights_confirmed_by');
        });

        // تصنيف الكتب الموجودة (يُتجاهل ما ليس في قاعدة البيانات)
        $classify = [
            // محمية: الملخصات والنقاط والمقالات فقط
            'book2548_20250805158721' => ['rights_status' => 'protected', 'rights_note' => 'كتاب حديث: النص محمي إلا بإذن المؤلف.'],
            'book3175_20261122125117' => ['rights_status' => 'protected', 'publisher' => 'الهيئة المصرية العامة للكتاب', 'publication_year' => 1999,
                'rights_note' => 'طبعة 1999 بتقديم د. عبد العظيم رمضان (محمية).'],
            // ترجمة Lionel Giles (ت 1958): لغير العربية 70 سنة، فمحمية حتى نهاية 2028
            'book3785_20261123193754' => ['rights_status' => 'protected', 'rights_death_year' => 1958, 'publication_year' => 1910,
                'rights_note' => 'ترجمة Lionel Giles (ت 1958): محمية بقاعدة 70 سنة حتى نهاية 2028.'],
            // ملك عام
            'book3117_20261123100930' => ['rights_status' => 'public_domain', 'rights_death_year' => 759,
                'rights_note' => 'ترجمة ابن المقفع (ت 759م). تحقق أن الطبعة ليست محققة حديثًا قبل النشر.'],
            'book3004_20261123192326' => ['rights_status' => 'public_domain', 'rights_death_year' => 1956,
                'rights_note' => 'أحمد شوقي (ت 1932)، ومقدمة محمد حسين هيكل (ت 1956): مضت 50 سنة.'],
            'book7575_20261123123425' => ['rights_status' => 'public_domain', 'rights_death_year' => 1406, 'hidden_chapters' => json_encode([2, 3]),
                'rights_note' => 'متن ابن خلدون (ت 1406) ملك عام. تحقيق د. علي عبد الواحد وافي (ت 1991) محمي: الفصلان 2 و3 من عمل المحقق مخفيان.'],
        ];

        foreach ($classify as $identify => $values) {
            DB::table('books')->where('book_identify', $identify)->update($values + ['rights_confirmed_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn(['rights_status', 'rights_death_year', 'publisher', 'publication_year', 'purchase_url',
                'rights_note', 'hidden_chapters', 'rights_confirmed_by', 'rights_confirmed_at']);
        });
    }
};

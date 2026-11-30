<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * مخرجات جديدة للمعالج الذكي:
 *   x_thread      سلسلة تغريدات لمنصة X (أداة تسويق، لا تُنشر في الموقع)
 *   reading_guide دليل قراءة وأسئلة نقاش (صفحة في موقع الكتاب)
 *   audience      لمن هذا الكتاب؟ (في واجهة الكتاب)
 *   glossary      مصطلحات الكتاب (صفحة في موقع الكتاب)
 * وسجل المعالجة يقبل أي نوع (كان enum لا يعرف حتى blog_article فيُسجَّل خطأً "enhance").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_extras', function (Blueprint $table) {
            $table->id();
            $table->integer('book_id');
            $table->string('original_file')->comment('ملف الفصل، أو merged_files_... للكتاب كاملًا');
            $table->string('language', 50);
            $table->string('type', 30)->comment('x_thread | reading_guide | audience | glossary');
            $table->string('title', 500)->default('');
            $table->longText('content');
            $table->json('data')->nullable()->comment('x_thread: {"tweets": [...]}');
            $table->timestamps();

            $table->unique(['book_id', 'original_file', 'language', 'type'], 'book_extras_unique');
            $table->index(['book_id', 'type', 'language']);
            $table->foreign('book_id')->references('id')->on('books')->cascadeOnDelete();
        });

        Schema::table('processing_history', function (Blueprint $table) {
            $table->string('processing_type', 50)->change();
        });

        $now = now();
        foreach ($this->prompts() as [$type, $language, $name, $text]) {
            $exists = DB::table('ai_prompts')->where('prompt_type', $type)->where('language', $language)->exists();
            if (! $exists) {
                DB::table('ai_prompts')->insert([
                    'name' => $name, 'language' => $language, 'prompt_type' => $type, 'prompt_text' => $text,
                    'description' => 'متوافق مع حقوق المؤلف: {copyright_rules} حسب حالة الكتاب',
                    'is_active' => true, 'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('ai_prompts')->whereIn('prompt_type', ['x_thread', 'reading_guide', 'audience', 'glossary'])->delete();
        Schema::dropIfExists('book_extras');
    }

    /** @return array<int, array{0: string, 1: string, 2: string, 3: string}> */
    private function prompts(): array
    {
        return [
            ['x_thread', 'arabic', 'سلسلة تغريدات لمنصة X', <<<'TXT'
أنت مسؤول المحتوى في حساب مكتبة ثقافية على منصة X. اكتب سلسلة تغريدات باللغة {language} تعرض أفكارًا من كتاب «{book_title}» للمؤلف {book_author} اعتمادًا على النص التالي، لتشويق القراء لقراءة الملخص في موقع المكتبة ومتابعة الحساب.

التعليمات:
- من 5 إلى 8 تغريدات، كل تغريدة أقل من 250 حرفًا.
- التغريدة الأولى خطّاف: سؤال أو فكرة لافتة من الكتاب، بلا مبالغة ولا ادعاء غير صحيح.
- تغريدات الوسط: فكرة واحدة لكل تغريدة، بأسلوب حيوي قريب من القارئ.
- التغريدة الأخيرة: دعوة لقراءة الملخص كاملًا في الموقع، وتنتهي بالرمز {link} كما هو (سيُستبدل برابط الصفحة). {x_handle_line}
- وسم أو وسمان فقط في السلسلة كلها، مناسبان لموضوع الكتاب.
- اقتباس قصير واحد كحد أقصى في السلسلة كلها.
- لا رموز تعبيرية كثيرة؛ واحد أو اثنان في السلسلة على الأكثر.

{copyright_rules}

التنسيق المطلوب (كل تغريدة تبدأ برقمها):
العنوان: [عنوان قصير يصف السلسلة]
1/ن [نص التغريدة الأولى]
2/ن [نص التغريدة الثانية]
... وهكذا، حيث ن عدد التغريدات

النص:
{text}
TXT],
            ['x_thread', 'english', 'X thread', <<<'TXT'
You run the content of a cultural library's account on X. Write a thread in {language} presenting ideas from the book "{book_title}" by {book_author}, based on the text below, to make readers want to read the summary on the library's website and follow the account.

Instructions:
- 5 to 8 posts, each under 250 characters.
- Post 1 is a hook: a question or a striking idea from the book, without exaggeration or false claims.
- Middle posts: one idea per post, in a lively, reader-friendly tone.
- Last post: an invitation to read the full summary on the website, ending with the token {link} exactly as written (it will be replaced by the page link). {x_handle_line}
- One or two hashtags in the whole thread, relevant to the book's subject.
- At most one short quotation in the whole thread.
- One or two emojis at most in the whole thread.

{copyright_rules}

Required format (each post starts with its number):
Title: [A short title describing the thread]
1/n [First post]
2/n [Second post]
... and so on, where n is the number of posts

Text:
{text}
TXT],
            ['reading_guide', 'arabic', 'دليل القراءة وأسئلة النقاش', <<<'TXT'
أنت معلم ومنسق نوادي قراءة. اكتب دليل قراءة باللغة {language} لكتاب «{book_title}» للمؤلف {book_author} اعتمادًا على النص التالي، يساعد القراء ونوادي القراءة والمعلمين على مناقشته.

المطلوب:
1. تمهيد قصير (50 إلى 80 كلمة) عن موضوع الكتاب وما يثيره من أسئلة.
2. من 8 إلى 10 أسئلة نقاش مفتوحة تتدرج من الفهم إلى التحليل إلى الرأي الشخصي، لا أسئلة إجابتها نعم أو لا.
3. نشاطان أو ثلاثة أنشطة مقترحة بعد القراءة (كتابة، بحث، مقارنة بكتاب أو حدث).

{copyright_rules}

التنسيق المطلوب:
العنوان: [عنوان الدليل]
[التمهيد]

## أسئلة للنقاش
1. [السؤال]
...

## أنشطة مقترحة
- [النشاط]

النص:
{text}
TXT],
            ['reading_guide', 'english', 'Reading guide and discussion questions', <<<'TXT'
You are a teacher and book club organiser. Write a reading guide in {language} for the book "{book_title}" by {book_author}, based on the text below, to help readers, book clubs and teachers discuss it.

Required:
1. A short introduction (50 to 80 words) on the book's subject and the questions it raises.
2. 8 to 10 open discussion questions, moving from understanding to analysis to personal opinion; no yes/no questions.
3. Two or three suggested activities after reading (writing, research, comparison with another book or event).

{copyright_rules}

Required format:
Title: [Guide title]
[Introduction]

## Discussion questions
1. [Question]
...

## Suggested activities
- [Activity]

Text:
{text}
TXT],
            ['audience', 'arabic', 'لمن هذا الكتاب؟', <<<'TXT'
اكتب باللغة {language} فقرة «لمن هذا الكتاب؟» عن كتاب «{book_title}» للمؤلف {book_author} اعتمادًا على النص التالي، تساعد الزائر على قرار قراءته.

المطلوب (من 80 إلى 140 كلمة):
- القارئ الذي سيستفيد منه أكثر (اهتماماته، تخصصه، مرحلته).
- ما سيكسبه من قراءته.
- ما يحتاجه من معرفة مسبقة، إن احتاج.
- بصدق: من قد لا يجد فيه ما يبحث عنه.

{copyright_rules}

التنسيق المطلوب:
العنوان: لمن هذا الكتاب؟
[الفقرة]

النص:
{text}
TXT],
            ['audience', 'english', 'Who is this book for?', <<<'TXT'
Write in {language} a "Who is this book for?" paragraph about the book "{book_title}" by {book_author}, based on the text below, to help visitors decide whether to read it.

Required (80 to 140 words):
- The reader who will benefit most (interests, field, stage).
- What they will gain from reading it.
- Any prior knowledge it needs.
- Honestly: who may not find what they are looking for.

{copyright_rules}

Required format:
Title: Who is this book for?
[The paragraph]

Text:
{text}
TXT],
            ['glossary', 'arabic', 'مصطلحات الكتاب', <<<'TXT'
استخرج باللغة {language} مسردًا لأهم المصطلحات والأعلام والمفاهيم الواردة في النص التالي من كتاب «{book_title}»، يساعد القارئ غير المتخصص على فهمه.

التعليمات:
- من 10 إلى 25 مدخلًا، مرتبة ترتيبًا هجائيًا.
- لكل مدخل شرح بصياغتك في جملة أو جملتين، بحسب معناه في سياق الكتاب.
- ركّز على ما قد يصعب على القارئ المعاصر: مصطلحات تراثية، أعلام، أماكن، مفاهيم تخصصية.

{copyright_rules}

التنسيق المطلوب:
العنوان: مصطلحات [موضوع النص]
- **[المصطلح]**: [الشرح]
- **[المصطلح]**: [الشرح]

النص:
{text}
TXT],
            ['glossary', 'english', 'Book glossary', <<<'TXT'
Build in {language} a glossary of the key terms, names and concepts in the following text from the book "{book_title}", to help a non-specialist reader understand it.

Instructions:
- 10 to 25 entries, in alphabetical order.
- Each entry explained in your own words in one or two sentences, with its meaning in the context of the book.
- Focus on what a modern reader may find hard: historical terms, people, places, specialised concepts.

{copyright_rules}

Required format:
Title: Glossary of [subject of the text]
- **[Term]**: [Explanation]
- **[Term]**: [Explanation]

Text:
{text}
TXT],
        ];
    }
};

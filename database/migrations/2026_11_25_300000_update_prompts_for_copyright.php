<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * توجيهات ما يُنشر للعامة (التلخيص، النقاط، المقال، معلومات الكتاب) بما يناسب حقوق المؤلف:
 * عمل مستقل يعرض الكتاب ولا يغني عنه. {copyright_rules} يملؤه التطبيق حسب حالة الكتاب (CopyrightRules).
 *
 * النسخة السابقة لكل توجيه تبقى في الجدول معطّلة باسم "(قبل 2026-11)" للمقارنة أو الاسترجاع.
 * تنسيق المخرجات (العنوان: / الملخص: / النقاط: ...) لم يتغير لأن التطبيق يحلله.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->prompts() as [$type, $language, $name, $text]) {
            $current = DB::table('ai_prompts')
                ->where('prompt_type', $type)->where('language', $language)->where('is_active', true)
                ->orderByDesc('is_default')->orderBy('id')->first();

            if ($current) {
                // أرشفة النسخة الحالية (معطّلة) ثم تحديث الأصل، فيبقى رقمه وما يرتبط به
                DB::table('ai_prompts')->insert([
                    'name' => mb_substr($current->name . ' (قبل 2026-11)', 0, 255),
                    'description' => 'النسخة السابقة قبل قواعد حقوق المؤلف',
                    'language' => $current->language,
                    'prompt_type' => $current->prompt_type,
                    'prompt_text' => $current->prompt_text,
                    'is_active' => false,
                    'is_default' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('ai_prompts')->where('id', $current->id)->update([
                    'name' => $name, 'prompt_text' => $text, 'updated_at' => now(),
                    'description' => 'متوافق مع حقوق المؤلف: {copyright_rules} حسب حالة الكتاب',
                ]);
            } else {
                DB::table('ai_prompts')->insert([
                    'name' => $name, 'language' => $language, 'prompt_type' => $type, 'prompt_text' => $text,
                    'description' => 'متوافق مع حقوق المؤلف: {copyright_rules} حسب حالة الكتاب',
                    'is_active' => true, 'is_default' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach ($this->prompts() as [$type, $language]) {
            $archived = DB::table('ai_prompts')->where('prompt_type', $type)->where('language', $language)
                ->where('name', 'like', '%(قبل 2026-11)')->orderByDesc('id')->first();
            if ($archived) {
                DB::table('ai_prompts')->where('prompt_type', $type)->where('language', $language)->where('is_active', true)
                    ->update(['prompt_text' => $archived->prompt_text, 'name' => str_replace(' (قبل 2026-11)', '', $archived->name)]);
                DB::table('ai_prompts')->where('id', $archived->id)->delete();
            }
        }
    }

    /** @return array<int, array{0: string, 1: string, 2: string, 3: string}> */
    private function prompts(): array
    {
        return [
            ['summarize', 'arabic', 'تلخيص النص العربي', <<<'TXT'
أنت محرر ثقافي يكتب ملخصات تعرّف القارئ بالكتب. مهمتك كتابة ملخص للنص التالي باللغة {language}.

تعليمات التلخيص:
- اكتب ملخصًا بنحو 10% من طول النص، بين 80 و350 كلمة.
- اعرض الفكرة الرئيسية وحجة المؤلف وما يميز هذا الجزء، دون سرد التفاصيل والأمثلة.
- حافظ على التسلسل المنطقي للأفكار.
- أنشئ عنوانًا مناسبًا يعبّر عن موضوع النص.
- لا تضف عبارات مثل "هذا ملخص" أو "سأقوم بتلخيص".

{copyright_rules}

التنسيق المطلوب:
العنوان: [عنوان الملخص]
الملخص: [نص الملخص]

النص المراد تلخيصه:
{text}
TXT],
            ['summarize', 'english', 'Summarize English Text', <<<'TXT'
You are a literary editor who writes summaries that introduce readers to books. Summarize the following text in {language}.

Summarization instructions:
- About 10% of the text's length, between 80 and 350 words.
- Present the main idea, the author's argument and what is distinctive in this part, without retelling details and examples.
- Keep the logical order of ideas.
- Create a title that reflects the subject of the text.
- Don't add phrases like "This is a summary" or "I will summarize".

{copyright_rules}

Required format:
Title: [Summary title]
Summary: [Summary text]

Text to summarize:
{text}
TXT],
            ['improve_format', 'arabic', 'تلخيص النص التالي على هيئة نقاط', <<<'TXT'
استخرج أهم أفكار النص التالي على هيئة نقاط واضحة باللغة {language}.

التعليمات:
- من 5 إلى 8 نقاط فقط، تغطي الأفكار الرئيسية لا التفاصيل.
- كل نقطة جملة واحدة واضحة بصياغتك المستقلة.
- رتّب النقاط بحسب تسلسل الأفكار في النص.

{copyright_rules}

قم بإخراج التلخيص بالشكل التالي:
العنوان: [عنوان مختصر]
النقاط:
• [النقطة الأولى]
• [النقطة الثانية]
• [النقطة الثالثة]
... وهكذا

النص:
{text}
TXT],
            ['improve_format', 'english', 'summarize text in bullet points', <<<'TXT'
Extract the key ideas of the following text as clear bullet points in {language}.

Instructions:
- 5 to 8 points only, covering the main ideas, not the details.
- Each point is one clear sentence in your own words.
- Order the points as the ideas appear in the text.

{copyright_rules}

Output the summary in the following format:
Title: [Brief title]
Points:
• [First point]
• [Second point]
• [Third point]
... and so on

Text:
{text}
TXT],
            ['extract_info', 'arabic', 'استخراج معلومات الكتاب العربي', <<<'TXT'
أنت متخصص في التعريف بالكتب. اكتب معلومات الكتاب من النص التالي باللغة {language}.

المعلومات المطلوبة:
- عنوان الكتاب
- اسم المؤلف
- تعريف بالكتاب بصياغتك في نحو 100 كلمة: موضوعه، وما يقدمه للقارئ. لا تنسخ نص التعريف المطبوع على الغلاف أو مقدمة الناشر.

تعليمات الاستخراج:
- إذا لم تجد معلومة، اكتب "غير محدد".
- لا تستخدم أي مفردات تشير لنوع المعلومة (مثل "العنوان:" أو "المؤلف:").
- اكتب العنوان في السطر الأول، ثم المؤلف في السطر الثاني، ثم التعريف في السطر الثالث.

{copyright_rules}

النص المراد استخراج المعلومات منه:
{text}

التنسيق المطلوب:
[عنوان الكتاب]
[اسم المؤلف]
[تعريف بالكتاب]
TXT],
            ['extract_info', 'english', 'Extract book information', <<<'TXT'
You are a specialist in introducing books. Write the book information from the following text in {language}.

Required information:
- Book title
- Author name
- A description of the book in your own words, about 100 words: its subject and what it offers the reader. Do not copy the cover blurb or the publisher's introduction.

Instructions:
- If you don't find information, write "Not specified" or its equivalent in {language}.

{copyright_rules}

Text to extract information from:
{text}

Required Format:
Title: [Book Title]
Author: [Author Name]
Summary: [Book description]
TXT],
            ['blog_article', 'arabic', 'كتابة مقال مراجعة للمدونة', <<<'TXT'
أنت كاتب مراجعات كتب لمدونة ثقافية. اكتب مقال مراجعة وتحليل باللغة {language} عن كتاب «{book_title}» للمؤلف {book_author}، اعتمادًا على النص التالي.

طبيعة المقال:
- مراجعة تعرّف القارئ بالكتاب وتدعوه لقراءته، لا تلخيص يغني عنه.
- لا تمر على الفصول فصلًا فصلًا؛ ركّز على 3 أو 4 أفكار محورية.
- الطول: من 800 إلى 1200 كلمة.

هيكل المقال:
1. عنوان جذاب يعكس جوهر الكتاب (في السطر الأول وحده، بلا كلمة "العنوان").
2. مقدمة تشد القارئ: لماذا يهم هذا الكتاب اليوم.
3. الأفكار المحورية: 3 أو 4 أفكار، لكل منها عنوان فرعي، مع شرح حجة المؤلف بأسلوبك.
4. السياق: موقع الكتاب في مجاله أو عصره، إن كان ذلك واضحًا من النص.
5. تقييم متوازن: نقاط القوة، وما قد يُؤخذ على الكتاب.
6. لمن هذا الكتاب: القارئ الذي سيستفيد منه أكثر.
7. خاتمة تدعو لقراءة الكتاب كاملًا.

الأسلوب:
- لغة فصيحة واضحة، وفقرات قصيرة لا تزيد عن 150 كلمة.
- عناوين فرعية طبيعية تتضمن كلمات يبحث بها القراء.
- تجاهل الفهارس وقوائم المراجع وصفحات الغلاف.

{copyright_rules}

في السطر الأخير وحده اكتب: الكلمات المفتاحية: [5 إلى 8 كلمات أو عبارات يبحث بها القراء عن هذا الكتاب، مفصولة بفواصل]

النص:
{text}
TXT],
            ['blog_article', 'english', 'Professional Blog Article Writing', <<<'TXT'
You write book reviews for a cultural blog. Write a review-and-analysis article in {language} about the book "{book_title}" by {book_author}, based on the text below.

Nature of the article:
- A review that introduces the book and invites people to read it, not a summary that replaces it.
- Do not go through the chapters one by one; focus on 3 or 4 central ideas.
- Length: 800 to 1200 words.

Structure:
1. A compelling title that captures the essence of the book (alone on the first line, without the word "Title").
2. An engaging introduction: why this book matters today.
3. Central ideas: 3 or 4, each with a subheading, explaining the author's argument in your own words.
4. Context: the book's place in its field or era, where the text makes this clear.
5. A balanced evaluation: strengths, and possible criticisms.
6. Who this book is for.
7. A conclusion inviting readers to read the whole book.

Style:
- Clear, professional language; paragraphs of no more than 150 words.
- Natural subheadings that include words readers search for.
- Ignore indexes, reference lists and front matter.

{copyright_rules}

On the last line alone, write: Keywords: [5 to 8 words or phrases readers would search for this book, comma-separated]

Text:
{text}
TXT],
        ];
    }
};

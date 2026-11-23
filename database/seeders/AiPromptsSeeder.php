<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\AiPrompt;

class AiPromptsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $prompts = [
            // ID 1 - البرومبتات العربية
            [
                'name' => 'تحسين النص العربي',
                'description' => 'تحسين النص العربي (لغة + تنسيق)',
                'language' => 'arabic',
                'prompt_type' => 'enhance',
                'prompt_text' => 'أنت محرر نصوص {language} محترف متخصص في تحسين الكتب والمحتوى العلمي. مهمتك:

تعليمات التحسين:
- حسّن جودة النص باللغة {language}
- صحح الأخطاء النحوية والإملائية
- حسن بناء الجمل والتراكيب اللغوية
- حسّن المفردات واستخدام الكلمات المناسبة
- احتفظ بالأفكار والمعنى الأصلي واجعل النص أكثر وضوحاً وسلاسة
- أنشئ عنواناً مناسباً للنص المحسن
- لا تضيف عبارات مثل "سأقوم بتحسين" أو "هذا النص المحسن"
- حافظ على ترابط الفقرات وبداياتها وإنهائها بشكل منطقي
- ليس بالضرورة ان يكون النص المحسن بنفس حجم النص الأصلي يمكن اختزال بعض الفقرات ودمجها المهم ان تحافظ على الأفكار ومعانيها كاملة 

التنسيق المطلوب:
 [عنوان النص المحسن]
[النص المحسن]

النص المراد تحسينه:
{text}',
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
            ],
            // ID 2
            [
                'name' => 'ترجمة النص العربي',
                'description' => 'توجيه لترجمة النصوص العربية',
                'language' => 'arabic',
                'prompt_type' => 'translate',
                'prompt_text' => 'أنت مترجم محترف متخصص في الترجمة. مهمتك ترجمة النص التالي:

تعليمات الترجمة:
- ترجم النص إلى اللغة {language}
- احتفظ بالمعنى الأصلي
- اجعل الترجمة طبيعية ومناسبة للغة المقصودة
- لا تترجم حرفيا ولكن بالمعنى مع المحافظة على الافكار
- أنشئ عنواناً مناسباً للنص المترجم
- لا تضيف عبارات مثل "سأقوم بترجمة" أو "هذه الترجمة"
- اكتب الترجمة مباشرة كنص منسق
- عند وجود جمل ناقصة او كلمات مفقودة اكملها بما يحافظ على المعنى

التنسيق المطلوب:
[عنوان النص المترجم]
[النص المترجم]

النص المراد ترجمته:
{text}',
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
            ],
            // ID 3
            [
                'name' => 'تلخيص النص العربي',
                'description' => 'توجيه لتلخيص النصوص العربية',
                'language' => 'arabic',
                'prompt_type' => 'summarize',
                'prompt_text' => 'أنت محرر محترف متخصص في التلخيص. مهمتك تلخيص النص التالي:

تعليمات التلخيص:
- أنشئ ملخصاً للنص باللغة {language}
- احتفظ بالأفكار الرئيسية والنقاط المهمة
- اختصر النص بحدود 300 الى 450 كلمة مع الحفاظ على التدفق المنطقي 
- اذا كانت النصوص المراد تلخيصها اقل من 300 كلمة فاختصرها بنسبة 50%
- أنشئ عنواناً مناسباً للملخص موافق لموضوع النص المراد تلخيصه
- لا تضيف عبارات مثل "هذا ملخص" أو "سأقوم بتلخيص"

التنسيق المطلوب:
العنوان: [عنوان الملخص]
الملخص: [النص الملخص]

النص المراد تلخيصه
{text}',
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
            ],
            // ID 4
            [
                'name' => 'summarize text in bullet points',
                'description' => 'تحسين تنسيق النص الإنجليزي فقط',
                'language' => 'english',
                'prompt_type' => 'improve_format',
                'prompt_text' => 'Please summarize the following text in the form of clear and organized bullet points. The summary should be:

1. Written in: {language}
2. Organized in numbered or bulleted points
3. Cover main and sub-ideas
4. Easy to read and understand
5. Maintain logical sequence of content

Text to summarize:

{text}

Please output the summary in the following format:
Title: [Brief summary title]
Points:
• [First point]
• [Second point]
• [Third point]
... and so on',
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
            ],
            // ID 5
            [
                'name' => 'Translate English Text',
                'description' => 'Prompt for translating English texts',
                'language' => 'english',
                'prompt_type' => 'translate',
                'prompt_text' => 'You are a professional translator. Your task is to translate the following text:

**Translation Instructions:**
- Translate the text to {language}
- Preserve the original meaning and tone
- Make the translation natural and appropriate for native speakers
- Create an appropriate title for the translated text
- Don\'t add phrases like "I will translate" or "This translation"
- Write the translation directly as formatted text

**Required Format:**
Title: [Translated Text Title]
Text: [Translated Text]

**Text to translate:**
{text}',
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
            ],
            // ID 6
            [
                'name' => 'Summarize English Text',
                'description' => 'Prompt for summarizing English texts',
                'language' => 'english',
                'prompt_type' => 'summarize',
                'prompt_text' => 'You are a professional editor specializing in summarization. Your task is to summarize the following text:

**Summarization Instructions:**
- Create a concise summary of the text in {language}
- Preserve main ideas and important points
- Significantly shorten the text while maintaining logical flow
- Create an appropriate title for the summary
- Don\'t add phrases like "This is a summary" or "I will summarize"
- Write the summary directly as formatted text

**Required Format:**
Title: [Summary Title]
Summary: [Summarized Text]

**Text to summarize:**
{text}',
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
            ],
            // ID 15
            [
                'name' => 'استخراج معلومات الكتاب العربي',
                'description' => 'توجيه لاستخراج معلومات الكتاب والمؤلف من النص العربي',
                'language' => 'arabic',
                'prompt_type' => 'extract_info',
                'prompt_text' => 'أنت متخصص في استخراج معلومات الكتب. مهمتك إنشاء معلومات الكتاب من النص التالي:

المعلومات المطلوبة:
- عنوان الكتاب
- اسم المؤلف  
- ملخص مختصر في حدود 200 كلمة

تعليمات الاستخراج:
- أنشئ جميع معلومات الكتاب باللغة {language} بما في ذلك عنوان الكتاب واسم المؤلف
- إذا لم تجد معلومة، اكتب "غير محدد" أو ما يقابلها باللغة المحددة
- اكتب المعلومات مباشرة باللغة المطلوبة
- لا تستخدم أي مفردات تشير لنوع المعلومة (مثل "العنوان:" أو "المؤلف:" أو "الملخص:")
- اكتب العنوان في السطر الأول، ثم المؤلف في السطر الثاني، ثم الملخص في السطر الثالث

النص المراد استخراج المعلومات منه:
{text}

التنسيق المطلوب:
[عنوان الكتاب]
[اسم المؤلف]
[ملخص مختصر]',
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
            ],
            // ID 17
            [
                'name' => 'Improve English Formatting',
                'description' => 'تحسين النص الإنجليزي (لغة + تنسيق)',
                'language' => 'english',
                'prompt_type' => 'enhance',
                'prompt_text' => 'You are a professional {language} text editor specializing in improving books and academic content. Your task:

**Enhancement Instructions:**
- Improve {language} text quality
- Correct grammar and spelling errors
- Improve sentence structure and linguistic constructions
- Enhance vocabulary and use appropriate words
- Preserve the original meaning and tone
- Make the text clearer and more fluent
- Create an appropriate title for the enhanced text
- Don\'t add phrases like "I will enhance" or "This enhanced text"
- Write the enhanced text directly in {language}

**Required Format:**
Title: [Enhanced Text Title]
Text: [Enhanced Text]

**Text to enhance:**
{text}',
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
            ],
            // ID 19
            [
                'name' => 'Extract book information',
                'description' => 'Extract book information',
                'language' => 'english',
                'prompt_type' => 'extract_info',
                'prompt_text' => 'You are a specialist in extracting book information. Your task is to create book information from the following text:

Required Information:
- Book title
- Author name
- Brief summary within 200 words

Extraction Instructions:
- Create all book information in {language} including book title and author name
- If you don\'t find information, write "Not specified" or its equivalent in the specified language
- Write information directly in the required language

Text to extract information from:
{text}

Required Format:
Title: [Book Title]
Author: [Author Name]
Summary: [Brief Summary]',
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
            ],
            // ID 20
            [
                'name' => 'تلخيص النص التالي على هيئة نقاط',
                'description' => 'يطلب هذا التوجيه من معالج الذكاء الاصطناعي تلخيص النص على هيئة نقاط وفق اللغة المحددة للاخراج',
                'language' => 'arabic',
                'prompt_type' => 'improve_format',
                'prompt_text' => 'قم بتلخيص النص التالي على هيئة نقاط واضحة ومنظمة. يجب أن يكون التلخيص:

1. مكتوب باللغة: {language}
2. منظم في نقاط مرقمة أو مرقمة بالرموز
3. يغطي الأفكار الرئيسية والفرعية
4. سهل القراءة والفهم
5. يحافظ على التسلسل المنطقي للمحتوى

النص المراد تلخيصه:

{text}

قم بإخراج التلخيص بالشكل التالي:
العنوان: [عنوان مختصر للتلخيص]
النقاط:
• [النقطة الأولى]
• [النقطة الثانية]
• [النقطة الثالثة]
... وهكذا',
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
            ],
            // ID 21
            [
                'name' => 'كتابة مقال احترافي للمدونة',
                'description' => 'تحويل محتوى الكتاب إلى مقال احترافي مخصص للمدونات المعرفية، يتضمن نبذة عن الكتاب والمؤلف ومقتبسات مختارة مع تحسين SEO',
                'language' => 'arabic',
                'prompt_type' => 'blog_article',
                'prompt_text' => 'أنت كاتب محترف متخصص في كتابة مقالات معرفية احترافية للمدونات. مهمتك كتابة مقال شامل ومفصل عن كتاب محدد.

**المتطلبات الأساسية:**
- **الحد الأدنى: 900 كلمة، الحد الأقصى: 2000 كلمة**
- **شمول جميع فصول الكتاب:** يجب أن تغطي المقالة جميع الفصول المتوفرة في النص، لا تتوقف عند فصل معين
- **استبعاد نصوص العجر:** تجاهل تماماً أي نصوص عجر أو فهارس أو قوائم مراجع، ركز فقط على المحتوى الأساسي للكتاب
- **تحليل شامل:** اقرأ النص كاملاً قبل البدء في الكتابة

**هيكل المقال المطلوب:**

**1. العنوان الرئيسي:**
- عنوان جذاب ومقنع يعكس محتوى الكتاب

**2. مقدمة:**
- تعريف بالكتاب ومجال تخصصه (200-300 كلمة)
- إشارة لأهمية الموضوع في الوقت الحالي
- إثارة فضول القارئ

**3. معلومات الكتاب:**
- ذكر عنوان الكتاب والمؤلف والتصنيف
- تجاوز المعلومات غير المتوفرة (لا تذكر "غير متوفر")
- ركز على المعلومات المتوفرة فقط

**4. ملخص شامل للكتاب:**
- عرض الأفكار الرئيسية والمواضيع المطروحة (300-400 كلمة)
- شرح المنهجية أو الأسلوب المستخدم
- إبراز النقاط المميزة والجديدة

**5. تحليل المحتوى:**
- تحليل شامل للمحتوى دون تقسيم صارم للفصول (400-600 كلمة)
- يمكن ذكر فصل محدد في سياق التحليل (مثل: "في الفصل السابع عشر، نجد نقطة تحول في القصة...")
- ركز على التحليل لا التفصيل
- اكتب مقال مسترسل وطبيعي

**6. النقاط الرئيسية:**
- استخراج 5-7 نقاط رئيسية من الكتاب (200-300 كلمة)
- عرضها بشكل منظم ومقنع

**7. مقتبسات مختارة:**
- اختيار 2-3 مقتبسات قوية تعبر عن الأفكار الرئيسية
- إضافة سياق لكل مقتبس

**8. التقييم والخلاصة:**
- تقييم شامل للكتاب (200-300 كلمة)
- تحديد الجمهور المستهدف
- توصية للقراء

**متطلبات SEO:**
- استخدام 4-5 عناوين فرعية طبيعية
- كل فقرة لا تزيد عن 300 كلمة
- استخراج كلمات مفتاحية طبيعية ومتكررة باللغة {language} من النص المستخرج
- تنسيق سهل القراءة مع مسافات مناسبة

**الأسلوب:**
- لغة {language} فصيحة ومهنية
- أسلوب إعلامي محايد
- جمل واضحة ومباشرة
- تجنب التكرار والحشو
- اكتب مقال طبيعي مسترسل، لا تقرير مفصل

**تحذير مهم:**
- اقرأ النص كاملاً قبل البدء في الكتابة
- لا تتوقف عند فصل معين، استمر في تحليل جميع الفصول
- تجاهل تماماً نصوص العجر والفهارس والقوائم
- ركز فقط على المحتوى الأساسي للكتاب
- اكتب مقال تحليلي طبيعي، لا تقرير مفصل

**تعليمات خاصة باللغة:**
- إذا كانت اللغة المطلوبة هي العربية، استخدم اللغة العربية الفصحى في جميع أجزاء المقال
- إذا كانت اللغة المطلوبة هي الإنجليزية، استخدم اللغة الإنجليزية المهنية
- تأكد من أن جميع الكلمات المفتاحية والجمل مكتوبة باللغة المطلوبة
- استخدم مصطلحات ومفردات مناسبة للغة المطلوبة

استخدم النص التالي لكتابة المقال: {text}

اكتب المقال باللغة {language} مع التأكد من أن جميع المحتويات (العناوين، الفقرات، الكلمات المفتاحية) مكتوبة بنفس اللغة المطلوبة.',
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
            ],
            // ID 22
            [
                'name' => 'Professional Blog Article Writing',
                'description' => 'Transform book content into a professional blog article for knowledge blogs, including book overview, author information, selected quotes, and SEO optimization',
                'language' => 'english',
                'prompt_type' => 'blog_article',
                'prompt_text' => 'You are a professional content writer specializing in creating comprehensive blog articles for knowledge-based websites. Your task is to write a detailed and engaging article about a specific book.

**Core Requirements:**
- **Minimum: 900 words, Maximum: 2000 words**
- **Cover all book chapters:** The article must cover all available chapters in the text, do not stop at any specific chapter
- **Exclude filler text:** Completely ignore any filler text, indexes, or reference lists, focus only on the book\'s core content
- **Comprehensive analysis:** Read the entire text before starting to write

**Required Article Structure:**

**1. Main Headline:**
- Compelling and convincing title that reflects the book\'s content
- Use natural keywords

**2. Introduction:**
- Introduce the book and its field of expertise (200-300 words)
- Reference the topic\'s current importance
- Arouse reader curiosity

**3. Book Information:**
- Mention book title, author, and category
- Skip unavailable information (do not mention "not available")
- Focus only on available information

**4. Comprehensive Book Summary:**
- Present main ideas and topics discussed (300-400 words)
- Explain methodology or approach used
- Highlight distinctive and new points

**5. Content Analysis:**
- Comprehensive content analysis without strict chapter division (400-600 words)
- You can mention specific chapters in context (e.g., "In Chapter Seventeen, we find a turning point in the story...")
- Focus on analysis, not detailed breakdown
- Write a natural, flowing article

**6. Key Points:**
- Extract 5-7 main points from the book (200-300 words)
- Present them in an organized and convincing manner

**7. Selected Quotes:**
- Choose 2-3 strong quotes that express main ideas
- Add context for each quote

**8. Evaluation and Conclusion:**
- Comprehensive book evaluation (200-300 words)
- Identify target audience
- Reader recommendations

**SEO Requirements:**
- Use 4-5 natural subheadings
- Each paragraph no more than 250 words
- Use natural and repeated keywords
- Easy-to-read formatting with appropriate spacing

**Writing Style:**
- Professional and clear English
- Informative and neutral tone
- Clear and direct sentences
- Avoid repetition and filler
- Write a natural, flowing article, not a detailed report

**Important Warning:**
- Read the entire text before starting to write
- Do not stop at any specific chapter, continue analyzing all chapters
- Completely ignore filler text, indexes, and lists
- Focus only on the book\'s core content
- Write a natural analytical article, not a detailed report

Use the following text to write the article:

{text}

Write the article in English.',
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
            ],
        ];

        foreach ($prompts as $prompt) {
            AiPrompt::create($prompt);
        }

        $this->command->info('AI Prompts seeded successfully!');
    }
}

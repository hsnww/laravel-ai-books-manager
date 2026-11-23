-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Aug 15, 2025 at 08:09 PM
-- Server version: 8.0.42-0ubuntu0.24.04.1
-- PHP Version: 8.3.9

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `aiBooksManager`
--

-- --------------------------------------------------------

--
-- Table structure for table `ai_prompts`
--

CREATE TABLE `ai_prompts` (
  `id` int NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'اسم التوجيه',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'وصف التوجيه',
  `language` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'arabic' COMMENT 'لغة التوجيه (arabic/english)',
  `prompt_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'نوع التوجيه (enhance/translate/summarize/improve_language/improve_format/extract_info)',
  `prompt_text` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'نص التوجيه',
  `is_active` tinyint(1) DEFAULT '1' COMMENT 'هل التوجيه نشط',
  `is_default` tinyint(1) DEFAULT '0' COMMENT 'هل هو التوجيه الافتراضي',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'معرف المستخدم الذي أنشأ التوجيه',
  `updated_by` int DEFAULT NULL COMMENT 'معرف المستخدم الذي عدل التوجيه'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `ai_prompts`
--

INSERT INTO `ai_prompts` (`id`, `name`, `description`, `language`, `prompt_type`, `prompt_text`, `is_active`, `is_default`, `created_at`, `updated_at`, `created_by`, `updated_by`) VALUES
(1, 'تحسين النص العربي', 'تحسين النص العربي (لغة + تنسيق)', 'arabic', 'enhance', 'أنت محرر نصوص {language} محترف متخصص في تحسين الكتب والمحتوى العلمي. مهمتك:\n\nتعليمات التحسين:\n- حسّن جودة النص باللغة {language}\n- صحح الأخطاء النحوية والإملائية\n- حسن بناء الجمل والتراكيب اللغوية\n- حسّن المفردات واستخدام الكلمات المناسبة\n- احتفظ بالأفكار والمعنى الأصلي واجعل النص أكثر وضوحاً وسلاسة\n- أنشئ عنواناً مناسباً للنص المحسن\n- لا تضيف عبارات مثل \"سأقوم بتحسين\" أو \"هذا النص المحسن\"\n- حافظ على ترابط الفقرات وبداياتها وإنهائها بشكل منطقي\n- ليس بالضرورة ان يكون النص المحسن بنفس حجم النص الأصلي يمكن اختزال بعض الفقرات ودمجها المهم ان تحافظ على الأفكار ومعانيها كاملة \n\nالتنسيق المطلوب:\n [عنوان النص المحسن]\n[النص المحسن]\n\nالنص المراد تحسينه:\n{text}', 1, 1, '2025-07-11 12:48:16', '2025-08-07 16:06:44', NULL, 1),
(2, 'ترجمة النص العربي', 'توجيه لترجمة النصوص العربية', 'arabic', 'translate', 'أنت مترجم محترف متخصص في الترجمة. مهمتك ترجمة النص التالي:\n\nتعليمات الترجمة:\n- ترجم النص إلى اللغة {language}\n- احتفظ بالمعنى الأصلي\n- اجعل الترجمة طبيعية ومناسبة للغة المقصودة\n- لا تترجم حرفيا ولكن بالمعنى مع المحافظة على الافكار\n- أنشئ عنواناً مناسباً للنص المترجم\n- لا تضيف عبارات مثل \"سأقوم بترجمة\" أو \"هذه الترجمة\"\n- اكتب الترجمة مباشرة كنص منسق\n- عند وجود جمل ناقصة او كلمات مفقودة اكملها بما يحافظ على المعنى\n\nالتنسيق المطلوب:\n[عنوان النص المترجم]\n[النص المترجم]\n\nالنص المراد ترجمته:\n{text}', 1, 1, '2025-07-11 12:48:16', '2025-08-07 16:09:27', NULL, 1),
(3, 'تلخيص النص العربي', 'توجيه لتلخيص النصوص العربية', 'arabic', 'summarize', 'أنت محرر محترف متخصص في التلخيص. مهمتك تلخيص النص التالي:\n\nتعليمات التلخيص:\n- أنشئ ملخصاً للنص باللغة {language}\n- احتفظ بالأفكار الرئيسية والنقاط المهمة\n- اختصر النص بحدود 300 الى 450 كلمة مع الحفاظ على التدفق المنطقي \n- اذا كانت النصوص المراد تلخيصها اقل من 300 كلمة فاختصرها بنسبة 50%\n- أنشئ عنواناً مناسباً للملخص موافق لموضوع النص المراد تلخيصه\n- لا تضيف عبارات مثل \"هذا ملخص\" أو \"سأقوم بتلخيص\"\n\nالتنسيق المطلوب:\nالعنوان: [عنوان الملخص]\nالملخص: [النص الملخص]\n\nالنص المراد تلخيصه\n{text}', 1, 1, '2025-07-11 12:48:16', '2025-08-07 16:01:40', NULL, 1),
(4, 'summarize text in bullet points', 'تحسين تنسيق النص الإنجليزي فقط', 'english', 'improve_format', 'Please summarize the following text in the form of clear and organized bullet points. The summary should be:\n\n1. Written in: {language}\n2. Organized in numbered or bulleted points\n3. Cover main and sub-ideas\n4. Easy to read and understand\n5. Maintain logical sequence of content\n\nText to summarize:\n\n{text}\n\nPlease output the summary in the following format:\nTitle: [Brief summary title]\nPoints:\n• [First point]\n• [Second point]\n• [Third point]\n... and so on', 1, 1, '2025-07-11 12:48:16', '2025-08-03 05:10:35', NULL, 1),
(5, 'Translate English Text', 'Prompt for translating English texts', 'english', 'translate', 'You are a professional translator. Your task is to translate the following text:\r\n\r\n**Translation Instructions:**\r\n- Translate the text to {language}\r\n- Preserve the original meaning and tone\r\n- Make the translation natural and appropriate for native speakers\r\n- Create an appropriate title for the translated text\r\n- Don\'t add phrases like \"I will translate\" or \"This translation\"\r\n- Write the translation directly as formatted text\r\n\r\n**Required Format:**\r\nTitle: [Translated Text Title]\r\nText: [Translated Text]\r\n\r\n**Text to translate:**\r\n{text}', 1, 1, '2025-07-11 12:48:16', '2025-08-02 19:44:37', NULL, 1),
(6, 'Summarize English Text', 'Prompt for summarizing English texts', 'english', 'summarize', 'You are a professional editor specializing in summarization. Your task is to summarize the following text:\r\n\r\n**Summarization Instructions:**\r\n- Create a concise summary of the text in {language}\r\n- Preserve main ideas and important points\r\n- Significantly shorten the text while maintaining logical flow\r\n- Create an appropriate title for the summary\r\n- Don\'t add phrases like \"This is a summary\" or \"I will summarize\"\r\n- Write the summary directly as formatted text\r\n\r\n**Required Format:**\r\nTitle: [Summary Title]\r\nSummary: [Summarized Text]\r\n\r\n**Text to summarize:**\r\n{text}', 1, 1, '2025-07-11 12:48:16', '2025-08-02 19:44:37', NULL, 1),
(15, 'استخراج معلومات الكتاب العربي', 'توجيه لاستخراج معلومات الكتاب والمؤلف من النص العربي', 'arabic', 'extract_info', 'أنت متخصص في استخراج معلومات الكتب. مهمتك إنشاء معلومات الكتاب من النص التالي:\n\nالمعلومات المطلوبة:\n- عنوان الكتاب\n- اسم المؤلف  \n- ملخص مختصر في حدود 200 كلمة\n\nتعليمات الاستخراج:\n- أنشئ جميع معلومات الكتاب باللغة {language} بما في ذلك عنوان الكتاب واسم المؤلف\n- إذا لم تجد معلومة، اكتب \"غير محدد\" أو ما يقابلها باللغة المحددة\n- اكتب المعلومات مباشرة باللغة المطلوبة\n- لا تستخدم أي مفردات تشير لنوع المعلومة (مثل \"العنوان:\" أو \"المؤلف:\" أو \"الملخص:\")\n- اكتب العنوان في السطر الأول، ثم المؤلف في السطر الثاني، ثم الملخص في السطر الثالث\n\nالنص المراد استخراج المعلومات منه:\n{text}\n\nالتنسيق المطلوب:\n[عنوان الكتاب]\n[اسم المؤلف]\n[ملخص مختصر]', 1, 1, '2025-07-13 10:15:27', '2025-08-11 07:41:39', NULL, 1),
(17, 'Improve English Formatting', 'تحسين النص الإنجليزي (لغة + تنسيق)', 'english', 'enhance', 'You are a professional {language} text editor specializing in improving books and academic content. Your task:\r\n\r\n**Enhancement Instructions:**\r\n- Improve {language} text quality\r\n- Correct grammar and spelling errors\r\n- Improve sentence structure and linguistic constructions\r\n- Enhance vocabulary and use appropriate words\r\n- Preserve the original meaning and tone\r\n- Make the text clearer and more fluent\r\n- Create an appropriate title for the enhanced text\r\n- Don\'\'t add phrases like \"I will enhance\" or \"This enhanced text\"\r\n- Write the enhanced text directly in {language}\r\n\r\n**Required Format:**\r\nTitle: [Enhanced Text Title]\r\nText: [Enhanced Text]\r\n\r\n**Text to enhance:**\r\n{text}', 1, 1, '2025-07-13 10:15:27', '2025-08-02 19:44:37', NULL, 1),
(19, 'Extract Book Information', 'Prompt to extract book information from text', 'english', 'extract_info', 'You are a specialist in extracting book information. Your task is to create book information from the following text:\r\n\r\nRequired Information:\r\n- Book title\r\n- Author name\r\n- Brief summary within 200 words\r\n\r\nExtraction Instructions:\r\n- Create all book information in {language} including book title and author name\r\n- If you don\'t find information, write \"Not specified\" or its equivalent in the specified language\r\n- Write information directly in the required language\r\n\r\nText to extract information from:\r\n{text}\r\n\r\nRequired Format:\r\nTitle: [Book Title]\r\nAuthor: [Author Name]\r\nSummary: [Brief Summary]', 1, 1, '2025-07-14 02:13:28', '2025-08-09 01:45:38', 1, 1),
(20, 'بتلخيص النص التالي على هيئة نقاط', 'يطلب هذا التوجيه من معالج الذكاء الاصطناعي تلخيص النص على هيئة نقاط وفق اللغة المحددة للاخراج', 'arabic', 'improve_format', 'قم بتلخيص النص التالي على هيئة نقاط واضحة ومنظمة. يجب أن يكون التلخيص:\n\n1. مكتوب باللغة: {language}\n2. منظم في نقاط مرقمة أو مرقمة بالرموز\n3. يغطي الأفكار الرئيسية والفرعية\n4. سهل القراءة والفهم\n5. يحافظ على التسلسل المنطقي للمحتوى\n\nالنص المراد تلخيصه:\n\n{text}\n\nقم بإخراج التلخيص بالشكل التالي:\nالعنوان: [عنوان مختصر للتلخيص]\nالنقاط:\n• [النقطة الأولى]\n• [النقطة الثانية]\n• [النقطة الثالثة]\n... وهكذا', 1, 1, '2025-07-14 02:21:34', '2025-08-03 05:11:11', 1, 1),
(21, 'كتابة مقال احترافي للمدونة', 'تحويل محتوى الكتاب إلى مقال احترافي مخصص للمدونات المعرفية، يتضمن نبذة عن الكتاب والمؤلف ومقتبسات مختارة مع تحسين SEO	', 'arabic', 'blog_article', 'أنت كاتب محترف متخصص في كتابة مقالات معرفية احترافية للمدونات. مهمتك كتابة مقال شامل ومفصل عن كتاب محدد.\n\n**المتطلبات الأساسية:**\n- **الحد الأدنى: 900 كلمة، الحد الأقصى: 2000 كلمة**\n- **شمول جميع فصول الكتاب:** يجب أن تغطي المقالة جميع الفصول المتوفرة في النص، لا تتوقف عند فصل معين\n- **استبعاد نصوص العجر:** تجاهل تماماً أي نصوص عجر أو فهارس أو قوائم مراجع، ركز فقط على المحتوى الأساسي للكتاب\n- **تحليل شامل:** اقرأ النص كاملاً قبل البدء في الكتابة\n\n**هيكل المقال المطلوب:**\n\n**1. العنوان الرئيسي:**\n- عنوان جذاب ومقنع يعكس محتوى الكتاب\n\n**2. مقدمة:**\n- تعريف بالكتاب ومجال تخصصه (200-300 كلمة)\n- إشارة لأهمية الموضوع في الوقت الحالي\n- إثارة فضول القارئ\n\n**3. معلومات الكتاب:**\n- ذكر عنوان الكتاب والمؤلف والتصنيف\n- تجاوز المعلومات غير المتوفرة (لا تذكر \"غير متوفر\")\n- ركز على المعلومات المتوفرة فقط\n\n**4. ملخص شامل للكتاب:**\n- عرض الأفكار الرئيسية والمواضيع المطروحة (300-400 كلمة)\n- شرح المنهجية أو الأسلوب المستخدم\n- إبراز النقاط المميزة والجديدة\n\n**5. تحليل المحتوى:**\n- تحليل شامل للمحتوى دون تقسيم صارم للفصول (400-600 كلمة)\n- يمكن ذكر فصل محدد في سياق التحليل (مثل: \"في الفصل السابع عشر، نجد نقطة تحول في القصة...\")\n- ركز على التحليل لا التفصيل\n- اكتب مقال مسترسل وطبيعي\n\n**6. النقاط الرئيسية:**\n- استخراج 5-7 نقاط رئيسية من الكتاب (200-300 كلمة)\n- عرضها بشكل منظم ومقنع\n\n**7. مقتبسات مختارة:**\n- اختيار 2-3 مقتبسات قوية تعبر عن الأفكار الرئيسية\n- إضافة سياق لكل مقتبس\n\n**8. التقييم والخلاصة:**\n- تقييم شامل للكتاب (200-300 كلمة)\n- تحديد الجمهور المستهدف\n- توصية للقراء\n\n**متطلبات SEO:**\n- استخدام 4-5 عناوين فرعية طبيعية\n- كل فقرة لا تزيد عن 300 كلمة\n- استخراج كلمات مفتاحية طبيعية ومتكررة باللغة {language} من النص المستخرج\n- تنسيق سهل القراءة مع مسافات مناسبة\n\n**الأسلوب:**\n- لغة {language} فصيحة ومهنية\n- أسلوب إعلامي محايد\n- جمل واضحة ومباشرة\n- تجنب التكرار والحشو\n- اكتب مقال طبيعي مسترسل، لا تقرير مفصل\n\n**تحذير مهم:**\n- اقرأ النص كاملاً قبل البدء في الكتابة\n- لا تتوقف عند فصل معين، استمر في تحليل جميع الفصول\n- تجاهل تماماً نصوص العجر والفهارس والقوائم\n- ركز فقط على المحتوى الأساسي للكتاب\n- اكتب مقال تحليلي طبيعي، لا تقرير مفصل\n\n**تعليمات خاصة باللغة:**\n- إذا كانت اللغة المطلوبة هي العربية، استخدم اللغة العربية الفصحى في جميع أجزاء المقال\n- إذا كانت اللغة المطلوبة هي الإنجليزية، استخدم اللغة الإنجليزية المهنية\n- تأكد من أن جميع الكلمات المفتاحية والجمل مكتوبة باللغة المطلوبة\n- استخدم مصطلحات ومفردات مناسبة للغة المطلوبة\n\nاستخدم النص التالي لكتابة المقال: {text}\n\nاكتب المقال باللغة {language} مع التأكد من أن جميع المحتويات (العناوين، الفقرات، الكلمات المفتاحية) مكتوبة بنفس اللغة المطلوبة.', 1, 1, '2025-08-07 03:51:34', '2025-08-09 13:24:12', NULL, NULL),
(22, 'Professional Blog Article Writing', 'Transform book content into a professional blog article for knowledge blogs, including book overview, author information, selected quotes, and SEO optimization', 'english', 'blog_article', 'You are a professional content writer specializing in creating comprehensive blog articles for knowledge-based websites. Your task is to write a detailed and engaging article about a specific book.\n\n**Core Requirements:**\n- **Minimum: 900 words, Maximum: 2000 words**\n- **Cover all book chapters:** The article must cover all available chapters in the text, do not stop at any specific chapter\n- **Exclude filler text:** Completely ignore any filler text, indexes, or reference lists, focus only on the book\'s core content\n- **Comprehensive analysis:** Read the entire text before starting to write\n\n**Required Article Structure:**\n\n**1. Main Headline:**\n- Compelling and convincing title that reflects the book\'s content\n- Use natural keywords\n\n**2. Introduction:**\n- Introduce the book and its field of expertise (200-300 words)\n- Reference the topic\'s current importance\n- Arouse reader curiosity\n\n**3. Book Information:**\n- Mention book title, author, and category\n- Skip unavailable information (do not mention \"not available\")\n- Focus only on available information\n\n**4. Comprehensive Book Summary:**\n- Present main ideas and topics discussed (300-400 words)\n- Explain methodology or approach used\n- Highlight distinctive and new points\n\n**5. Content Analysis:**\n- Comprehensive content analysis without strict chapter division (400-600 words)\n- You can mention specific chapters in context (e.g., \"In Chapter Seventeen, we find a turning point in the story...\")\n- Focus on analysis, not detailed breakdown\n- Write a natural, flowing article\n\n**6. Key Points:**\n- Extract 5-7 main points from the book (200-300 words)\n- Present them in an organized and convincing manner\n\n**7. Selected Quotes:**\n- Choose 2-3 strong quotes that express main ideas\n- Add context for each quote\n\n**8. Evaluation and Conclusion:**\n- Comprehensive book evaluation (200-300 words)\n- Identify target audience\n- Reader recommendations\n\n**SEO Requirements:**\n- Use 4-5 natural subheadings\n- Each paragraph no more than 250 words\n- Use natural and repeated keywords\n- Easy-to-read formatting with appropriate spacing\n\n**Writing Style:**\n- Professional and clear English\n- Informative and neutral tone\n- Clear and direct sentences\n- Avoid repetition and filler\n- Write a natural, flowing article, not a detailed report\n\n**Important Warning:**\n- Read the entire text before starting to write\n- Do not stop at any specific chapter, continue analyzing all chapters\n- Completely ignore filler text, indexes, and lists\n- Focus only on the book\'s core content\n- Write a natural analytical article, not a detailed report\n\nUse the following text to write the article:\n\n{text}\n\nWrite the article in English.', 1, 1, '2025-08-07 03:51:34', '2025-08-07 02:53:41', NULL, NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `ai_prompts`
--
ALTER TABLE `ai_prompts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_language` (`language`),
  ADD KEY `idx_prompt_type` (`prompt_type`),
  ADD KEY `idx_is_active` (`is_active`),
  ADD KEY `idx_is_default` (`is_default`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `ai_prompts`
--
ALTER TABLE `ai_prompts`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

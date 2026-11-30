<?php

namespace App\Support;

use App\Models\Book;

/**
 * قواعد حقوق المؤلف التي تُدرج في توجيهات الذكاء الاصطناعي مكان {copyright_rules}.
 *
 * الكتاب المحمي: الملخص والنقاط والمقال عمل مستقل يعرض الكتاب ولا يغني عنه
 * (صياغة مستقلة، اقتباس قصير واحد منسوب، صوت الراوي الخارجي، أفكار لا تفاصيل).
 * الملك العام: صياغة مستقلة أيضًا، مع السماح باقتباسات أطول من المتن.
 *
 * تُطبق أيضًا حين يحذف المحرر المتغير من نص التوجيه (تُلحق في آخره)، فلا يُتجاوز الحد بالخطأ.
 */
class CopyrightRules
{
    /** أنواع المعالجة التي تُنشر للعامة، فتخضع للقواعد */
    public const PUBLISHED_TYPES = ['summarize', 'improve_format', 'blog_article', 'extract_info', 'x_thread', 'reading_guide', 'audience', 'glossary'];

    public static function applies(string $type): bool
    {
        return in_array($type, self::PUBLISHED_TYPES, true);
    }

    /** @param 'arabic'|'english' $promptLanguage */
    public static function for(?Book $book, string $promptLanguage): string
    {
        $protected = ! $book || ! $book->fullTextPublic();
        $ar = $promptLanguage === 'arabic';

        if ($protected) {
            return $ar ? <<<'AR'
            **قواعد حقوق المؤلف (إلزامية — الكتاب محمي بحقوق المؤلف):**
            - اكتب بصياغتك المستقلة تمامًا؛ لا تنقل جملًا ولا تراكيب مميزة من النص.
            - اقتباس واحد كحد أقصى، لا يتجاوز جملة قصيرة (نحو 25 كلمة)، بين علامتي تنصيص ومنسوب للمؤلف.
            - لا تنقل أشعارًا أو قوائم أو جداول أو نصوصًا طويلة كاملة.
            - تحدث بصوت العارض: «يناقش المؤلف...»، «يرى الكاتب...»، لا بصوت الكتاب نفسه.
            - اعرض الفكرة الرئيسية وحجتها دون التفاصيل والأمثلة التي تغني القارئ عن قراءة الكتاب.
            - لا تنسب للمؤلف أو لأي شخص حقيقي ما ليس في النص، ولا تضف معلومات من خارجه.
            AR
            : <<<'EN'
            **Copyright rules (mandatory — this book is protected by copyright):**
            - Write entirely in your own words; do not copy sentences or distinctive phrasing from the text.
            - At most one quotation, no longer than one short sentence (about 25 words), in quotation marks and attributed to the author.
            - Do not reproduce poems, lists, tables or long passages.
            - Use a reviewer's voice ("The author argues...", "The writer shows..."), not the book's own voice.
            - Present the main ideas and their reasoning without the details and examples that would replace reading the book.
            - Do not attribute to the author, or to any real person, anything that is not in the text, and add no outside information.
            EN;
        }

        return $ar ? <<<'AR'
        **قواعد الكتابة (الكتاب ملك عام):**
        - اكتب بصياغتك المستقلة، ويجوز الاقتباس من المتن بين علامتي تنصيص ومنسوبًا للمؤلف، بقدر ما يخدم الفكرة.
        - لا تنسب للمؤلف أو لأي شخص حقيقي ما ليس في النص، ولا تضف معلومات من خارجه.
        AR
        : <<<'EN'
        **Writing rules (this book is in the public domain):**
        - Write in your own words; quotations from the text are allowed, in quotation marks and attributed to the author, where they serve the point.
        - Do not attribute to the author, or to any real person, anything that is not in the text, and add no outside information.
        EN;
    }

    /** يملأ {copyright_rules} و{book_title} و{book_author}، أو يُلحق القواعد إن حذفها المحرر من التوجيه */
    public static function fill(string $promptText, string $type, ?Book $book, string $promptLanguage, ?string $bookTitle = null, ?string $bookAuthor = null): string
    {
        $rules = self::applies($type) ? self::for($book, $promptLanguage) : '';

        if ($rules !== '' && ! str_contains($promptText, '{copyright_rules}')) {
            $promptText .= "\n\n" . $rules;
        }

        return str_replace(
            ['{copyright_rules}', '{book_title}', '{book_author}'],
            [$rules, (string) $bookTitle, (string) $bookAuthor],
            $promptText
        );
    }
}

<?php

namespace App\Support;

/**
 * بنية سلسلة تغريدات X، تُلحق بتوجيه السلسلة المحفوظ في قاعدة البيانات (ai_prompts) ولا تعدّله:
 *   - التغريدة الأولى تعريف بالكتاب ومؤلفه مع رابط الكتاب {book_link}، وهو الرابط الوحيد في السلسلة،
 *   - ثم أفكار خالصة: بلا عنوان الكتاب ولا المؤلف، ولا رقم الفصل ولا عنوانه، ولا روابط.
 * نمطان:
 *   chapter      سلسلة عن فصل: تعريف ثم N تغريدات عن أفكاره.
 *   per_chapter  سلسلة عن الكتاب: تعريف ثم تغريدة لكل فصل بأهم فكرة فيه.
 */
class XThreadRules
{
    public const MODES = ['chapter', 'per_chapter'];

    public const DEFAULT_TWEETS = 5;

    public const MIN_TWEETS = 2;

    public const MAX_TWEETS = 15;

    /**
     * أسطر التوجيه الافتراضي التي تخالف هذه البنية (العدد، والخطّاف الأول، ورابط الأخيرة).
     * تُحذف من النص المحمّل فقط إن وُجدت حرفيًا؛ ما عدّله المدير يبقى، والبنية أدناه تتقدم عليه.
     */
    private const CONFLICTING_LINES = [
        '- من 5 إلى 8 تغريدات، كل تغريدة أقل من 250 حرفًا.' => '- كل تغريدة أقل من 250 حرفًا.',
        '- التغريدة الأولى خطّاف: سؤال أو فكرة لافتة من الكتاب، بلا مبالغة ولا ادعاء غير صحيح.' => '',
        '- التغريدة الأخيرة: دعوة لقراءة الملخص كاملًا في الموقع، وتنتهي بالرمز {link} كما هو (سيُستبدل برابط الصفحة).' => '- في آخر السلسلة:',
        '- 5 to 8 posts, each under 250 characters.' => '- Each post under 250 characters.',
        '- Post 1 is a hook: a question or a striking idea from the book, without exaggeration or false claims.' => '',
        '- Last post: an invitation to read the full summary on the website, ending with the token {link} exactly as written (it will be replaced by the page link).' => '- At the end of the thread:',
    ];

    /** @param  array{mode?: string, tweets?: int, chapters?: array<int, int>}|null  $options */
    public static function normalize(?array $options): array
    {
        $mode = in_array($options['mode'] ?? null, self::MODES, true) ? $options['mode'] : 'chapter';
        $tweets = max(self::MIN_TWEETS, min(self::MAX_TWEETS, (int) ($options['tweets'] ?? self::DEFAULT_TWEETS)));

        return ['mode' => $mode, 'tweets' => $tweets, 'chapters' => array_values(array_map('intval', (array) ($options['chapters'] ?? [])))];
    }

    /** يحذف من التوجيه المحمّل ما يخالف البنية، ويلحق بها */
    public static function apply(string $prompt, ?array $options, string $language, ?string $title, ?string $author): string
    {
        // السطر المحذوف يُحذف بنهايته، فلا يبقى مكانه سطر فارغ
        $map = [];
        foreach (self::CONFLICTING_LINES as $line => $replacement) {
            $replacement === '' ? $map[$line . "\n"] = '' : $map[$line] = $replacement;
        }
        $prompt = strtr(str_replace("\r\n", "\n", $prompt), $map);

        return rtrim($prompt) . "\n\n" . self::rules($options, $language, $title, $author);
    }

    public static function rules(?array $options, string $language, ?string $title, ?string $author): string
    {
        $o = self::normalize($options);
        $title = trim((string) $title);
        $author = trim((string) $author);
        $ar = $language === 'arabic';

        if ($o['mode'] === 'per_chapter') {
            $count = count($o['chapters']);
            $total = $count ? $count + 1 : null;
            if ($ar) {
                return implode("\n", [
                    '# بنية السلسلة (تتقدم على أي تعليمات سابقة تخالفها)',
                    '- ' . ($total ? "عدد التغريدات {$total} بالضبط: " : '') . 'تغريدة تعريف، ثم تغريدة واحدة لكل فصل من الفصول الواردة في النص، بترتيبها.',
                    '- التغريدة 1: تعريف بالكتاب' . self::named($title, $author, true) . '، وجملة عما يتناوله ولماذا يستحق القراءة، وتنتهي بالرمز {book_link} كما هو (سيُستبدل برابط الكتاب).',
                    '- كل تغريدة بعدها: أهم فكرة في فصلها، مكتوبة فكرةً قائمة بذاتها بأسلوب جذاب يناسب النشر في X.',
                    ...self::ideasOnly(true),
                ]);
            }

            return implode("\n", [
                '# Thread structure (overrides any conflicting instruction above)',
                '- ' . ($total ? "Exactly {$total} posts: " : '') . 'one introduction post, then one post for each chapter in the text, in order.',
                '- Post 1 introduces the book' . self::named($title, $author, false) . ', with a sentence on what it covers and why it is worth reading, ending with the token {book_link} exactly as written (it will be replaced by the book link).',
                '- Each following post: the key idea of its chapter, written as a self-contained idea in an engaging style suited to X.',
                ...self::ideasOnly(false),
            ]);
        }

        $total = $o['tweets'] + 1;
        if ($ar) {
            return implode("\n", [
                '# بنية السلسلة (تتقدم على أي تعليمات سابقة تخالفها)',
                "- عدد التغريدات {$total} بالضبط: تغريدة تعريف، ثم {$o['tweets']} تغريدات عن هذا الفصل.",
                '- التغريدة 1: تعريف بالكتاب' . self::named($title, $author, true) . '، وخطّاف لما ستعرضه السلسلة من هذا الفصل، بلا مبالغة ولا ادعاء غير صحيح، وتنتهي بالرمز {book_link} كما هو (سيُستبدل برابط الكتاب).',
                '- التغريدات التالية: فكرة واحدة من الفصل في كل تغريدة، مكتوبة فكرةً قائمة بذاتها بأسلوب جذاب يناسب النشر في X.',
                ...self::ideasOnly(true),
            ]);
        }

        return implode("\n", [
            '# Thread structure (overrides any conflicting instruction above)',
            "- Exactly {$total} posts: one introduction post, then {$o['tweets']} posts about this chapter.",
            '- Post 1 introduces the book' . self::named($title, $author, false) . ' with a hook for what the thread will show from this chapter, without exaggeration or false claims, ending with the token {book_link} exactly as written (it will be replaced by the book link).',
            '- The following posts: one idea from the chapter per post, written as a self-contained idea in an engaging style suited to X.',
            ...self::ideasOnly(false),
        ]);
    }

    /** ما بعد التغريدة الأولى: الفكرة وحدها، فالرابط والتعريف فيها */
    private static function ideasOnly(bool $ar): array
    {
        return $ar ? [
            '- رابط الكتاب في التغريدة الأولى فقط: لا روابط ولا رموز روابط في أي تغريدة بعدها.',
            '- لا تذكر في التغريدات التالية رقم الفصل ولا عنوانه ولا عبارات مثل «في هذا الفصل».',
            '- لا تكرر عنوان الكتاب ولا اسم المؤلف بعد التغريدة الأولى؛ قل «الكتاب» أو «المؤلف» إن احتجت.',
        ] : [
            '- The book link appears in post 1 only: no links or link tokens in any later post.',
            '- In the later posts, do not mention chapter numbers or titles, or phrases such as "in this chapter".',
            '- Do not repeat the book title or the author\'s name after post 1; say "the book" or "the author" if needed.',
        ];
    }

    /** تقدير توكنات مخرج السلسلة */
    public static function outputTokens(?array $options, int $chapters): int
    {
        $o = self::normalize($options);
        $posts = $o['mode'] === 'per_chapter' ? max(1, $chapters) + 1 : $o['tweets'] + 1;

        return 150 + $posts * 110;
    }

    private static function named(string $title, string $author, bool $ar): string
    {
        if ($title === '') {
            return '';
        }
        if ($ar) {
            return " «{$title}»" . ($author !== '' ? " ومؤلفه {$author}" : '');
        }

        return " \"{$title}\"" . ($author !== '' ? " and its author, {$author}" : '');
    }
}

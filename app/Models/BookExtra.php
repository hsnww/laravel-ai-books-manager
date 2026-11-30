<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * مخرجات إضافية للمعالج الذكي: سلسلة تغريدات (x_thread)، دليل القراءة، لمن هذا الكتاب، المصطلحات.
 * واحد لكل (كتاب، ملف، لغة، نوع)؛ إعادة المعالجة تستبدله.
 */
class BookExtra extends Model
{
    public const TYPES = ['x_thread', 'reading_guide', 'audience', 'glossary'];

    /** أنواع تُنشر في موقع الكتاب (السلاسل أداة تسويق داخلية) */
    public const PUBLIC_TYPES = ['reading_guide', 'audience', 'glossary'];

    protected $fillable = ['book_id', 'original_file', 'language', 'type', 'title', 'content', 'data'];

    protected $casts = ['data' => 'array'];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /**
     * أرقام الفصول التي كُتب عنها: من اسم الملف المفرد (0003_...) أو المدمج
     * (merged_files_0001_...txt_0002_...txt). الدمج يحدث حتى لفصل واحد إن اختير "ملف واحد".
     *
     * @return array<int, int>
     */
    public function chapterNumbers(): array
    {
        preg_match_all('/(?:^|merged_files_|\.txt_)(\d{1,4})_/u', $this->original_file, $m);

        return array_values(array_unique(array_map('intval', $m[1])));
    }

    /** فصل واحد بعينه، أو null إن كان عن عدة فصول أو الكتاب كله */
    public function chapterNumber(): ?int
    {
        $numbers = $this->chapterNumbers();

        return count($numbers) === 1 ? $numbers[0] : null;
    }

    public function isWholeBook(): bool
    {
        return $this->chapterNumber() === null;
    }

    /** @return array<int, string> */
    public function tweets(): array
    {
        return array_values(array_filter((array) ($this->data['tweets'] ?? [])));
    }

    /**
     * يفصل مخرجات سلسلة التغريدات: العنوان، والتغريدات (كل واحدة تبدأ بـ "1/7" أو "1/ن").
     *
     * @return array{title: string, tweets: array<int, string>}
     */
    public static function parseThread(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        $title = '';
        if (preg_match('/^\s*\**\s*(?:العنوان|Title)\s*\**\s*[:：]\s*(.+)$/mu', $text, $m)) {
            $title = trim(str_replace('**', '', $m[1]));
        }

        // بداية كل تغريدة: رقم/عدد في أول السطر ("1/7" أو "١/٧" أو "1/ن")
        $parts = preg_split('/^\s*(?=[0-9٠-٩]+\s*\/\s*[0-9٠-٩nن]+)/mu', $text);
        $tweets = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if (preg_match('/^[0-9٠-٩]+\s*\/\s*[0-9٠-٩nن]+/u', $part)) {
                $tweets[] = $part;
            }
        }

        // صيغة "1/ن" الحرفية من التوجيه: تُستبدل بالعدد الفعلي
        $count = count($tweets);
        $tweets = array_map(
            fn ($t) => preg_replace('/^([0-9٠-٩]+)\s*\/\s*[nن](?![\p{L}])/u', '$1/' . $count, $t),
            $tweets
        );

        return ['title' => $title, 'tweets' => $tweets];
    }

    /** طول التغريدة كما تحسبه X تقريبًا: الرابط 23 حرفًا، وحروف CJK بوزن 2 */
    public static function xLength(string $tweet): int
    {
        $withoutUrls = preg_replace('~https?://\S+~u', '', $tweet, -1, $urls);
        $cjk = preg_match_all('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $withoutUrls);

        return mb_strlen($withoutUrls) + $cjk + $urls * 23;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** كتاب في مصدر خارجي (Standard Ebooks أو LoveRead) جُمعت معلوماته، وقد يُجلب نصه إلى النظام */
class SourceBook extends Model
{
    public const STATUSES = ['new', 'queued', 'downloading', 'imported', 'failed'];

    protected $fillable = [
        'source', 'url', 'single_page_url', 'title', 'title_ar', 'authors', 'translators',
        'subjects', 'collections', 'publication_year', 'author_death_year', 'words',
        'description', 'short_description_ar', 'summary_ar', 'public_domain_note',
        'status', 'error', 'scheduled_at', 'started_at', 'sections', 'book_id', 'downloaded_at', 'raw',
    ];

    protected $casts = [
        'authors' => 'array',
        'translators' => 'array',
        'subjects' => 'array',
        'collections' => 'array',
        'raw' => 'array',
        'downloaded_at' => 'datetime',
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
    ];

    /** سطر تحت الحالة في الجدول: متى يبدأ الجلب، ومنذ متى يعمل، ومتى انتهى */
    public function progressNote(): ?string
    {
        return match ($this->status) {
            'queued' => match (true) {
                $this->scheduled_at && $this->scheduled_at->isFuture() => __('Starts :time', ['time' => $this->scheduled_at->diffForHumans()]),
                // تجاوز موعده بدقيقتين ولم يبدأ: عامل الطابور متوقف أو مشغول بمهمة طويلة
                $this->scheduled_at && $this->scheduled_at->lt(now()->subMinutes(2)) => __('Waiting for the queue worker since :time. Make sure the queue is running.', ['time' => $this->scheduled_at->diffForHumans()]),
                default => __('Starting now…'),
            },
            'downloading' => $this->isLoveRead() && isset($this->raw['pages'])
                ? __('Page :done of :total · started :time', ['done' => (int) ($this->raw['progress'] ?? 0), 'total' => (int) $this->raw['pages'], 'time' => ($this->started_at ?? $this->updated_at)->diffForHumans()])
                : __('Started :time. Usually under a minute.', ['time' => ($this->started_at ?? $this->updated_at)->diffForHumans()]),
            'imported' => __(':count chapters', ['count' => (int) $this->sections]) . ' · ' . ($this->downloaded_at ?? $this->updated_at)->diffForHumans()
                . ' · ' . ($this->hasArabicInfo() ? __('Arabic info ✓') : __('No Arabic info yet')),
            'failed' => __('Failed :time. Hover for the reason; you can fetch again.', ['time' => $this->updated_at->diffForHumans()]),
            default => null,
        };
    }

    /** للكتاب المستورد سجل معلومات بالعربية؟ (يُنشأ آليًا بعد الجلب، أو يدويًا) */
    public function hasArabicInfo(): bool
    {
        return (bool) $this->book?->bookInfos->firstWhere('language', 'Arabic');
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /** سنة وفاة المؤلف: من الكتاب المستورد إن وُجد (هو ما يُعدَّل بعد الاستيراد)، وإلا من المصدر */
    public function deathYear(): ?int
    {
        return $this->book ? $this->book->rights_death_year : $this->author_death_year;
    }

    public function publicationYear(): ?int
    {
        return $this->book ? $this->book->publication_year : ($this->publication_year !== null ? (int) $this->publication_year : null);
    }

    /** "الاسم العربي (Name)" لكل مؤلف */
    public function authorNames(): string
    {
        return collect($this->authors ?? [])
            ->map(fn ($a) => ($a['name_ar'] ?? '') !== '' && $a['name_ar'] !== $a['name'] ? "{$a['name_ar']} ({$a['name']})" : $a['name'])
            ->implode('، ');
    }

    /**
     * كتاب مترجم؟ الموقع يضع اسم المترجم جزءًا ثالثًا في الرابط
     * (/ebooks/italo-svevo/confessions-of-zeno/beryl-de-zoete) حتى إن لم تُقرأ صفحته.
     */
    public function isTranslated(): bool
    {
        // LoveRead: مؤلف لا يكتب بالروسية في ويكي بيانات، فالنص الروسي ترجمة (مترجمها غير معروف)
        if ($this->isLoveRead()) {
            return ($this->raw['original_russian'] ?? null) === false;
        }
        if (! empty($this->translators)) {
            return true;
        }
        $path = trim((string) parse_url($this->url, PHP_URL_PATH), '/');

        return count(explode('/', $path)) >= 4;
    }

    /** يصلح ملكًا عامًا بحساب النظام (70 سنة من وفاة آخر المؤلفين لغير العربي)؟ */
    public function isPublicDomain(): bool
    {
        $until = Book::protectedUntilYear($this->author_death_year, 'en');

        // LoveRead: لا يُعد ملكًا عامًا إلا إن ثبت أن المؤلف يكتب بالروسية (النص أصلي لا ترجمة)
        $original = $this->isLoveRead() ? ($this->raw['original_russian'] ?? null) === true : ! $this->isTranslated();

        return $until !== null && $until < (int) date('Y') && $original;
    }

    public function isLoveRead(): bool
    {
        return $this->source === \App\Services\LoveReadService::SOURCE;
    }

    /** التصنيفات بالعربية إن تُرجمت (LoveRead)، وإلا كما في المصدر */
    public function subjectLabels(): array
    {
        return ($this->raw['subjects_ar'] ?? null) ?: ($this->subjects ?? []);
    }
}

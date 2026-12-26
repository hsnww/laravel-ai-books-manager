<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use App\Helpers\LanguageHelper;

class Book extends Model
{
    use HasFactory;
    
    protected $table = 'books';
    
    protected $fillable = [
        'book_identify',
        'slug',
        'user_id',
        'book_language',
        'original_language',
        'file_path',
        'file_size',
        'pages_count',
        'extraction_time',
        'rights_status',
        'rights_death_year',
        'publisher',
        'publication_year',
        'purchase_url',
        'rights_note',
        'hidden_chapters',
        'rights_confirmed_by',
        'rights_confirmed_at',
        'is_published',
        'series_id',
        'volume_number',
        'featured_at',
    ];

    protected static function booted(): void
    {
        // إخفاء الكتاب أو إظهاره يسري على خريطة الموقع فورًا (مخزنة 30 دقيقة)
        static::saved(function (Book $book) {
            if ($book->wasChanged('is_published') || $book->wasChanged('slug')) {
                \Illuminate\Support\Facades\Cache::forget('sitemap.xml');
            }
        });
    }

    /** الكتب الظاهرة للزوار */
    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    /**
     * يظهر في قوائم الكتب (الرئيسية والمكتبة): منشور، وله معلومات وغلاف.
     * الكتاب الجديد لا يظهر بلا غلاف حتى تكتمل معالجته الأولى (رابطه المباشر يعمل).
     */
    public function scopeListed($query)
    {
        return $query->published()->whereHas('bookInfos')->whereHas('covers');
    }

    public function isListed(): bool
    {
        return $this->is_published && $this->bookInfos()->exists() && $this->covers()->exists();
    }

    /**
     * بطاقة واحدة لكل كتاب متعدد الأجزاء: يبقى من كل سلسلة أصغر أجزائها رقمًا في نتيجة الاستعلام نفسه
     * (فلو كان الجزء الأول مخفيًا ظهر الثاني). يُستدعى قبل الترتيب.
     */
    public function scopeOneCardPerSeries($query)
    {
        $heads = (clone $query)->toBase()->whereNotNull('books.series_id')
            ->reorder()->orderByRaw('books.volume_number IS NULL')->orderBy('books.volume_number')->orderBy('books.id')
            ->get(['books.id', 'books.series_id'])->unique('series_id')->pluck('id');

        return $query->where(fn ($q) => $q->whereNull('books.series_id')->orWhereIn('books.id', $heads));
    }

    public function series(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(BookSeries::class, 'series_id');
    }

    /** أجزاء الكتاب نفسه المنشورة بترتيبها (فيها هذا الجزء) */
    public function volumes(): \Illuminate\Support\Collection
    {
        if (! $this->series_id) {
            return collect();
        }

        return self::published()->where('series_id', $this->series_id)
            ->orderByRaw('volume_number IS NULL')->orderBy('volume_number')->orderBy('id')->get();
    }

    /** يراه الزائر الحالي؟ (المخفي يراه من يدير الكتب فقط) */
    public function visibleToViewer(): bool
    {
        return $this->is_published || (bool) auth()->user()?->canManageBooks();
    }

    protected $casts = [
        'is_published' => 'boolean',
        'featured_at' => 'datetime',
        'volume_number' => 'integer',
        'extraction_time' => 'float',
        'file_size' => 'integer',
        'pages_count' => 'integer',
        'rights_death_year' => 'integer',
        'publication_year' => 'integer',
        'hidden_chapters' => 'array',
        'rights_confirmed_at' => 'datetime',
    ];

    // ---------------------------------------------------------------------
    // حقوق النشر
    // ---------------------------------------------------------------------

    /** protected (الافتراضي) | public_domain | licensed */
    public const RIGHTS = ['protected', 'public_domain', 'licensed'];

    /** هل يُنشر النص الكامل (والترجمات) للعامة؟ الملخصات والنقاط والمقالات منشورة في كل الحالات */
    /** رمز لغة الكتاب الأصلية: المحددة للكتاب المترجم، وإلا لغة النص المرفوع */
    public function originalLanguageCode(): ?string
    {
        return \App\Support\Languages::code($this->original_language) ?? \App\Support\Languages::code($this->book_language);
    }

    /** اسم لغة الكتاب الأصلية بلغة الواجهة ("الروسية"، "Chinese") */
    public function originalLanguageName(?string $locale = null): ?string
    {
        return \App\Support\Languages::name($this->originalLanguageCode(), $locale);
    }

    public function fullTextPublic(): bool
    {
        return in_array($this->rights_status, ['public_domain', 'licensed'], true);
    }

    /**
     * من يرى النص الكامل (الأصلي، والترجمة الكاملة، والمحسّن): الجميع إن كان منشورًا للعامة،
     * وإلا رافع الكتاب والمدير العام فقط (لا كل من يملك صلاحية إدارة الكتب).
     */
    public function textVisibleTo(?User $user): bool
    {
        if ($this->fullTextPublic()) {
            return true;
        }
        if (! $user) {
            return false;
        }

        return $user->hasRole('super_admin') || (int) $this->user_id === (int) $user->id;
    }

    /** سنوات الحماية بعد وفاة آخر صاحب حق: 50 للكتب العربية، 70 لغيرها */
    public function protectionYears(): int
    {
        return in_array(strtolower((string) $this->book_language), ['ar', 'arabic'], true) ? 50 : 70;
    }

    /** آخر سنة تحت الحماية (تنتهي بنهايتها)، أو null إن لم تُعرف سنة الوفاة */
    public static function protectedUntilYear(?int $deathYear, ?string $language): ?int
    {
        if (! $deathYear) {
            return null;
        }

        return $deathYear + (in_array(strtolower((string) $language), ['ar', 'arabic'], true) ? 50 : 70);
    }

    public function protectedUntil(): ?int
    {
        return self::protectedUntilYear($this->rights_death_year, $this->book_language);
    }

    /** فصل لا يُنشر نصه حتى في كتاب ملك عام (مقدمة محقق حديث مثلًا) */
    public function isChapterHidden(int $number): bool
    {
        return in_array($number, array_map('intval', (array) $this->hidden_chapters), true);
    }

    /** معرّف الكتاب في روابط موقعه: الـ slug المقروء إن وُجد، وإلا المعرّف الداخلي */
    public function siteKey(): string
    {
        return $this->slug ?: $this->book_identify;
    }

    public function seoMetas(): HasMany
    {
        return $this->hasMany(SeoMeta::class);
    }

    public function covers(): HasMany
    {
        return $this->hasMany(BookCover::class);
    }

    /**
     * الغلاف المناسب للعرض: بلغة المحتوى المطلوبة، ثم الإنجليزي (أقرب لغة يفهمها قارئ لغة بلا غلاف)،
     * ثم بلغة الكتاب الأصلية، ثم أي غلاف.
     * يستعمل العلاقة المحمّلة مسبقًا إن وُجدت (صفحة المكتبة تحمّلها دفعة واحدة).
     */
    public function coverFor(?string $language, ?string $ownLanguage = null): ?BookCover
    {
        $covers = $this->relationLoaded('covers') ? $this->covers : $this->covers()->get();

        return $covers->firstWhere('language', $language)
            ?? $covers->firstWhere('language', 'English')
            ?? $covers->firstWhere('language', $ownLanguage)
            ?? $covers->sortBy('id')->first();
    }

    /**
     * علاقة مع المستخدم
     */
    public function categories(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'book_category')->orderBy('sort');
    }

    /** كل المرتبطين بالكتاب (مؤلفون ومترجمون) بترتيبهم */
    public function people(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Author::class, 'book_author')->withPivot('role', 'position')->orderBy('book_author.position');
    }

    /** المؤلفون (الدور author)؛ الإضافة عبر هذه العلاقة تضع الدور تلقائيًا */
    public function authors(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Author::class, 'book_author')->withPivotValue('role', 'author')
            ->withPivot('position')->orderBy('book_author.position');
    }

    public function translators(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Author::class, 'book_author')->withPivotValue('role', 'translator')
            ->withPivot('position')->orderBy('book_author.position');
    }

    /** مؤلفون اقترحهم الذكاء الاصطناعي ولم يُراجَعوا بعد */
    public function authorSuggestion(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(AuthorSuggestion::class);
    }

    /** تصنيفات اقترحها الذكاء الاصطناعي ولم تُراجَع بعد */
    public function categorySuggestion(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CategorySuggestion::class);
    }

    /** المستخدمون الذين ثبّتوا الكتاب (وصول سريع) */
    public function pinnedBy(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'book_pins')->withPivot('created_at');
    }

    public function isPinnedBy(?User $user): bool
    {
        return $user && \Illuminate\Support\Facades\DB::table('book_pins')->where('user_id', $user->id)->where('book_id', $this->id)->exists();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * علاقة مع معلومات الكتاب (للتوافق مع الكود الحالي)
     */
    public function bookInfo(): HasOne
    {
        return $this->hasOne(BookInfo::class);
    }

    /**
     * علاقة مع معلومات الكتب المتعددة حسب اللغة
     */
    public function bookInfos(): HasMany
    {
        return $this->hasMany(BookInfo::class);
    }

    /**
     * الحصول على معلومات الكتاب حسب اللغة
     */
    public function getBookInfoByLanguage($language = null)
    {
        if (!$language) {
            // إذا لم يتم تحديد اللغة، استخدم لغة المتصفح أو اللغة الافتراضية
            $language = LanguageHelper::getPreferredLanguage();
        }

        // التحقق من صحة اللغة
        if (!LanguageHelper::isValidLanguage($language)) {
            $language = LanguageHelper::getPreferredLanguage();
        }

        // البحث عن معلومات الكتاب باللغة المحددة
        $bookInfo = $this->bookInfos()
            ->where('language', $language)
            ->first();

        if ($bookInfo) {
            return $bookInfo;
        }

        // إذا لم يتم العثور على معلومات باللغة المحددة، ابحث عن اللغة الافتراضية
        $defaultLanguage = LanguageHelper::getPreferredLanguage();
        $defaultBookInfo = $this->bookInfos()
            ->where('language', $defaultLanguage)
            ->first();

        if ($defaultBookInfo) {
            return $defaultBookInfo;
        }

        // إذا لم يتم العثور على أي معلومات، ارجع أول مدخل متوفر
        return $this->bookInfos()->first();
    }

    /**
     * الحصول على جميع اللغات المتوفرة لمعلومات الكتاب
     */
    public function getAvailableBookInfoLanguages()
    {
        return $this->bookInfos()
            ->pluck('language')
            ->unique()
            ->values();
    }

    /**
     * علاقة مع النصوص المحسنة
     */
    public function enhancedTexts()
    {
        return $this->hasMany(EnhancedText::class);
    }

    /**
     * علاقة مع النصوص المترجمة
     */
    public function translatedTexts()
    {
        return $this->hasMany(TranslatedText::class);
    }

    /**
     * علاقة مع النصوص الملخصة
     */
    public function summarizedTexts()
    {
        return $this->hasMany(SummarizedText::class);
    }

    /**
     * علاقة مع مقالات المدونة
     */
    public function blogArticles()
    {
        return $this->hasMany(BlogArticle::class);
    }

    /**
     * أجزاء PDF الكتاب بعد تقسيمه (لقراءة النص بالذكاء الاصطناعي)
     */
    public function parts(): HasMany
    {
        return $this->hasMany(BookPart::class);
    }

    /** مسار ملف PDF الأصلي للكتاب على قرص public */
    public static function sourcePdfPath(string $bookIdentify): string
    {
        return "uploads/{$bookIdentify}.pdf";
    }

    /** هل للكتاب ملف PDF أصلي؟ (شرط لظهور "معالجة PDF") */
    public static function hasSourcePdf(string $bookIdentify): bool
    {
        return Storage::disk('books')->exists(self::sourcePdfPath($bookIdentify));
    }

    /** الملف النصي الأصلي (txt أو docx أو epub) لكتاب مستورد كنص، أو null */
    public static function sourceTextPath(string $bookIdentify): ?string
    {
        foreach (['docx', 'epub', 'txt'] as $ext) {
            if (Storage::disk('books')->exists("uploads/{$bookIdentify}.{$ext}")) {
                return "uploads/{$bookIdentify}.{$ext}";
            }
        }

        return null;
    }

    public static function hasSourceText(string $bookIdentify): bool
    {
        return self::sourceTextPath($bookIdentify) !== null;
    }
}

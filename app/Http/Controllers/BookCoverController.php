<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookCover;
use App\Services\BookSiteService;
use App\Services\LocalAiRelay;
use App\Services\Covers\CoverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/** صفحة أغلفة الكتاب: غلاف لكل لغة، بتصميم النموذج المحلي (الافتراضي) أو Claude أو Gemini أو بتصميم مجاني */
class BookCoverController extends Controller
{
    public function __construct(private BookSiteService $site, private CoverService $covers)
    {
    }

    public function show(string $bookIdentify): View
    {
        $book = $this->book($bookIdentify);
        $own = $this->site->normalizeLanguage($book->book_language) ?? 'Arabic';

        // لغات الكتاب المتاحة أولًا، ثم بقية اللغات المعروفة
        $languages = collect([$own])->merge($this->site->languages($book))->merge(array_keys($this->site->knownLanguages()))
            ->unique()->mapWithKeys(fn ($l) => [$l => $this->site->nativeName($l)]);

        return view('books.covers', [
            'book' => $book,
            'bookTitle' => $this->site->info($book, $own)?->title ?: $book->book_identify,
            'languages' => $languages,
            'defaultLanguage' => $own,
            'covers' => $book->covers()->orderBy('id')->get()->map(fn (BookCover $c) => $this->present($c)),
            'claudeReady' => (bool) config('services.anthropic.api_key'),
            'geminiReady' => (bool) config('services.gemini.api_key'),
            // النموذج المحلي: مضبوط، وعبر المرحّل يلزم أن يكون جهاز المعالجة متصلًا
            'localReady' => LocalAiRelay::mode() !== null,
            'localOnline' => LocalAiRelay::mode() !== 'relay' || app(LocalAiRelay::class)->isOnline(),
            // المظهر الاختياري
            'fonts' => collect(\App\Services\Covers\CoverFonts::all())->map(fn ($f) => ['label' => $f['label'], 'family' => $f['family'], 'arabic' => in_array('arabic', $f['scripts'], true)]),
            'fontsCss' => \App\Services\Covers\CoverFonts::previewCss(),
            'backgrounds' => \App\Services\Covers\CoverRenderer::BACKGROUNDS,
        ]);
    }

    public function store(Request $request, string $bookIdentify): JsonResponse
    {
        $book = $this->book($bookIdentify);

        $data = $request->validate([
            'language' => ['required', Rule::in(array_keys($this->site->knownLanguages()))],
            'source' => ['required', Rule::in(['local', 'claude', 'gemini', 'free'])],
            'part' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:300'],
        ] + self::styleRules());

        if ($data['source'] === 'claude' && ! config('services.anthropic.api_key')) {
            return response()->json(['message' => __('ANTHROPIC_API_KEY is not set')], 422);
        }
        if ($data['source'] === 'gemini' && ! config('services.gemini.api_key')) {
            return response()->json(['message' => 'GEMINI_API_KEY is not set'], 422);
        }
        if ($data['source'] === 'local' && LocalAiRelay::mode() === null) {
            return response()->json(['message' => __('The local model is not set up (LOCAL_AI_BASE_URL or LOCAL_AI_RELAY_TOKEN).')], 422);
        }

        try {
            $cover = $this->covers->generate($book, $data['language'], $data['source'], $data['part'] ?? null, $data['note'] ?? null, $data['style'] ?? []);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['cover' => $this->present($cover)]);
    }

    /** مظهر جديد لغلاف موجود (بلا إعادة تصميم) */
    public function restyle(Request $request, string $bookIdentify, int $cover): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $data = $request->validate(self::styleRules());

        try {
            $updated = $this->covers->restyle($book->covers()->findOrFail($cover), $data['style'] ?? []);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['cover' => $this->present($updated)]);
    }

    /** المظهر الاختياري: كل قيمة فارغة = تلقائي */
    private static function styleRules(): array
    {
        $fonts = array_keys(\App\Services\Covers\CoverFonts::all());

        return [
            'style' => ['nullable', 'array'],
            'style.background' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'style.title_font' => ['nullable', Rule::in($fonts)],
            'style.title_size' => ['nullable', 'integer', 'between:24,72'],
            'style.body_font' => ['nullable', Rule::in($fonts)],
            'style.body_size' => ['nullable', 'integer', 'between:70,150'],
            'style.frame' => ['nullable', Rule::in(\App\Services\Covers\CoverRenderer::FRAMES)],
            'style.frame_width' => ['nullable', 'integer', 'between:1,10'],
            'style.frame_inset' => ['nullable', 'integer', 'between:6,48'],
        ];
    }

    public function destroy(string $bookIdentify, int $cover): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $this->covers->delete($book->covers()->findOrFail($cover));

        return response()->json(['ok' => true]);
    }

    private function present(BookCover $c): array
    {
        return [
            'id' => $c->id,
            'language' => $c->language,
            'native' => $this->site->nativeName($c->language),
            'url' => $c->url(),
            'source' => $c->source,
            'cost' => ! in_array($c->source, ['free', 'local'], true) ? number_format($c->cost() * 100, 2) : null,
            'title' => $c->design['title'] ?? '',
            'style' => \App\Services\Covers\CoverRenderer::normalizeStyle((array) ($c->design['style'] ?? [])),
            'alt' => $c->alt(),
            'updated' => $c->updated_at?->diffForHumans(),
        ];
    }

    private function book(string $bookIdentify): Book
    {
        return Book::with('bookInfos')->where('book_identify', $bookIdentify)->firstOrFail();
    }
}

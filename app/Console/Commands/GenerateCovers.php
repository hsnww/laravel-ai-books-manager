<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Services\BookSiteService;
use App\Services\Covers\CoverService;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * أغلفة لعدة كتب دفعة واحدة، مثلًا:
 *   php artisan covers:generate --missing                       (مجاني، بلغة كل كتاب)
 *   php artisan covers:generate --source=claude --language=English --missing
 */
class GenerateCovers extends Command
{
    protected $signature = 'covers:generate
        {--source=free : claude أو gemini أو free}
        {--language= : لغة الغلاف (Arabic, English...)؛ الافتراضي لغة كل كتاب الأصلية}
        {--book=* : معرّف كتاب محدد (book_identify)، يمكن تكراره}
        {--missing : تخطي الكتب التي لها غلاف بهذه اللغة}';

    protected $description = 'Generate book covers (PNG 400x600) with Claude or the free designer';

    public function handle(BookSiteService $site, CoverService $covers): int
    {
        $source = $this->option('source');
        if (! in_array($source, ['claude', 'gemini', 'free'], true)) {
            $this->error('--source must be claude, gemini or free');

            return self::FAILURE;
        }

        $books = Book::with(['bookInfos', 'covers'])
            ->when($this->option('book'), fn ($q, $ids) => $q->whereIn('book_identify', $ids))
            ->orderBy('id')
            ->get();

        $done = 0;
        $failed = 0;
        foreach ($books as $book) {
            $language = $site->normalizeLanguage($this->option('language')) ?? $site->normalizeLanguage($book->book_language) ?? 'Arabic';

            if ($this->option('missing') && $book->covers->contains('language', $language)) {
                continue;
            }

            try {
                $cover = $covers->generate($book, $language, $source);
                $done++;
                $this->line(sprintf('✓ %s [%s] %s', $book->book_identify, $language, $cover->source !== 'free' ? sprintf('%.2f¢', $cover->cost() * 100) : 'free'));
            } catch (RuntimeException $e) {
                $failed++;
                $this->warn(sprintf('✗ %s [%s] %s', $book->book_identify, $language, $e->getMessage()));
            }
        }

        $this->info("Covers created: {$done}, failed: {$failed}");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

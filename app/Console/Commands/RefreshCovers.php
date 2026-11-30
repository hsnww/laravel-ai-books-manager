<?php

namespace App\Console\Commands;

use App\Models\BookCover;
use App\Services\Covers\CoverService;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * يعيد رسم الأغلفة المحفوظة من تصميمها (بلا Claude وبلا تكلفة):
 * لتطبيق تحسينات الرسم أو طريقة تسمية الملفات ونسخ WebP على الأغلفة القديمة.
 */
class RefreshCovers extends Command
{
    protected $signature = 'covers:refresh';

    protected $description = 'Re-render saved covers from their stored design (no AI calls)';

    public function handle(CoverService $covers): int
    {
        $failed = 0;

        foreach (BookCover::with('book')->orderBy('id')->get() as $cover) {
            try {
                $cover = $covers->rerender($cover);
                $this->line("✓ {$cover->path}");
            } catch (RuntimeException $e) {
                $failed++;
                $this->warn("✗ {$cover->path}: {$e->getMessage()}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

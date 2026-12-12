<?php

namespace Tests\Feature;

use App\Services\AiProcessorService;
use App\Services\ChapterSectionService;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * التقسيم الموضوعي المقترح: حدود النافذة، وتنقية حدود النموذج، ومتابعة النافذة التالية.
 */
class ChapterSectionTest extends TestCase
{
    /** فقرات من 100 كلمة */
    private function paragraphs(int $count): array
    {
        return array_map(fn ($i) => ['t' => "p{$i} " . str_repeat('word ', 99)], range(0, $count - 1));
    }

    private function service(string|array ...$replies): ChapterSectionService
    {
        $ai = Mockery::mock(AiProcessorService::class);
        $ai->shouldReceive('useProvider')->andReturnSelf();
        $ai->shouldReceive('completeLight')->andReturnValues(array_map(
            fn ($r) => is_string($r) ? ['success' => true, 'text' => $r] : $r,
            $replies,
        ));

        return new ChapterSectionService($ai);
    }

    public function test_last_window_keeps_only_valid_boundaries(): void
    {
        // الحد الأدنى للقسم 0.4 × 1500 = 600 كلمة = 6 فقرات
        $reply = json_encode([
            ['start' => 0, 'title' => 'Opening'],
            ['start' => 10, 'title' => 'A'],
            ['start' => 12, 'title' => 'Too close'],
            ['start' => 25, 'title' => 'B'],
            ['start' => 37, 'title' => 'Too close to the end'],
            ['start' => 99, 'title' => 'Outside'],
        ]);

        $result = $this->service("```json\n{$reply}\n```")->window($this->paragraphs(40), 0, 40, 1500, 'English', 'gemini');

        $this->assertSame([
            ['start' => 0, 'title' => 'Opening'],
            ['start' => 10, 'title' => 'A'],
            ['start' => 25, 'title' => 'B'],
        ], $result['sections']);
        $this->assertNull($result['next']);
    }

    public function test_next_window_starts_at_the_last_boundary(): void
    {
        // 8 × 1500 = 12000 كلمة: النافذة 120 فقرة من فصل طوله 400
        $reply = json_encode([
            ['start' => 0, 'title' => 'Opening'],
            ['start' => 30, 'title' => 'A'],
            ['start' => 60, 'title' => 'B'],
            ['start' => 100, 'title' => 'Cut by the window'],
        ]);

        $result = $this->service($reply)->window($this->paragraphs(400), 0, 400, 1500, 'English', 'claude');

        $this->assertSame([0, 30, 60], array_column($result['sections'], 'start'));
        $this->assertSame(100, $result['next']);
        $this->assertFalse($result['continued']);
    }

    public function test_window_without_boundary_continues_the_same_section(): void
    {
        $result = $this->service(json_encode([['start' => 200, 'title' => 'Same section']]))
            ->window($this->paragraphs(400), 200, 400, 1500, 'English', 'gemini', 'Earlier', true);

        $this->assertSame([], $result['sections']); // متابعة: بداية النافذة ليست قسمًا جديدًا
        $this->assertSame(320, $result['next']);
        $this->assertTrue($result['continued']);
    }

    public function test_unreadable_reply_is_retried_once_then_fails(): void
    {
        $service = $this->service('not json', 'still not json');

        $this->expectException(RuntimeException::class);
        $service->window($this->paragraphs(40), 0, 40, 1500, 'English', 'gemini');
    }

    public function test_provider_errors_are_not_retried(): void
    {
        $service = $this->service(['success' => false, 'error' => 'API key invalid']);

        $this->expectExceptionMessage('API key invalid');
        $service->window($this->paragraphs(40), 0, 40, 1500, 'English', 'gemini');
    }
}

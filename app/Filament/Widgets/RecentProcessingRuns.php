<?php

namespace App\Filament\Widgets;

use App\Models\ProcessingRun;
use App\Support\AdminBookInfo;
use App\Support\ProcessingHealth;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Carbon;

/** آخر التشغيلات: النشطة أولًا، وحالتها وتقدمها، والمتعثرة (بلا نشاط منذ 30 دقيقة) بالأحمر */
class RecentProcessingRuns extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $pollingInterval = '30s';

    /** آخر نشاط للتشغيلات المعروضة في الصفحة (يُحسب مرة لكل عرض) */
    private ?\Illuminate\Support\Collection $activity = null;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('manage-books');
    }

    protected function getTableHeading(): string
    {
        return __('Processing runs');
    }

    public static function statusLabels(): array
    {
        return [
            'queued' => __('Queued'),
            'running' => __('Running'),
            'paused' => __('Paused'),
            'done' => __('Done'),
            'failed' => __('Failed'),
            'cancelled' => __('Cancelled'),
            'stalled' => __('No progress'),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(ProcessingRun::query()->with('book.bookInfos')
                ->orderByRaw("CASE WHEN status IN ('queued', 'running', 'paused') THEN 0 ELSE 1 END")
                ->latest('updated_at'))
            ->defaultPaginationPageOption(5)
            ->paginationPageOptions([5, 10, 25])
            ->columns([
                Tables\Columns\TextColumn::make('book_title')->label(__('Book'))
                    ->state(fn (ProcessingRun $run) => $run->book
                        ? (AdminBookInfo::display($run->book)?->title ?? $run->book->book_identify)
                        : '#' . $run->book_id)
                    ->limit(60)->wrap(),
                Tables\Columns\TextColumn::make('provider')->label(__('Assistant'))->badge()->color('gray')
                    ->formatStateUsing(fn ($state) => match ($state) { 'claude' => 'Claude', 'gemini' => 'Gemini', 'local' => __('Local'), default => $state }),
                Tables\Columns\TextColumn::make('health')->label(__('Status'))->badge()
                    ->state(fn (ProcessingRun $run) => $this->stalled($run) ? 'stalled' : $run->status)
                    ->formatStateUsing(fn ($state) => self::statusLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'running' => 'info', 'queued' => 'gray', 'paused' => 'warning', 'done' => 'success',
                        'failed', 'stalled' => 'danger', default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('progress')->label(__('Progress'))
                    ->state(function (ProcessingRun $run) {
                        $finished = $run->tasks_done + $run->tasks_failed + $run->tasks_skipped;
                        $percent = $run->tasks_total ? (int) floor($finished * 100 / $run->tasks_total) : 0;

                        return "{$finished} / {$run->tasks_total} ({$percent}%)";
                    }),
                Tables\Columns\TextColumn::make('tasks_failed')->label(__('Failed'))
                    ->color(fn ($state) => $state ? 'danger' : 'gray'),
                Tables\Columns\TextColumn::make('last_activity')->label(__('Last activity'))
                    ->state(fn (ProcessingRun $run) => $this->lastActivity($run)?->diffForHumans()),
            ])
            ->recordUrl(fn (ProcessingRun $run) => $run->book
                ? route('book-batch.run', [$run->book->book_identify, $run->id])
                : null)
            ->emptyStateHeading(__('No processing runs yet'));
    }

    private function lastActivity(ProcessingRun $run): ?Carbon
    {
        $this->activity ??= ProcessingHealth::lastActivity(collect($this->getTableRecords()->items()));

        return $this->activity[$run->id] ?? $run->updated_at;
    }

    private function stalled(ProcessingRun $run): bool
    {
        return ProcessingHealth::isStalled($run, $this->lastActivity($run));
    }
}

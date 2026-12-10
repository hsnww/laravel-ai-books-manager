<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\CommentResource;
use App\Filament\Resources\ContactMessageResource;
use App\Filament\Resources\RatingResource;
use App\Models\Comment;
use App\Models\ContactMessage;
use App\Models\Rating;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** صندوق الوارد: رسائل التواصل الجديدة، والتعليقات بانتظار المراجعة، وتقييمات الأسبوع */
class Inbox extends StatsOverviewWidget
{
    protected static ?int $sort = 4;

    protected static ?string $pollingInterval = '120s';

    public static function canView(): bool
    {
        return ContactMessageResource::canViewAny() || CommentResource::canViewAny() || RatingResource::canViewAny();
    }

    protected function getHeading(): ?string
    {
        return __('Inbox');
    }

    protected function getStats(): array
    {
        $stats = [];

        if (ContactMessageResource::canViewAny()) {
            $new = ContactMessage::where('status', 'new')->count();
            $stats[] = Stat::make(__('New messages'), $new)
                ->description(__('Contact messages not read yet'))
                ->descriptionIcon('heroicon-m-arrow-top-right-on-square')
                ->icon('heroicon-o-envelope')
                ->color($new ? 'warning' : 'gray')
                ->url(ContactMessageResource::getUrl('index', ['tableFilters' => ['status' => ['value' => 'new']]]));
        }

        if (CommentResource::canViewAny()) {
            $pending = Comment::where('status', 'pending')->count();
            $stats[] = Stat::make(__('Comments to review'), $pending)
                ->description(__('Waiting for approval'))
                ->descriptionIcon('heroicon-m-arrow-top-right-on-square')
                ->icon('heroicon-o-chat-bubble-left-right')
                ->color($pending ? 'warning' : 'gray')
                ->url(CommentResource::getUrl('index', ['tableFilters' => ['status' => ['value' => 'pending']]]));
        }

        if (RatingResource::canViewAny()) {
            $week = Rating::where('created_at', '>', now()->subWeek());
            $count = (clone $week)->count();
            $avg = $count ? round((float) (clone $week)->avg('stars'), 1) : null;
            $stats[] = Stat::make(__('Ratings this week'), $count)
                ->description($avg !== null ? __('Average :stars stars', ['stars' => $avg]) : __('None'))
                ->descriptionIcon('heroicon-m-star')
                ->icon('heroicon-o-star')
                ->color($count ? 'success' : 'gray')
                ->url(RatingResource::getUrl('index'));
        }

        return $stats;
    }
}

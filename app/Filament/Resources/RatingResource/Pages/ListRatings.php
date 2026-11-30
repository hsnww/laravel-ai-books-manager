<?php

namespace App\Filament\Resources\RatingResource\Pages;

use App\Filament\Resources\RatingResource;
use App\Models\Rating;
use Filament\Resources\Pages\ListRecords;

class ListRatings extends ListRecords
{
    protected static string $resource = RatingResource::class;

    public function getSubheading(): ?string
    {
        $all = Rating::selectRaw('COUNT(*) AS n, AVG(stars) AS avg')->first();

        return $all->n
            ? __(':count ratings, average :average of 5.', ['count' => $all->n, 'average' => number_format((float) $all->avg, 1)])
            : __('No ratings yet.');
    }
}

<?php

namespace App\Filament\Resources\CommentResource\Pages;

use App\Filament\Resources\CommentResource;
use App\Models\Comment;
use Filament\Resources\Pages\ListRecords;

class ListComments extends ListRecords
{
    protected static string $resource = CommentResource::class;

    public function getSubheading(): ?string
    {
        return Comment::requiresApproval()
            ? __('New comments wait here until you publish them (Site settings).')
            : __('New comments are published immediately (Site settings). Hide or delete any of them here.');
    }
}

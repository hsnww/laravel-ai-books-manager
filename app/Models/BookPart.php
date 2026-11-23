<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookPart extends Model
{
    protected $fillable = [
        'book_id', 'number', 'title', 'start_page', 'end_page',
        'pdf_path', 'text_path', 'versions', 'status', 'engine', 'pages_done', 'error',
        'model', 'input_tokens', 'output_tokens',
    ];

    protected $casts = [
        'number' => 'integer',
        'start_page' => 'integer',
        'end_page' => 'integer',
        'pages_done' => 'integer',
        'input_tokens' => 'integer',
        'output_tokens' => 'integer',
        'versions' => 'array',
    ];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function pageCount(): int
    {
        return $this->end_page - $this->start_page + 1;
    }

    /** اسم الملف دون امتداد: 0003_عنوان_الفصل */
    public function baseName(): string
    {
        $title = preg_replace('/[^\p{L}\p{N}\-]+/u', '_', $this->title);
        $title = trim(preg_replace('/_+/', '_', $title), '_') ?: 'part';

        return sprintf('%04d_%s', $this->number, mb_substr($title, 0, 80));
    }
}

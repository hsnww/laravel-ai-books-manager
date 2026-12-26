<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * مؤلفو الكتاب ومترجموه كما حددهم الذكاء الاصطناعي وWikidata، تنتظر اعتماد المدير.
 * people: [{role, author_id, qid, names, birth_year, death_year, birth_year_hijri, death_year_hijri, nationality, language}]
 */
class AuthorSuggestion extends Model
{
    protected $primaryKey = 'book_id';

    public $incrementing = false;

    protected $fillable = ['book_id', 'people', 'provider'];

    protected $casts = ['people' => 'array'];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /** وصف قصير لكل شخص للجدول: "ابن خلدون (موجود)" أو "ابن خلدون (جديد) · مترجم" */
    public function labels(): array
    {
        return collect((array) $this->people)->map(function (array $p) {
            $name = $p['names']['Arabic'] ?? $p['names']['English'] ?? collect($p['names'] ?? [])->first() ?? '?';
            $state = ! empty($p['author_id']) ? __('existing') : __('new');
            $role = ($p['role'] ?? 'author') === 'translator' ? ' · ' . __('translator') : '';

            return "{$name} ({$state}){$role}";
        })->all();
    }
}

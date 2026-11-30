<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** تصنيف كتب (اقتصاد، تاريخ، أدب...) باسم لكل لغة واجهة */
class Category extends Model
{
    protected $fillable = ['slug', 'names', 'icon', 'sort'];

    protected $casts = ['names' => 'array'];

    public function books(): BelongsToMany
    {
        return $this->belongsToMany(Book::class, 'book_category');
    }

    /** الاسم بلغة الواجهة، ثم الإنجليزية، ثم العربية، ثم الرمز */
    public function name(?string $locale = null): string
    {
        $names = (array) $this->names;
        $locale ??= app()->getLocale();

        return $names[$locale] ?? $names['en'] ?? $names['ar'] ?? $this->slug;
    }

    public static function ordered()
    {
        return static::orderBy('sort')->orderBy('id');
    }
}

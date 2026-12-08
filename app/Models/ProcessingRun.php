<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** تشغيلة معالجة دفعية لكتاب: أنواع × لغات، مقسمة إلى مهام في الطابور */
class ProcessingRun extends Model
{
    protected $fillable = [
        'book_id', 'provider', 'types', 'primary_language', 'languages', 'files', 'options', 'skip_existing',
        'status', 'tasks_total', 'tasks_done', 'tasks_failed', 'tasks_skipped',
        'estimated_cost', 'actual_cost', 'input_tokens', 'output_tokens', 'created_by', 'finished_at',
    ];

    protected $casts = [
        'types' => 'array',
        'languages' => 'array',
        'files' => 'array',
        'options' => 'array',
        'skip_existing' => 'boolean',
        'estimated_cost' => 'float',
        'actual_cost' => 'float',
        'finished_at' => 'datetime',
    ];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProcessingTask::class, 'run_id');
    }

    /** كل اللغات: الأساسية أولًا */
    public function allLanguages(): array
    {
        return array_values(array_unique(array_merge([$this->primary_language], (array) $this->languages)));
    }

    /** لم تنته بعد (الموقوفة مؤقتًا منها: تُستأنف) */
    public function isActive(): bool
    {
        return in_array($this->status, ['queued', 'running', 'paused'], true);
    }

    public function isPaused(): bool
    {
        return $this->status === 'paused';
    }
}

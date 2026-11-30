<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * وحدة عمل واحدة: نوع واحد، بلغة واحدة، على مدخل واحد.
 * input_kind: chapter (نص فصل) | opening (بداية الكتاب) | summaries (ملخصات الفصول) | translate_of (ترجمة مُخرج أساسي)
 */
class ProcessingTask extends Model
{
    public const FINISHED = ['done', 'failed', 'skipped', 'cancelled'];

    protected $fillable = [
        'run_id', 'type', 'language', 'input_kind', 'original_file', 'input_files', 'depends_on',
        'status', 'attempts', 'error', 'input_tokens', 'output_tokens', 'cost', 'started_at', 'finished_at',
    ];

    protected $casts = [
        'input_files' => 'array',
        'cost' => 'float',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(ProcessingRun::class, 'run_id');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(self::class, 'depends_on');
    }

    public function isFinished(): bool
    {
        return in_array($this->status, self::FINISHED, true);
    }
}

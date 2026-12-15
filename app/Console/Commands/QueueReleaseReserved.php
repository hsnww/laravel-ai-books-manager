<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * يعيد رسائل طابور محجوزة إلى الانتظار فورًا. للنشر: بعد إيقاف كل عمّال الطابور
 * (deploy/replace-workers.sh)، فرسالة العامل الموقوف بالقوة كانت تبقى محجوزة حتى
 * retry_after (32 دقيقة) قبل أن يأخذها عامل آخر.
 *
 * لا يُشغَّل وعمّال هذا الطابور يعملون: تُعطى رسالتهم الجارية لعامل ثانٍ فتُعالج مرتين.
 */
class QueueReleaseReserved extends Command
{
    protected $signature = 'queue:release-reserved {queue : The queue name, e.g. ai-local}';

    protected $description = 'Release reserved jobs of a queue whose workers are all stopped';

    public function handle(): int
    {
        $queue = (string) $this->argument('queue');

        $released = DB::table(config('queue.connections.database.table', 'jobs'))
            ->where('queue', $queue)
            ->whereNotNull('reserved_at')
            ->update(['reserved_at' => null]);

        $this->info("Released {$released} reserved job(s) on [{$queue}].");

        return self::SUCCESS;
    }
}

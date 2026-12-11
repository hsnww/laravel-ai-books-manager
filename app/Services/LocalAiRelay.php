<?php

namespace App\Services;

use App\Models\AiRelayRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * المرحّل إلى النموذج المحلي، للإنتاج حيث لا يصل الموقع إلى جهاز المعالجة:
 *   1) عامل الطابور يضع طلب chat/completions في ai_relay_requests وينتظر.
 *   2) جهاز المعالجة (tools/ai-relay-worker.ps1) يسحب الطلب عبر HTTPS، ويرسله إلى Ollama عنده،
 *      ويعيد جوابه كما هو.
 *   3) العامل يفسّر الجواب بالكود نفسه الذي يفسّر الاتصال المباشر، ثم يحفظ المخرج كالمعتاد.
 * الجهاز لا يكتب إلا في هذا الجدول.
 */
class LocalAiRelay
{
    private const HEARTBEAT_KEY = 'ai-relay:last-seen';

    /** الجهاز متصل إن سأل عن طلب خلال هذه المدة (يسأل كل بضع ثوانٍ حين يكون بلا عمل) */
    private const ONLINE_SECONDS = 90;

    /** طلب محجوز أطول من هذا: نام الجهاز أو انقطع، فيعود للانتظار */
    private const CLAIM_MINUTES = 15;

    /** الطلبات المنتهية تُحذف بعد هذه المدة (فيها نصوص الفصول) */
    private const KEEP_HOURS = 48;

    /** حدود جسم الجواب المقبول من الجهاز */
    public const MAX_RESPONSE_BYTES = 1_000_000;

    /** direct: الموقع يصل إلى Ollama مباشرة (التطوير)، relay: الجهاز يسحب الطلبات (الإنتاج)، null: غير مضبوط */
    public static function mode(): ?string
    {
        return match (true) {
            (bool) config('services.local_ai.base_url') => 'direct',
            (bool) config('services.local_ai.relay_token') => 'relay',
            default => null,
        };
    }

    public function heartbeat(): void
    {
        Cache::put(self::HEARTBEAT_KEY, now()->timestamp, now()->addDay());
    }

    public function lastSeen(): ?Carbon
    {
        $ts = Cache::get(self::HEARTBEAT_KEY);

        return $ts ? Carbon::createFromTimestamp($ts) : null;
    }

    /** متصل: سأل عن طلب مؤخرًا، أو يعالج طلبًا الآن (التوليد الطويل لا يرسل نبضات) */
    public function isOnline(): bool
    {
        $seen = $this->lastSeen();
        if ($seen && $seen->gt(now()->subSeconds(self::ONLINE_SECONDS))) {
            return true;
        }

        return AiRelayRequest::where('status', 'claimed')->where('claimed_at', '>', now()->subMinutes(self::CLAIM_MINUTES))->exists();
    }

    public function pendingCount(): int
    {
        return AiRelayRequest::where('status', 'pending')->count();
    }

    /**
     * يضع الطلب وينتظر جواب الجهاز.
     *
     * @return array{status: ?int, body: ?string, error: ?string}  status/body من Ollama، أو error (انقطاع/مهلة)
     */
    public function send(array $payload, int $waitSeconds): array
    {
        $request = AiRelayRequest::create(['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'status' => 'pending']);
        // بأكثر من عامل ينتظر الطلب دوره خلف طلب يعالجه الجهاز، فلا تبدأ مهلة المعالجة إلا عند السحب.
        // قبل السحب: مهلة مضاعفة (طلب واحد أمامه على الأكثر)، وإلا فالجهاز غير متصل
        $deadline = microtime(true) + 2 * $waitSeconds;
        $claimSeen = false;

        while (microtime(true) < $deadline) {
            $this->pause($request);
            $request->refresh();
            if (! $claimSeen && $request->status === 'claimed') {
                $claimSeen = true;
                $deadline = microtime(true) + $waitSeconds;
            }
            if ($request->status === 'done') {
                return ['status' => $request->http_status, 'body' => $request->response, 'error' => null];
            }
            if ($request->status === 'failed') {
                return ['status' => null, 'body' => null, 'error' => $request->error ?: 'unknown error'];
            }
        }

        // تحديث مشروط: إن وصل الجواب في اللحظة نفسها نأخذه
        $expired = AiRelayRequest::where('id', $request->id)->whereIn('status', ['pending', 'claimed'])
            ->update(['status' => 'expired', 'finished_at' => now()]);
        if (! $expired) {
            $request->refresh();
            if ($request->status === 'done') {
                return ['status' => $request->http_status, 'body' => $request->response, 'error' => null];
            }
        }

        return ['status' => null, 'body' => null, 'error' => $request->status === 'claimed' || $request->claimed_at
            ? "لم يُكمل جهاز المعالجة الطلب خلال {$waitSeconds} ثانية"
            : 'جهاز المعالجة غير متصل (لم يسحب الطلب)'];
    }

    /** أقدم طلب منتظر، محجوزًا لهذا الجهاز (لا يُعطى لجهازين) */
    public function claim(): ?AiRelayRequest
    {
        $this->heartbeat();
        $this->housekeeping();

        return DB::transaction(function () {
            $request = AiRelayRequest::where('status', 'pending')->orderBy('id')->lockForUpdate()->first();
            $request?->update(['status' => 'claimed', 'claimed_at' => now()]);

            return $request;
        });
    }

    /** جواب Ollama (حالة HTTP وجسمه) أو خطأ الجهاز. false إن لم يكن الطلب محجوزًا (انتهت مهلته مثلًا) */
    public function submit(int $id, ?int $status, ?string $body, ?string $error): bool
    {
        $this->heartbeat();

        return (bool) AiRelayRequest::where('id', $id)->where('status', 'claimed')->update($error !== null
            ? ['status' => 'failed', 'error' => mb_substr($error, 0, 1000), 'finished_at' => now()]
            : ['status' => 'done', 'http_status' => $status, 'response' => $body, 'finished_at' => now()]);
    }

    /** انتظار قصير بين فحصين (الاختبارات تستبدله) */
    protected function pause(AiRelayRequest $request): void
    {
        usleep(1_000_000);
    }

    private function housekeeping(): void
    {
        AiRelayRequest::where('status', 'claimed')->where('claimed_at', '<', now()->subMinutes(self::CLAIM_MINUTES))
            ->update(['status' => 'pending', 'claimed_at' => null]);
        AiRelayRequest::whereIn('status', ['done', 'failed', 'expired'])->where('updated_at', '<', now()->subHours(self::KEEP_HOURS))
            ->delete();
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LocalAiRelay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * واجهة جهاز المعالجة (tools/ai-relay-worker.ps1). الجهاز يتصل بالموقع، لا العكس.
 * كل الطلبات بمفتاح LOCAL_AI_RELAY_TOKEN، وبلا مفتاح مضبوط تُغلق الواجهة كلها (404).
 * الأجسام خام (لا JSON داخل JSON): الطلب يُعطى كما يُرسل إلى Ollama، والجواب يعود كما أرسله Ollama.
 */
class AiRelayController extends Controller
{
    public function __construct(private LocalAiRelay $relay)
    {
    }

    /** نبضة اتصال: يرد بعدد الطلبات المنتظرة */
    public function heartbeat(Request $request): JsonResponse
    {
        $this->authorizeMachine($request);
        $this->relay->heartbeat();

        return response()->json(['pending' => $this->relay->pendingCount()]);
    }

    /** أقدم طلب منتظر: جسمه (JSON لـ Ollama) والمعرّف في الترويسة X-Relay-Id، أو 204 إن لم يوجد */
    public function claim(Request $request): Response
    {
        $this->authorizeMachine($request);
        $job = $this->relay->claim();
        if (! $job) {
            return response('', 204);
        }

        return response($job->payload, 200, ['Content-Type' => 'application/json; charset=utf-8', 'X-Relay-Id' => (string) $job->id]);
    }

    /**
     * نتيجة طلب محجوز: جسم جواب Ollama كما هو مع حالته في X-Ollama-Status،
     * أو X-Relay-Error (بترميز URL) حين لم يصل الجهاز إلى Ollama.
     */
    public function result(Request $request, int $id): JsonResponse
    {
        $this->authorizeMachine($request);
        $body = $request->getContent();
        if (strlen($body) > LocalAiRelay::MAX_RESPONSE_BYTES) {
            return response()->json(['error' => 'response too large'], 413);
        }
        $error = $request->header('X-Relay-Error');
        $status = $request->header('X-Ollama-Status');
        if ($error === null && ! ctype_digit((string) $status)) {
            return response()->json(['error' => 'X-Ollama-Status or X-Relay-Error required'], 422);
        }

        $accepted = $this->relay->submit($id, $error === null ? (int) $status : null, $error === null ? $body : null,
            $error === null ? null : rawurldecode($error));

        // طلب لم يعد محجوزًا (انتهت مهلته عند الموقع): يتجاهله الجهاز ويكمل
        return $accepted ? response()->json(['ok' => true]) : response()->json(['error' => 'request is not claimed'], 409);
    }

    private function authorizeMachine(Request $request): void
    {
        $token = (string) config('services.local_ai.relay_token');
        if ($token === '') {
            abort(404);
        }
        if (! hash_equals($token, (string) $request->bearerToken())) {
            Log::warning('AI relay: rejected token', ['ip' => $request->ip()]);
            abort(401);
        }
    }
}

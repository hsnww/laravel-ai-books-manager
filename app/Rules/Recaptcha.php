<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Google reCAPTCHA v3 (غير مرئي): يتحقق من رمز النموذج عند Google، ومن أن الإجراء مطابق
 * والدرجة لا تقل عن الحد (RECAPTCHA_MIN_SCORE، 0.5 افتراضيًا).
 *
 *  - بلا مفاتيح (التطوير المحلي): يمر دائمًا، وتبقى حماية SpamGuard.
 *  - تعذّر الوصول إلى Google من الخادم: يمر (لا نغلق الموقع على القراء بسبب عطل خارجي)، ويُسجَّل.
 *
 * الاستعمال: 'g-recaptcha-response' => [new Recaptcha('contact')]
 */
class Recaptcha implements ValidationRule
{
    /** يعمل حتى لو غاب الحقل (البرنامج الآلي لا يرسله أصلًا) */
    public bool $implicit = true;

    public function __construct(private string $action)
    {
    }

    public static function enabled(): bool
    {
        return filled(config('services.recaptcha.site_key')) && filled(config('services.recaptcha.secret_key'));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::enabled()) {
            return;
        }

        if (! is_string($value) || $value === '') {
            $fail(__('The security check did not complete. Reload the page and try again.'));

            return;
        }

        try {
            $result = Http::asForm()->timeout(8)->post('https://www.google.com/recaptcha/api/siteverify', [
                'secret' => config('services.recaptcha.secret_key'),
                'response' => $value,
                'remoteip' => request()->ip(),
            ])->json();
        } catch (Throwable $e) {
            Log::warning('reCAPTCHA verify unreachable: ' . $e->getMessage());

            return;
        }

        $ok = ($result['success'] ?? false)
            && ($result['action'] ?? null) === $this->action
            && (float) ($result['score'] ?? 0) >= (float) config('services.recaptcha.min_score', 0.5);

        if (! $ok) {
            Log::info('reCAPTCHA rejected', ['action' => $this->action, 'score' => $result['score'] ?? null, 'errors' => $result['error-codes'] ?? null]);
            $fail(__('The security check did not pass. Try again, or contact us if this keeps happening.'));
        }
    }
}

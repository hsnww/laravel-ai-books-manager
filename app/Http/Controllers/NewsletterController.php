<?php

namespace App\Http\Controllers;

use App\Jobs\SyncNewsletterSubscriberJob;
use App\Mail\NewsletterConfirmation;
use App\Models\NewsletterSubscriber;
use App\Services\BookSiteService;
use App\Support\SpamGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * القائمة البريدية بلغة يختارها القارئ، بتأكيد مزدوج:
 * الاشتراك ← رسالة تأكيد بلغة الواجهة ← الضغط على الرابط ← الإضافة إلى قائمة اللغة في Brevo.
 */
class NewsletterController extends Controller
{
    /** لغات النشرة (config/site.php) مع أسمائها بلغاتها: ['Arabic' => 'العربية', ...] */
    public static function languages(): array
    {
        $site = app(BookSiteService::class);

        return collect(config('site.newsletter_languages', ['Arabic', 'English']))
            ->mapWithKeys(fn ($l) => [$l => $site->nativeName($l)])->all();
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('newsletter', [
            'email' => ['required', 'email', 'max:190'],
            'language' => ['required', Rule::in(array_keys(self::languages()))],
            'source' => ['nullable', 'string', 'max:40'],
            'g-recaptcha-response' => [new \App\Rules\Recaptcha('newsletter')],
        ]);

        $back = fn (string $status) => redirect()->to(url()->previous() . '#newsletter')->with('newsletter_status', $status);

        if (SpamGuard::isBot($request, 'newsletter')) {
            return $back('check_email');
        }

        $email = mb_strtolower(trim($data['email']));
        $subscriber = NewsletterSubscriber::firstOrNew(['email' => $email]);

        // مؤكَّد من قبل باللغة نفسها: لا رسالة جديدة
        if ($subscriber->exists && $subscriber->status === 'confirmed' && $subscriber->language === $data['language']) {
            return $back('already');
        }

        // تغيير اللغة أو إعادة الاشتراك: يحتاج تأكيدًا جديدًا
        $subscriber->fill([
            'language' => $data['language'],
            'locale' => app()->getLocale(),
            'status' => 'pending',
            'source' => $data['source'] ?? 'footer',
            'ip' => $request->ip(),
        ])->save();

        try {
            Mail::to($email)->locale(app()->getLocale())
                ->send(new NewsletterConfirmation($subscriber, self::languages()[$data['language']]));
        } catch (Throwable $e) {
            Log::warning('Newsletter confirmation failed: ' . $e->getMessage());

            return $back('error');
        }

        return $back('check_email');
    }

    /** رابط التأكيد الموقّع من البريد */
    public function confirm(Request $request, NewsletterSubscriber $subscriber): View
    {
        // صفحة التأكيد بلغة الواجهة التي اشترك منها
        if (in_array($subscriber->locale, ['ar', 'en'], true)) {
            app()->setLocale($subscriber->locale);
        }

        if ($subscriber->status !== 'confirmed') {
            $subscriber->update(['status' => 'confirmed', 'confirmed_at' => now(), 'ip' => $request->ip()]);
            SyncNewsletterSubscriberJob::dispatch($subscriber->id);
        }

        return view('pages.newsletter-confirmed', [
            'languageName' => self::languages()[$subscriber->language] ?? $subscriber->language,
        ]);
    }
}

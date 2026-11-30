<?php

namespace App\Http\Controllers;

use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\User;
use App\Support\SpamGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

/** صفحة "تواصل معنا": تُحفظ الرسالة في لوحة التحكم ويصل الإدارة إشعار بالبريد */
class ContactController extends Controller
{
    public function show(): View
    {
        return view('pages.contact');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'subject' => ['nullable', 'string', 'max:190'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'g-recaptcha-response' => [new \App\Rules\Recaptcha('contact')],
        ]);
        unset($data['g-recaptcha-response']);

        // البرنامج الآلي يرى نجاحًا ولا يُحفظ شيء
        if (SpamGuard::isBot($request, 'contact')) {
            return redirect()->route('contact')->with('contact_sent', true);
        }

        $message = ContactMessage::create($data + [
            'locale' => app()->getLocale(),
            'user_id' => $request->user()?->id,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);

        // الإشعار: بريد التواصل في الإعدادات، وإلا أول مدير عام
        $to = config('site.contact_email') ?: User::role('super_admin')->value('email');
        if ($to) {
            try {
                Mail::to($to)->locale('ar')->send(new ContactMessageReceived($message));
            } catch (Throwable $e) {
                // الرسالة محفوظة في لوحة التحكم حتى لو تعذّر البريد
                Log::warning('Contact notification failed: ' . $e->getMessage());
            }
        }

        return redirect()->route('contact')->with('contact_sent', true);
    }
}

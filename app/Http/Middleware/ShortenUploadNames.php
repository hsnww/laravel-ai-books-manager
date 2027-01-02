<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * الرفع المؤقت في Livewire يحفظ الاسم الأصلي داخل اسم الملف بترميز base64، فاسم عربي من نحو 80 حرفًا
 * يتجاوز حد نظام الملفات (255 بايت) ويفشل رفعه. يُقصّر الاسم من وسطه، فيبقى رقم الجزء في آخره.
 */
class ShortenUploadNames
{
    private const MAX_BYTES = 150;

    private const TAIL_BYTES = 40;

    public function handle(Request $request, Closure $next): Response
    {
        $files = $request->file('files');
        $short = is_array($files) ? array_map(fn ($f) => $f instanceof UploadedFile ? $this->shorten($f) : $f, $files) : $files;
        if ($short !== $files) {
            $request->files->set('files', $short);
            // الطلب يحفظ ملفاته بعد أول قراءة: نسخة جديدة منه تقرأ الأسماء المقصّرة
            $request = Request::createFrom($request, new Request());
            app()->instance('request', $request);
        }

        return $next($request);
    }

    public static function shortName(string $name): string
    {
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $stem = $extension === '' ? $name : substr($name, 0, -strlen($extension) - 1);
        if (strlen($stem) <= self::MAX_BYTES) {
            return $name;
        }

        // mb_strcut لا يقطع حرفًا من وسطه
        $head = mb_strcut($stem, 0, self::MAX_BYTES - self::TAIL_BYTES - 3, 'UTF-8');
        $tail = mb_strcut($stem, strlen($stem) - self::TAIL_BYTES, null, 'UTF-8');

        return rtrim($head) . '…' . ltrim($tail) . ($extension === '' ? '' : ".{$extension}");
    }

    private function shorten(UploadedFile $file): UploadedFile
    {
        $name = self::shortName($file->getClientOriginalName());

        return $name === $file->getClientOriginalName() || ! $file->isValid()
            ? $file
            : new UploadedFile($file->getPathname(), $name, $file->getClientMimeType(), $file->getError(), app()->runningUnitTests());
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * يعرض ملفات الكتب الخاصة (قرص books) لمن يدير الكتب فقط: PDF الأصلي، النصوص، صور صفحات PDF.
 * المسار محمي بـ auth و can:manage-books، والملفات نفسها خارج المجلد العام فلا رابط مباشر لها.
 */
class BookFileController extends Controller
{
    /** المجلدات المسموح عرضها (لا شيء خارجها، حتى لو وُجد في القرص) */
    private const FOLDERS = ['uploads', 'extracted_texts', 'processed_texts', 'book_parts'];

    public function __invoke(string $path): StreamedResponse
    {
        $path = str_replace('\\', '/', $path);
        $segments = explode('/', $path);

        abort_if(
            in_array('..', $segments, true) || in_array('', $segments, true) || ! in_array($segments[0], self::FOLDERS, true),
            404
        );

        $disk = Storage::disk('books');
        abort_unless($disk->exists($path), 404);

        $headers = ['Cache-Control' => 'private, max-age=3600', 'X-Robots-Tag' => 'noindex, nofollow'];
        if (str_ends_with(strtolower($path), '.txt')) {
            $headers['Content-Type'] = 'text/plain; charset=UTF-8';
        }

        return $disk->response($path, basename($path), $headers, 'inline');
    }
}

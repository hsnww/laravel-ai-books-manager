<?php
// فحص للقراءة فقط: لا كتابة في قاعدة البيانات ولا ملفات. المستخدم العادي كائن غير محفوظ.
use App\Models\Book;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

$admin = User::role('super_admin')->first();
$regular = new User(['name' => 'Regular reader', 'email' => 'reader@example.invalid']);
$viewers = ['guest' => null, 'regular' => $regular, 'admin' => $admin];
$as = function ($user) { Auth::logout(); if ($user) Auth::setUser($user); };
$get = function (string $url) {
    $r = app()->handle(\Illuminate\Http\Request::create(parse_url($url, PHP_URL_PATH), 'GET'));
    return [$r->getStatusCode(), (string) $r->getContent()];
};
$snips = function (string $text): array {
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    $out = [];
    foreach ([0.3, 0.6] as $pos) {
        $s = trim(mb_substr($text, (int) (mb_strlen($text) * $pos), 60));
        if (mb_strlen($s) >= 40) $out[] = $s;
    }
    return $out;
};

foreach (Book::with('bookInfos')->where('rights_status', 'protected')->get() as $book) {
    $id = $book->book_identify;
    $files = array_slice(glob(Storage::disk('books')->path("extracted_texts/{$id}") . '/*.txt') ?: [], 0, 6);
    $sources = [];
    foreach ($files as $f) foreach ($snips((string) file_get_contents($f)) as $s) $sources[] = ['original', $s];
    foreach (DB::table('translated_texts')->where('book_id', $book->id)->limit(3)->pluck('translated_text') as $t) foreach ($snips((string) $t) as $s) $sources[] = ['translation', $s];
    foreach (DB::table('enhanced_texts')->where('book_id', $book->id)->limit(3)->pluck('enhanced_text') as $t) foreach ($snips((string) $t) as $s) $sources[] = ['enhanced', $s];

    foreach ($viewers as $who => $user) {
        $as($user);
        $site = app()->make(\App\Services\BookSiteService::class);
        $found = [];
        $chapterCodes = [];
        foreach ($site->languages($book) as $lang) {
            $base = preg_replace('#/summary$#', '', $site->url($book, $lang, 'summaries'));
            $urls = ['home' => $site->url($book, $lang, 'book'), 'summaries' => $site->url($book, $lang, 'summaries')];
            foreach (array_slice($files, 0, 4) as $f) {
                if (preg_match('/^(\d+)_/', basename($f), $m)) $urls['chapter ' . (int) $m[1]] = $base . '/chapters/' . (int) $m[1];
            }
            foreach ($urls as $name => $u) {
                [$code, $html] = $get($u);
                if (str_starts_with($name, 'chapter')) $chapterCodes[] = $code;
                foreach ($sources as [$kind, $s]) {
                    if (str_contains(html_entity_decode($html), $s)) $found[] = "{$lang}/{$name}({$code}): {$kind} «" . mb_substr($s, 0, 40) . '»';
                }
            }
        }
        [$fm] = $get("/file-manager/{$id}");
        $bad = ($who !== 'admin' && ($found || ! in_array($fm, [302, 403], true)));
        if ($bad) {
            echo "PROBLEM {$id} [{$who}] rights={$book->rights_status} published=" . json_encode($book->is_published) . " file-manager={$fm} chapters=" . implode(',', array_unique($chapterCodes)) . PHP_EOL;
            foreach (array_unique($found) as $x) echo "   {$x}\n";
        }
    }
}
Auth::logout();
echo "checked " . Book::where('rights_status', 'protected')->count() . " protected books\n";

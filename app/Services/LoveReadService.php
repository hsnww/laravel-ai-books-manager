<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookInfo;
use App\Models\FileManager;
use App\Models\SourceBook;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * جلب الكتب من موقع loveread.ec برقم الكتاب (book-comments.php?book=140737):
 *  1) صفحة الكتاب: العنوان والمؤلف والناشر والسنة وISBN والتصنيفات والوصف.
 *  2) صفحات القراءة read_book.php?id=…&p=… صفحةً صفحة، تُحفظ كل صفحة في مجلد مؤقت
 *     فيُكمل الجلب من حيث توقف إن انقطع (المهمة تعمل على دفعات وتعيد جدولة نفسها).
 *  3) نص واحد بعلامة ##### قبل كل عنوان فصل (div.book-title في الموقع)، ثم يُنشأ الكتاب
 *     ويُقسَّم إلى فصوله بنفس طريقة Standard Ebooks.
 * معلومات الكتاب بالعربية تُنشأ بعدها في الخلفية (TranslateSourceBookInfoJob).
 */
class LoveReadService
{
    public const SOURCE = 'loveread';

    public const BASE = 'https://loveread.ec';

    /** قسم أقصر من هذا يُضم إلى الذي يليه ("ЧАСТЬ ПЕРВАЯ" ثم "1" يصيران عنوانًا واحدًا) */
    private const MIN_SECTION_CHARS = 300;

    /** كتاب بلا عناوين فصول: يُقسم كل هذا العدد من صفحات الموقع */
    private const PAGES_PER_PART = 10;

    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36';

    public function __construct(private StandardEbooksService $standard)
    {
    }

    /** رقم الكتاب من رقم مجرد أو من أي رابط للكتاب في الموقع */
    public static function parseId(string $input): ?int
    {
        $input = trim($input);
        if (preg_match('/^\d{1,9}$/', $input)) {
            return (int) $input;
        }
        if (preg_match('/loveread\.[a-z]+\/.*?[?&](?:book|id)=(\d{1,9})/i', $input, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /** @return array<int, int> أرقام الكتب في نص فيه أرقام أو روابط (سطر أو فاصلة بين كل واحد) */
    public static function parseIds(string $input): array
    {
        $ids = [];
        foreach (preg_split('/[\s,،]+/u', trim($input)) as $part) {
            if ($part !== '' && ($id = self::parseId($part))) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    public static function bookUrl(int $id): string
    {
        return self::BASE . "/book-comments.php?book={$id}";
    }

    public static function pageUrl(int $id, int $page): string
    {
        return self::BASE . "/read_book.php?id={$id}&p={$page}";
    }

    /** سجل الكتاب في الجدول (يُنشأ بالرقم فقط، وتُملأ معلوماته عند الجلب) */
    public function register(int $id): SourceBook
    {
        return SourceBook::firstOrCreate(['url' => self::bookUrl($id)], [
            'source' => self::SOURCE,
            'single_page_url' => self::pageUrl($id, 1),
            'title' => "LoveRead #{$id}",
            'status' => 'new',
        ]);
    }

    public function externalId(SourceBook $source): int
    {
        return (int) self::parseId($source->url);
    }

    /**
     * دفعة من الجلب حتى $deadline (طابع زمني). تعيد true إن اكتمل الكتاب وأُنشئ في النظام،
     * وfalse إن بقيت صفحات (تُكمل في مهمة تالية).
     */
    public function step(SourceBook $source, ?int $userId, float $deadline, float $delay = 1.0): bool
    {
        $id = $this->externalId($source);
        if (! $id) {
            throw new RuntimeException("Invalid LoveRead URL: {$source->url}");
        }

        if (! isset($source->raw['pages'])) {
            $this->storeInfo($source, $this->fetchInfo($id));
        }

        $total = (int) $source->raw['pages'];
        $dir = $this->cacheDir($id);
        $done = count(glob("{$dir}/*.json") ?: []);

        for ($page = 1; $page <= $total; $page++) {
            $file = sprintf('%s/%04d.json', $dir, $page);
            if (is_file($file)) {
                continue;
            }
            if (microtime(true) >= $deadline) {
                return false;
            }

            $blocks = $this->extractPage($this->fetch(self::pageUrl($id, $page)));
            file_put_contents($file, json_encode($blocks, JSON_UNESCAPED_UNICODE));
            $done++;
            $source->update(['raw' => array_merge($source->raw, ['progress' => $done])]);

            if ($delay > 0 && $page < $total) {
                usleep((int) ($delay * 1_000_000));
            }
        }

        $this->import($source, $userId);

        return true;
    }

    /**
     * معلومات الكتاب من صفحته في الموقع.
     *
     * @return array{id: int, title: string, authors: array, series: ?string, genres: array, publisher: ?string,
     *     year: ?int, isbn: ?string, print_pages: ?int, words: ?int, language: ?string, description: ?string,
     *     cover: ?string, pages: int}
     */
    public function fetchInfo(int $id): array
    {
        $x = $this->xpath($this->fetch(self::bookUrl($id)));

        $title = $this->text($x->query("//div[contains(@class,'blNameBook')]//h2")->item(0));
        $about = $x->query("//div[contains(@class,'blAboutBook')]")->item(0);
        if ($title === '' || ! $about) {
            throw new RuntimeException(__('Book :id was not found on LoveRead.', ['id' => $id]));
        }

        // "Автор: <a>…</a><br>" و"Издательство: ООО «Эксмо»<br>": القيمة ما بعد الوسم حتى <br>
        $fields = [];
        foreach ($x->query('.//span', $about) as $span) {
            $label = trim($this->text($span), " :\u{00A0}");
            $value = '';
            for ($n = $span->nextSibling; $n && ! ($n instanceof DOMElement && in_array($n->nodeName, ['br', 'span'], true)); $n = $n->nextSibling) {
                $value .= ' ' . $n->textContent;
            }
            $fields[$label] ??= $this->clean($value);
        }

        $authors = [];
        foreach ($x->query(".//a[contains(@href,'biography-author') or contains(@href,'id_author')]", $about) as $a) {
            $name = $this->text($a);
            if ($name !== '' && ! in_array($name, $authors, true)) {
                $authors[] = $name;
            }
        }
        if (! $authors && ($fields['Автор'] ?? '') !== '') {
            $authors = array_map('trim', explode(',', $fields['Автор']));
        }

        $genres = [];
        foreach ($x->query("//div[contains(@class,'blGenres')]//a") as $a) {
            $genres[] = trim($this->text($a), '«» ');
        }

        $description = [];
        foreach ($x->query("//div[contains(@class,'blTextBook')]/div/p") as $p) {
            $t = $this->text($p);
            // سطر الموقع الثابت "В нашей библиотеке вы можете бесплатно почитать книгу…"
            if ($t !== '' && ! str_contains($t, 'В нашей библиотеке')) {
                $description[] = $t;
            }
        }

        $cover = $x->query("//img[contains(@class,'book-cover')]")->item(0);
        $cover = $cover instanceof DOMElement ? $cover->getAttribute('src') : '';

        $number = fn (?string $v) => $v !== null && preg_match('/\d[\d\s\x{00A0}]*/u', $v, $m) ? (int) preg_replace('/\D/', '', $m[0]) : null;

        return [
            'id' => $id,
            'title' => $title,
            'authors' => $authors,
            'series' => ($fields['Серия'] ?? '') ?: null,
            'genres' => array_values(array_filter($genres)),
            'publisher' => ($fields['Издательство'] ?? '') ?: null,
            'year' => ($y = $number($fields['Год'] ?? null)) && $y > 1000 && $y <= (int) date('Y') ? $y : null,
            'isbn' => ($fields['ISBN'] ?? '') ?: null,
            'print_pages' => $number($fields['Страниц'] ?? null),
            'words' => $number($fields['Слов'] ?? null),
            'language' => ($fields['Язык'] ?? '') ?: null,
            'description' => $description ? implode("\n\n", $description) : null,
            'cover' => $cover !== '' ? $this->absolute($cover) : null,
            'pages' => $this->pageCount($id),
        ];
    }

    /** عدد صفحات القراءة من شريط التنقل في الصفحة الأولى (لا من "Страниц" وهي صفحات الطبعة الورقية) */
    public function pageCount(int $id): int
    {
        $html = $this->fetch(self::pageUrl($id, 1));
        $max = 1;
        if (preg_match_all('/read_book\.php\?id=' . $id . '&(?:amp;)?p=(\d+)/', $html, $m)) {
            $max = max(array_map('intval', $m[1]) ?: [1]);
        }

        return $max;
    }

    /**
     * فقرات صفحة قراءة: [['h', عنوان]] لعناوين الفصول و[['p', فقرة]] لغيرها.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public function extractPage(string $html): array
    {
        $x = $this->xpath($html);
        $root = $x->query("//*[@id='readerContent']")->item(0)
            ?? $x->query("//td[contains(@class,'read-book-text')]")->item(0);
        if (! $root) {
            throw new RuntimeException('LoveRead: the reading page has no text block (the site layout may have changed).');
        }

        foreach (iterator_to_array($x->query('.//script|.//style|.//noscript', $root)) as $junk) {
            $junk->parentNode->removeChild($junk);
        }

        $blocks = [];
        $this->walk($root, $blocks);

        return $blocks;
    }

    /** النص الكامل بعلامات ##### من صفحات الكتاب المحفوظة */
    public function buildText(array $pages, string $bookTitle): string
    {
        $sections = [];
        $current = null;
        $preface = [];

        foreach ($pages as $n => $blocks) {
            foreach ($blocks as [$type, $text]) {
                if ($type === 'h') {
                    $sections[] = ['title' => $text, 'body' => []];
                    $current = array_key_last($sections);
                } elseif ($current === null) {
                    $preface[] = $text;
                } else {
                    $sections[$current]['body'][] = $text;
                }
            }
        }

        // بلا عناوين فصول: أقسام بعدد ثابت من صفحات الموقع
        if (! $sections) {
            $chunks = array_chunk($pages, self::PAGES_PER_PART, true);
            foreach ($chunks as $chunk) {
                $keys = array_keys($chunk);
                $sections[] = [
                    'title' => 'Страницы ' . (reset($keys) + 1) . '–' . (end($keys) + 1),
                    'body' => array_merge(...array_map(fn ($b) => array_column($b, 1), array_values($chunk))),
                ];
            }
            $preface = [];
        }

        // نص قبل أول عنوان (إهداء أو تمهيد): قسم أول باسم الكتاب، فلا يضيع عند التقسيم
        if ($preface) {
            array_unshift($sections, ['title' => $bookTitle, 'body' => $preface]);
        }

        // عنوان بلا نص تحته (أو بسطر قصير) يُضم إلى عنوان القسم التالي
        $merged = [];
        $titles = [];
        $intro = [];
        foreach (array_values($sections) as $i => $s) {
            $body = implode("\n\n", $s['body']);
            if (mb_strlen($body) < self::MIN_SECTION_CHARS && $i < count($sections) - 1) {
                $titles[] = $s['title'];
                array_push($intro, ...$s['body']);

                continue;
            }
            $merged[] = ['title' => implode(' — ', [...$titles, $s['title']]), 'body' => [...$intro, ...$s['body']]];
            $titles = [];
            $intro = [];
        }

        $out = [];
        foreach ($merged as $s) {
            $out[] = "#####\n" . mb_substr($s['title'], 0, 190) . "\n\n" . implode("\n\n", $s['body']);
        }

        return implode("\n\n", $out) . "\n";
    }

    /** يحفظ معلومات الصفحة، ويبحث عن سنة وفاة المؤلف في ويكي بيانات لحساب حالة الحقوق */
    public function storeInfo(SourceBook $source, array $info): void
    {
        $authors = [];
        foreach ($info['authors'] as $name) {
            $wd = $this->wikidataAuthor($name);
            $authors[] = [
                'name' => $name,
                'name_ar' => $wd['name_ar'] ?? '',
                'birth' => $wd['birth'] ?? null,
                'death' => $wd['death'] ?? null,
                'wikidata' => $wd['qid'] ?? null,
                'russian' => $wd['russian'] ?? null,
            ];
        }

        $deaths = array_column($authors, 'death');
        $russian = array_column($authors, 'russian');

        $source->update([
            'title' => mb_substr($info['title'], 0, 500),
            'authors' => $authors,
            'subjects' => $info['genres'],
            'collections' => $info['series'] ? [$info['series']] : [],
            'publication_year' => $info['year'],
            'author_death_year' => $authors && ! in_array(null, $deaths, true) ? max($deaths) : null,
            'words' => $info['words'],
            'description' => $info['description'],
            'public_domain_note' => $this->rightsSummary($authors),
            'raw' => $info + [
                // أصل الكتاب بالروسية؟ (ويكي بيانات: المؤلف يكتب بالروسية) وإلا قد يكون ترجمة حديثة محمية
                'original_russian' => $authors && ! in_array(null, $russian, true) ? ! in_array(false, $russian, true) : null,
                'progress' => 0,
                // المزوّد المختار عند الجلب لمعلومات الكتاب العربية
                'ai_provider' => $source->raw['ai_provider'] ?? null,
            ],
        ]);
    }

    /** ينشئ الكتاب في النظام من الصفحات المحفوظة ويقسمه إلى فصوله */
    public function import(SourceBook $source, ?int $userId): Book
    {
        $id = $this->externalId($source);
        $dir = $this->cacheDir($id);

        // أُنشئ الكتاب من قبل وفشل تقسيمه: يُعاد التقسيم من ملفه نفسه دون إنشاء كتاب آخر
        if ($source->book_id && $source->book && ($text = Book::sourceTextPath($source->book->book_identify))) {
            $files = $this->standard->split($source->book, Storage::disk('books')->path($text));
            $source->update(['status' => 'imported', 'error' => null, 'sections' => count($files)]);
            File::deleteDirectory($dir);

            return $source->book;
        }

        $pages = [];
        foreach (glob("{$dir}/*.json") ?: [] as $file) {
            $pages[(int) basename($file, '.json') - 1] = json_decode((string) file_get_contents($file), true) ?: [];
        }
        ksort($pages);

        $text = $this->buildText($pages, $source->title);
        if (mb_strlen(preg_replace('/\s+/u', '', $text)) < 200) {
            throw new RuntimeException('LoveRead: no book text was found on the reading pages.');
        }

        $identify = 'book' . sprintf('%04d', random_int(1, 9999)) . '_' . date('YmdHis');
        $relative = "uploads/{$identify}.txt";
        $path = Storage::disk('books')->path($relative);
        File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, $text);

        $raw = $source->raw ?? [];
        $book = DB::transaction(function () use ($source, $raw, $identify, $relative, $path, $userId) {
            FileManager::create([
                'name' => $this->fileTitle($source->title) . '.txt',
                'path' => $relative,
                'size' => filesize($path),
                'type' => 'txt',
                'url' => route('book-files.show', $relative),
                'folder' => 'uploads',
                'modified_at' => now(),
            ]);

            $book = Book::create([
                'book_identify' => $identify,
                'user_id' => $userId,
                'book_language' => 'ru',
                'rights_status' => $source->isPublicDomain() ? 'public_domain' : 'protected',
                'rights_death_year' => $source->author_death_year,
                'publisher' => $raw['publisher'] ?? null,
                'publication_year' => $source->publication_year,
                'rights_note' => $this->rightsNote($source),
                'rights_confirmed_by' => $userId,
                'rights_confirmed_at' => now(),
            ]);

            [$title, $subtitle] = BookInfo::splitTitle($source->title);
            BookInfo::create([
                'book_id' => $book->id,
                'title' => $title,
                'subtitle' => $subtitle ?: null,
                'author' => collect($source->authors ?? [])->pluck('name')->implode(', '),
                'book_summary' => $source->description,
                'language' => 'Russian',
            ]);

            return $book;
        });

        $source->update(['book_id' => $book->id, 'downloaded_at' => now()]);
        $files = $this->standard->split($book, $path);
        $source->update(['status' => 'imported', 'error' => null, 'sections' => count($files)]);

        File::deleteDirectory($dir);

        // العنوان والمؤلف والناشر والتصنيفات والوصف بالعربية، في الخلفية (طابور ai)
        \App\Jobs\TranslateSourceBookInfoJob::dispatchFor($source->fresh());

        return $book;
    }

    /**
     * المؤلف في ويكي بيانات بالاسم الروسي: أول نتيجة هي إنسان (Q5).
     *
     * @return array{qid: string, name_ar: string, birth: ?int, death: ?int, russian: ?bool}|null
     */
    public function wikidataAuthor(string $name): ?array
    {
        try {
            $api = 'https://www.wikidata.org/w/api.php';
            $http = Http::withHeaders(['User-Agent' => 'BooksInfoCollector/1.0 (personal catalog)'])->timeout(20)->retry(2, 1000);

            $ids = collect($http->get($api, [
                'action' => 'wbsearchentities', 'search' => $name, 'language' => 'ru',
                'uselang' => 'ru', 'type' => 'item', 'limit' => 5, 'format' => 'json',
            ])->json('search') ?? [])->pluck('id')->all();
            if (! $ids) {
                return null;
            }

            $entities = $http->get($api, [
                'action' => 'wbgetentities', 'ids' => implode('|', $ids),
                'props' => 'claims|labels', 'languages' => 'ar|ru|en', 'format' => 'json',
            ])->json('entities') ?? [];

            foreach ($ids as $qid) {
                $claims = $entities[$qid]['claims'] ?? [];
                if (! in_array('Q5', $this->wdIds($claims, 'P31'), true)) {
                    continue;
                }
                // لغة الكتابة (P1412) أو اللغة الأم (P103): الروسية Q7737
                $langs = array_merge($this->wdIds($claims, 'P1412'), $this->wdIds($claims, 'P103'));

                return [
                    'qid' => $qid,
                    'name_ar' => (string) ($entities[$qid]['labels']['ar']['value'] ?? ''),
                    'birth' => $this->wdYear($claims, 'P569'),
                    'death' => $this->wdYear($claims, 'P570'),
                    'russian' => $langs ? in_array('Q7737', $langs, true) : null,
                ];
            }
        } catch (Throwable) {
            // ويكي بيانات غير متاحة: تبقى الحقوق "محمية" حتى يراجعها المدير
        }

        return null;
    }

    public function cacheDir(int $id): string
    {
        $dir = storage_path("app/private/loveread/{$id}");
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    private function walk(DOMNode $node, array &$blocks): void
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $class = ' ' . $child->getAttribute('class') . ' ';
                if (str_contains($class, ' book-title ')) {
                    $title = $this->clean($child->textContent);
                    if ($title !== '') {
                        $blocks[] = ['h', $title];
                    }

                    continue;
                }
                // حاوية فيها فقرات (div حول النص، blockquote لقصيدة): ننزل إليها
                if (in_array($child->nodeName, ['div', 'section', 'article', 'main', 'blockquote', 'table', 'tbody', 'tr', 'td', 'ul', 'ol'], true)
                    && $this->hasBlocks($child)) {
                    $this->walk($child, $blocks);

                    continue;
                }
                foreach ($child->getElementsByTagName('br') as $br) {
                    $br->nodeValue = "\n";
                }
                foreach (preg_split('/\n/u', $child->textContent) as $line) {
                    if (($line = $this->clean($line)) !== '') {
                        $blocks[] = ['p', $line];
                    }
                }
            } elseif ($child->nodeType === XML_TEXT_NODE && ($t = $this->clean($child->textContent)) !== '') {
                $blocks[] = ['p', $t];
            }
        }
    }

    private function hasBlocks(DOMElement $el): bool
    {
        foreach ($el->childNodes as $c) {
            if ($c instanceof DOMElement && in_array($c->nodeName, ['p', 'div', 'blockquote', 'table', 'tr', 'td', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4'], true)) {
                return true;
            }
        }

        return false;
    }

    private function fetch(string $url): string
    {
        $response = Http::withHeaders(['User-Agent' => self::UA, 'Accept-Language' => 'ru,en;q=0.8'])
            ->timeout(30)
            ->retry(3, 3000, throw: false)
            ->withOptions(['allow_redirects' => false])
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("LoveRead: HTTP {$response->status()} for {$url}");
        }

        return $response->body();
    }

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($doc);
    }

    private function text(?DOMNode $node): string
    {
        return $node ? $this->clean($node->textContent) : '';
    }

    private function clean(string $text): string
    {
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    private function absolute(string $src): string
    {
        return preg_match('#^https?://#', $src) ? $src : self::BASE . '/' . ltrim($src, '/');
    }

    private function wdIds(array $claims, string $prop): array
    {
        return array_values(array_filter(array_map(fn ($c) => $c['mainsnak']['datavalue']['value']['id'] ?? null, $claims[$prop] ?? [])));
    }

    private function wdYear(array $claims, string $prop): ?int
    {
        $years = [];
        foreach ($claims[$prop] ?? [] as $c) {
            $t = $c['mainsnak']['datavalue']['value']['time'] ?? null;
            if ($t && preg_match('/^[+-]?(\d{1,4})-/', $t, $m)) {
                $years[] = (int) $m[1];
            }
        }

        return $years ? min($years) : null;
    }

    private function rightsSummary(array $authors): ?string
    {
        $parts = [];
        foreach ($authors as $a) {
            $parts[] = $a['wikidata']
                ? "{$a['name']}: Wikidata {$a['wikidata']}, " . ($a['death'] ? "died {$a['death']}" : 'death year unknown')
                    . ($a['russian'] === false ? ', not a Russian-language author (the text may be a translation)' : '')
                : "{$a['name']}: not found on Wikidata";
        }

        return $parts ? mb_substr(implode('; ', $parts), 0, 500) : null;
    }

    private function rightsNote(SourceBook $source): string
    {
        $raw = $source->raw ?? [];
        $note = 'LoveRead edition: ' . $source->url
            . (($raw['publisher'] ?? null) ? " — {$raw['publisher']}" : '')
            . (($raw['year'] ?? null) ? ", {$raw['year']}" : '')
            . (($raw['isbn'] ?? null) ? ", ISBN {$raw['isbn']}" : '') . '.';
        if ($source->public_domain_note) {
            $note .= ' ' . $source->public_domain_note . '.';
        }
        if (! $source->isPublicDomain()) {
            $note .= ' ' . __('Imported as protected: check the author\'s death year (and the translator\'s, for a translated book) before marking it public domain.');
        }

        return $note;
    }

    private function fileTitle(string $title): string
    {
        $name = trim(preg_replace('/[^\p{L}\p{N}\-]+/u', '_', $title), '_');

        return mb_substr($name ?: 'book', 0, 120);
    }
}

<?php

namespace App\Services\Authors;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * حقائق الأشخاص من Wikidata (مجانية وموثقة): البحث بالاسم بأي لغة، والأسماء بلغات الموقع،
 * والميلاد والوفاة، والجنسية، ولغة الكتابة. لا يخترعها النموذج.
 */
class WikidataService
{
    private const API = 'https://www.wikidata.org/w/api.php';

    /** رمز Wikidata للغة ← اسمها في الموقع */
    private const LANGUAGE_ITEMS = [
        'Q13955' => 'Arabic', 'Q190855' => 'Arabic', 'Q1860' => 'English', 'Q150' => 'French', 'Q1321' => 'Spanish',
        'Q188' => 'German', 'Q652' => 'Italian', 'Q5146' => 'Portuguese', 'Q7737' => 'Russian', 'Q7850' => 'Chinese',
        'Q727694' => 'Chinese', 'Q5287' => 'Japanese', 'Q9176' => 'Korean', 'Q256' => 'Turkish', 'Q36730' => 'Turkish',
        'Q9168' => 'Persian', 'Q1617' => 'Urdu', 'Q1568' => 'Hindi', 'Q9610' => 'Bengali', 'Q9240' => 'Indonesian',
        'Q397' => 'Latin', 'Q35497' => 'Greek', 'Q9129' => 'Greek',
    ];

    /** رمز لغة Wikidata ← اسمها في الموقع (لغات الموقع السبع عشرة) */
    private const SITE_LANGUAGES = [
        'ar' => 'Arabic', 'en' => 'English', 'fr' => 'French', 'es' => 'Spanish', 'de' => 'German', 'it' => 'Italian',
        'pt' => 'Portuguese', 'ru' => 'Russian', 'zh' => 'Chinese', 'ja' => 'Japanese', 'ko' => 'Korean', 'tr' => 'Turkish',
        'fa' => 'Persian', 'ur' => 'Urdu', 'hi' => 'Hindi', 'bn' => 'Bengali', 'id' => 'Indonesian',
    ];

    /**
     * أول إنسان (Q5) يطابق الاسم. $deathHint (سنة وفاة تقريبية من النموذج) يرجّح بين المتشابهين.
     *
     * @return array{qid: string, names: array, birth_year: ?int, death_year: ?int, birth_year_hijri: ?int, death_year_hijri: ?int, nationality: array, language: ?string}|null
     */
    public function findPerson(string $name, string $searchLanguage = 'en', ?int $deathHint = null): ?array
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        try {
            $ids = collect($this->http()->get(self::API, [
                'action' => 'wbsearchentities', 'search' => $name, 'language' => $searchLanguage,
                'uselang' => $searchLanguage, 'type' => 'item', 'limit' => 7, 'format' => 'json',
            ])->json('search') ?? [])->pluck('id')->all();
            if (! $ids) {
                return null;
            }

            $people = collect($this->entities($ids))
                ->filter(fn ($e) => in_array('Q5', $this->ids($e['claims'] ?? [], 'P31'), true))
                ->map(fn ($e, $qid) => $this->person($qid, $e));
            if ($people->isEmpty()) {
                return null;
            }
            if ($deathHint !== null) {
                $close = $people->first(fn ($p) => $p['death_year'] !== null && abs($p['death_year'] - $deathHint) <= 3);
                if ($close) {
                    return $close;
                }
                // النموذج يعرف أن الشخص مات في زمن بعيد، والمرشحون الأحياء أو المعاصرون ليسوا هو
                return $people->first(fn ($p) => $p['death_year'] === null || abs($p['death_year'] - $deathHint) <= 30);
            }

            return $people->first();
        } catch (Throwable) {
            return null;
        }
    }

    /** بيانات شخص برمزه (Q...) */
    public function get(string $qid): ?array
    {
        try {
            $entity = $this->entities([$qid])[$qid] ?? null;

            return $entity && isset($entity['claims']) ? $this->person($qid, $entity) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function person(string $qid, array $entity): array
    {
        $claims = $entity['claims'] ?? [];
        $names = [];
        foreach (self::SITE_LANGUAGES as $code => $language) {
            $label = trim((string) ($entity['labels'][$code]['value'] ?? ''));
            if ($label !== '') {
                $names[$language] = $label;
            }
        }

        // الجنسية: أسماء الدول بلغات الموقع (تسمية الدولة لا صفة النسبة؛ النموذج يصوغها لاحقًا إن لزم)
        // الدولة الأولى فقط (القيمة المفضلة أولًا): دولتان متتاليتان للبلد نفسه تُقرأ تكرارًا
        $countries = array_slice($this->ids($this->preferredFirst($claims, 'P27'), 'P27'), 0, 1);
        $nationality = [];
        if ($countries) {
            $countryEntities = Cache::remember('wikidata:labels:' . implode(',', $countries), now()->addDays(30), fn () => $this->entities($countries, 'labels'));
            foreach (self::SITE_LANGUAGES as $code => $language) {
                $labels = array_filter(array_map(fn ($c) => $countryEntities[$c]['labels'][$code]['value'] ?? null, $countries));
                if ($labels) {
                    $nationality[$language] = implode(' / ', $labels);
                }
            }
        }

        $languages = collect(array_merge($this->ids($claims, 'P1412'), $this->ids($claims, 'P103')))
            ->map(fn ($q) => self::LANGUAGE_ITEMS[$q] ?? null)->filter()->unique()->values()->all();
        $language = $languages[0] ?? null;

        [$birth, $birthDate] = $this->time($claims, 'P569');
        [$death, $deathDate] = $this->time($claims, 'P570');

        return [
            'qid' => $qid,
            'names' => $names,
            'birth_year' => $birth,
            'death_year' => $death,
            'birth_year_hijri' => $this->hijri($birthDate),
            'death_year_hijri' => $this->hijri($deathDate),
            'nationality' => $nationality,
            'language' => $language,
            'languages' => $languages,
        ];
    }

    private function preferredFirst(array $claims, string $prop): array
    {
        $list = $claims[$prop] ?? [];
        usort($list, fn ($a, $b) => (($b['rank'] ?? '') === 'preferred') <=> (($a['rank'] ?? '') === 'preferred'));

        return [$prop => $list];
    }

    private function entities(array $ids, string $props = 'claims|labels'): array
    {
        return $this->http()->get(self::API, [
            'action' => 'wbgetentities', 'ids' => implode('|', $ids), 'props' => $props,
            'languages' => implode('|', array_keys(self::SITE_LANGUAGES)), 'format' => 'json',
        ])->json('entities') ?? [];
    }

    private function http()
    {
        // اسم عام للعميل (لا بيانات شخصية)، كما تطلب Wikidata من البرامج
        return Http::withHeaders(['User-Agent' => 'BooksAuthorsCatalog/1.0 (library catalog)'])->timeout(20)->retry(2, 1000);
    }

    private function ids(array $claims, string $prop): array
    {
        return array_values(array_filter(array_map(fn ($c) => $c['mainsnak']['datavalue']['value']['id'] ?? null, $claims[$prop] ?? [])));
    }

    /**
     * السنة (سالبة قبل الميلاد) والتاريخ الكامل إن كانت دقته يومًا (لحساب الهجري).
     *
     * @return array{0: ?int, 1: ?array{int, int, int}}
     */
    private function time(array $claims, string $prop): array
    {
        // القيمة المفضلة (preferred) أولًا، ثم الأولى
        $list = $claims[$prop] ?? [];
        usort($list, fn ($a, $b) => (($b['rank'] ?? '') === 'preferred') <=> (($a['rank'] ?? '') === 'preferred'));
        foreach ($list as $c) {
            $v = $c['mainsnak']['datavalue']['value'] ?? null;
            if (! $v || ! preg_match('/^([+-])(\d{1,4})-(\d{2})-(\d{2})/', $v['time'] ?? '', $m)) {
                continue;
            }
            $year = (int) $m[2] * ($m[1] === '-' ? -1 : 1);
            $precision = (int) ($v['precision'] ?? 9);

            // الهجري من تاريخ دقته يوم أو شهر فقط: السنة الميلادية وحدها تقع في سنتين هجريتين
            // (ابن خلدون ت 1406م: منتصف السنة يعطي 809هـ والصحيح 808هـ)
            $date = match (true) {
                $year <= 622 => null,
                $precision >= 11 => [$year, (int) $m[3], (int) $m[4]],
                $precision === 10 => [$year, (int) $m[3], 15],
                default => null,
            };

            return [$year, $date];
        }

        return [null, null];
    }

    /** السنة الهجرية من تاريخ ميلادي (للمؤلفين بعد الهجرة) */
    private function hijri(?array $date): ?int
    {
        if (! $date || ! class_exists(\IntlCalendar::class)) {
            return null;
        }
        $greg = \IntlCalendar::createInstance('UTC', 'en_US@calendar=gregorian');
        $greg->clear();
        $greg->set($date[0], $date[1] - 1, $date[2]);
        $islamic = \IntlCalendar::createInstance('UTC', 'en_US@calendar=islamic-civil');
        $islamic->setTime($greg->getTime());

        return $islamic->get(\IntlCalendar::FIELD_YEAR);
    }
}

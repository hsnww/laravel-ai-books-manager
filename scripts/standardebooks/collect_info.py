# -*- coding: utf-8 -*-
r"""
حصر كتب موقع Standard Ebooks مع معلومات كل كتاب، وحفظها بالعربية في ملف نصي واحد.
بين كل كتاب وآخر العلامة #####

نسخة التطبيق من books-info-standardebooks.py (الأصل محفوظ في مجلد download-books).
يستدعيها Laravel من App\Jobs\HarvestStandardEbooksJob، وتكتب النتيجة JSON بدل الملف النصي.

التشغيل:
    pip install requests beautifulsoup4 deep-translator
    python collect_info.py --limit 10 --delay 10 --cache-dir cache --out result.json [--skip-file known.json]

الناتج (--out): {"books": [...], "failed": [...], "total": عدد كتب الموقع, "remaining": ما لم يُجمع بعد}
    الكتب المذكورة روابطها في --skip-file (المسجلة في التطبيق) لا تُعاد.

ما يجمعه لكل كتاب:
    العنوان (وبالعربية إن وُجد)، المؤلف وسنة وفاته، المترجم، التصنيف الموضوعي بالعربية،
    سنة النشر الأصلية، نبذة مختصرة مترجمة، رابط القراءة في صفحة واحدة.

ملاحظات:
    - الموقع لا يذكر سنة النشر ولا سنة وفاة المؤلف، فيجلبهما السكربت من ويكي بيانات (Wikidata)
      عبر رابط ويكيبيديا الموجود في صفحة الكتاب.
    - الوصف بالإنجليزية في الموقع، فيترجمه السكربت آليًا (deep-translator). الترجمة آلية للتعريف فقط.
    - يحفظ كل كتاب في مجلد مؤقت، فإن توقف التشغيل وأعدته أكمل من حيث توقف.
    - عدد الكتب نحو 1500، فالتشغيل الكامل يستغرق بضع ساعات بسبب المهلة بين الطلبات.
"""

import argparse
import json
import os
import re
import sys
import time
from datetime import date
from urllib.parse import unquote, urljoin

import requests
from bs4 import BeautifulSoup

# ===== الإعدادات (القيم الافتراضية؛ تُغيَّر من سطر الأوامر، انظر parse_args) =====
BASE = "https://standardebooks.org"
LIST_URL = BASE + "/ebooks?page={page}&per-page=48"
OUT_FILE = "books-info-standardebooks.txt"
CACHE_DIR = "books_cache_standardebooks"
MARKER = "#####"
DELAY_SECONDS = 10.0          # مهلة بين الطلبات
MAX_BOOKS = 5             # للتجربة ضع رقمًا مثل 10، واتركه None لكل الكتب
USE_WIKIDATA = True          # جلب سنة النشر وسنة وفاة المؤلف والأسماء العربية
TRANSLATE = True             # ترجمة العنوان والوصف إلى العربية
MAX_DESCRIPTION_CHARS = 350  # طول النبذة المختصرة قبل الترجمة (بالحروف)
SHOW_ENGLISH_IF_NOT_TRANSLATED = False  # إن فشلت ترجمة النبذة: True تعرضها بالإنجليزية، False تتركها
PUBLIC_DOMAIN_YEARS = 50     # مدة الحماية بعد وفاة المؤلف المعتمدة في المؤشر
# =====================

HEADERS = {"User-Agent": "BooksInfoCollector/1.0 (personal catalog; python-requests)"}
session = requests.Session()
session.headers.update(HEADERS)

# تصنيفات الموقع وما يقابلها بالعربية
SUBJECTS_AR = {
    "Adventure": "مغامرات",
    "Autobiography": "سيرة ذاتية",
    "Biography": "سير وتراجم",
    "Children's": "أدب أطفال",
    "Comedy": "كوميديا",
    "Drama": "مسرح ودراما",
    "Fantasy": "فانتازيا",
    "Fiction": "أدب روائي وقصصي",
    "Horror": "رعب",
    "Memoir": "مذكرات",
    "Mystery": "غموض وجريمة",
    "Nonfiction": "معرفة عامة (غير قصصي)",
    "Philosophy": "فلسفة وفكر",
    "Poetry": "شعر",
    "Satire": "أدب ساخر",
    "Science Fiction": "خيال علمي",
    "Shorts": "قصص قصيرة",
    "Spirituality": "روحانيات ودين",
    "Travel": "رحلات",
    "History": "تاريخ",
}

FORMAT_LABELS = [
    (".kepub.epub", "kepub (لأجهزة كوبو)"),
    ("_advanced.epub", "epub متقدم"),
    (".epub", "epub متوافق (لمعظم الأجهزة)"),
    (".azw3", "azw3 (لأجهزة كندل)"),
]


# ---------- أدوات الشبكة ----------

def get(url, params=None, as_json=False, retries=6):
    for attempt in range(1, retries + 1):
        try:
            r = session.get(url, params=params, timeout=60)
            if r.status_code == 429:
                wait = r.headers.get("Retry-After")
                wait = int(wait) if wait and wait.isdigit() else 20 * attempt
                print(f"    الموقع طلب التمهل، انتظار {wait} ثانية...")
                time.sleep(wait)
                continue
            if r.status_code == 404:
                return None
            r.raise_for_status()
            return r.json() if as_json else r.text
        except (requests.RequestException, ValueError) as e:
            print(f"    محاولة {attempt} فشلت: {e}")
            time.sleep(5 * attempt)
    return None


# ---------- 1) حصر روابط الكتب ----------

BOOK_HREF = re.compile(r"^/ebooks/[^/?#]+/[^/?#]+(?:/[^/?#]+)?$")


def list_book_urls():
    list_path = os.path.join(CACHE_DIR, "_list.json")
    if os.path.exists(list_path):
        with open(list_path, encoding="utf-8") as f:
            urls = json.load(f)
        print(f"قائمة الكتب محفوظة مسبقًا: {len(urls)} كتابًا")
        return urls

    urls, seen, page = [], set(), 1
    while True:
        print(f"صفحة القائمة {page}")
        html = get(LIST_URL.format(page=page))
        if not html:
            break
        soup = BeautifulSoup(html, "html.parser")
        main = soup.find("main") or soup
        new = 0
        for a in main.find_all("a", href=True):
            href = a["href"].split("?")[0].split("#")[0]
            if href.startswith(BASE):
                href = href[len(BASE):]
            if not BOOK_HREF.match(href):
                continue
            if any(x in href for x in ("/text", "/downloads")):
                continue
            if href not in seen:
                seen.add(href)
                urls.append(BASE + href)
                new += 1
        if new == 0:
            break
        page += 1
        time.sleep(DELAY_SECONDS)

    with open(list_path, "w", encoding="utf-8") as f:
        json.dump(urls, f, ensure_ascii=False, indent=1)
    print(f"عدد الكتب: {len(urls)}")
    return urls


# ---------- 2) معلومات الكتاب من صفحته ----------

def names_by_property(soup, prop):
    names = []
    for el in soup.select(f'[property="schema:{prop}"]'):
        name_el = el.select_one('[property="schema:name"]')
        name = (name_el or el).get_text(" ", strip=True)
        if name and name not in names:
            names.append(name)
    return names


BANNER_WORDS = ("patron", "help us reach", "donate", "donation", "support to keep it up")


def is_banner(text):
    t = text.lower()
    return any(w in t for w in BANNER_WORDS)


def parse_book(url, html):
    soup = BeautifulSoup(html, "html.parser")
    main = soup.find("main") or soup
    text = main.get_text(" ", strip=True)

    h1 = main.find("h1")
    title = h1.get_text(" ", strip=True) if h1 else ""

    authors = names_by_property(main, "author")
    if not authors:  # احتياط: روابط صفحة المؤلف /ebooks/slug
        for a in main.find_all("a", href=True):
            if re.fullmatch(r"/ebooks/[^/]+", a["href"]):
                n = a.get_text(" ", strip=True)
                if n and n not in authors:
                    authors.append(n)
            if authors and a.find_parent("header") is None:
                break

    def unique_texts(selector):
        out = []
        for a in main.select(selector):
            t = a.get_text(" ", strip=True)
            if t and t not in out:
                out.append(t)
        return out

    subjects = unique_texts('a[href^="/subjects/"]')
    collections = unique_texts('a[href^="/collections/"]')

    desc_el = main.select_one("#description")
    if desc_el:
        # حذف العناوين وأي إعلان تبرعات داخل قسم الوصف
        for h in desc_el.find_all(["h2", "h3", "aside", "form", "button"]):
            h.decompose()
        for el in desc_el.select('[class*="donat"], [class*="patron"], [id*="donat"], [id*="patron"]'):
            el.decompose()
        paras = [p.get_text(" ", strip=True) for p in desc_el.find_all("p")]
        description = "\n".join(p for p in paras if p and not is_banner(p)) \
            or desc_el.get_text(" ", strip=True)
    else:
        meta = soup.find("meta", attrs={"name": "description"})
        description = meta["content"].strip() if meta and meta.get("content") else ""

    m = re.search(r"([\d,]+)\s+words", text)
    words = m.group(1) if m else ""
    m = re.search(r"reading ease of\s+([\d.]+)\s*\(([^)]+)\)", text)
    reading_ease = f"{m.group(1)} ({m.group(2)})" if m else ""

    downloads = []
    for a in main.select('a[href*="/downloads/"]'):
        href = urljoin(BASE, a["href"])
        for suffix, label in FORMAT_LABELS:
            if href.endswith(suffix):
                if (label, href) not in downloads:
                    downloads.append((label, href))
                break

    # رابط ويكيبيديا الخاص بالكتاب نفسه، لا روابط أسماء المؤلف أو المترجم في رأس الصفحة
    sources, wikipedia, fallback = [], "", ""
    for a in main.find_all("a", href=True):
        href = a["href"]
        if "wikipedia.org/wiki/" not in href:
            continue
        if a.find_parent("header") or a.find_parent(attrs={"property": re.compile(
                r"schema:(author|translator|illustrator|contributor)")}):
            continue
        if "wikipedia" in a.get_text(" ", strip=True).lower():
            wikipedia = href
            break
        fallback = fallback or href
    wikipedia = wikipedia or fallback
    src_el = main.select_one("#sources")
    if src_el:
        for a in src_el.find_all("a", href=True):
            href = a["href"]
            if href.startswith("http") and "wikipedia.org" not in href and href not in sources:
                sources.append(href)

    return {
        "url": url,
        "title": title,
        "authors": authors,
        "translators": names_by_property(main, "translator"),
        "illustrators": names_by_property(main, "illustrator"),
        "subjects": subjects,
        "collections": collections,
        "description": description,
        "words": words,
        "reading_ease": reading_ease,
        "downloads": downloads,
        "single_page": url + "/text/single-page",
        "sources": sources,
        "wikipedia": wikipedia,
    }


# ---------- 3) ويكي بيانات: سنة النشر ووفاة المؤلف والأسماء العربية ----------

def wd_year(claims, prop):
    years = []
    for c in claims.get(prop, []):
        try:
            t = c["mainsnak"]["datavalue"]["value"]["time"]  # مثل +1776-03-09T00:00:00Z
            years.append(int(t[:t.index("-", 1)]))
        except (KeyError, ValueError, TypeError):
            pass
    return min(years) if years else None


def wd_ids(claims, prop):
    out = []
    for c in claims.get(prop, []):
        try:
            out.append(c["mainsnak"]["datavalue"]["value"]["id"])
        except (KeyError, TypeError):
            pass
    return out


def wd_label(entity, lang):
    return entity.get("labels", {}).get(lang, {}).get("value", "")


def wikidata_info(wikipedia_url):
    if not wikipedia_url:
        return {}
    m = re.match(r"https?://(\w+)\.wikipedia\.org/wiki/(.+)", wikipedia_url)
    if not m:
        return {}
    lang, page = m.group(1), unquote(m.group(2)).split("#")[0]

    data = get(f"https://{lang}.wikipedia.org/w/api.php", params={
        "action": "query", "prop": "pageprops", "titles": page,
        "redirects": 1, "format": "json", "formatversion": 2}, as_json=True)
    try:
        qid = data["query"]["pages"][0]["pageprops"]["wikibase_item"]
    except (KeyError, IndexError, TypeError):
        return {}

    api = "https://www.wikidata.org/w/api.php"
    data = get(api, params={"action": "wbgetentities", "ids": qid,
                            "props": "claims|labels", "languages": "ar|en",
                            "format": "json"}, as_json=True)
    try:
        book = data["entities"][qid]
    except (KeyError, TypeError):
        return {}
    claims = book.get("claims", {})
    info = {
        "title_ar": wd_label(book, "ar"),
        "pub_year": wd_year(claims, "P577") or wd_year(claims, "P571"),  # تاريخ النشر أو الإنشاء
        "authors": [],
    }

    author_ids = wd_ids(claims, "P50")
    if author_ids:
        data = get(api, params={"action": "wbgetentities", "ids": "|".join(author_ids[:10]),
                                "props": "claims|labels", "languages": "ar|en",
                                "format": "json"}, as_json=True)
        for aid in author_ids:
            ent = (data or {}).get("entities", {}).get(aid)
            if not ent:
                continue
            c = ent.get("claims", {})
            info["authors"].append({
                "name_en": wd_label(ent, "en"),
                "name_ar": wd_label(ent, "ar"),
                "birth": wd_year(c, "P569"),
                "death": wd_year(c, "P570"),
            })
    return info


# ---------- 4) الترجمة ----------

_translator = None


def translate(text):
    global _translator, TRANSLATE
    if not TRANSLATE or not text:
        return ""
    if _translator is None:
        try:
            from deep_translator import GoogleTranslator
            _translator = GoogleTranslator(source="en", target="ar")
        except ImportError:
            print("تنبيه: مكتبة deep-translator غير مثبتة، سيُترك الوصف بالإنجليزية.")
            TRANSLATE = False
            return ""
    parts, chunk = [], ""
    for para in text.split("\n"):
        if len(chunk) + len(para) > 4000:
            parts.append(chunk)
            chunk = ""
        chunk += para + "\n"
    parts.append(chunk)
    out = []
    for p in parts:
        if not p.strip():
            continue
        result = None
        for attempt in range(1, 4):
            try:
                result = _translator.translate(p.strip()) or ""
                break
            except Exception as e:  # خدمة الترجمة قد ترفض أحيانًا
                # حظر مؤقت من Google: لا فائدة من إعادة المحاولة، وكل محاولة تهدر ثواني لكل كتاب.
                # تتوقف الترجمة لبقية التشغيل، ويُجمع الباقي بلا ترجمة.
                if type(e).__name__ == "TooManyRequests" or "too many requests" in str(e).lower():
                    print("    خدمة الترجمة رفضت (طلبات كثيرة): أُوقفت الترجمة لبقية هذا التشغيل.", flush=True)
                    TRANSLATE = False
                    return ""
                print(f"    تعذرت الترجمة (محاولة {attempt}): {e}", flush=True)
                time.sleep(3 * attempt)
        if result is None:
            return ""
        out.append(result)
        time.sleep(0.5)
    return "\n".join(out).strip()


# ---------- 5) التنسيق بالعربية ----------

def fmt_year(y):
    if y is None:
        return ""
    return f"{-y} ق.م" if y < 0 else str(y)


def public_domain_note(book):
    deaths = [a.get("death") for a in book.get("wd", {}).get("authors", [])]
    if not deaths:
        return "غير معروف (لم تُعرف سنة وفاة المؤلف) — تحقق يدويًا"
    if any(d is None for d in deaths):
        return "غير معروف (أحد المؤلفين بلا سنة وفاة مسجلة، وقد يكون حيًا) — تحقق يدويًا"
    last = max(deaths)
    passed = date.today().year - last
    if passed > PUBLIC_DOMAIN_YEARS:
        note = f"مضى {passed} سنة على وفاة المؤلف (أكثر من {PUBLIC_DOMAIN_YEARS})"
    else:
        note = f"تحقق: مضى {passed} سنة فقط على وفاة المؤلف (أقل من {PUBLIC_DOMAIN_YEARS})"
    if book.get("translators"):
        note += " — والكتاب مترجم، فتحقق من سنة وفاة المترجم أيضًا"
    return note


def ar_name(en, ar):
    """الاسم بالعربية أولًا ثم الأصل بين قوسين."""
    return f"{ar} ({en})" if ar and ar != en else en


def clean_description(text):
    return "\n".join(p for p in (text or "").split("\n") if p.strip() and not is_banner(p))


def is_latin(text):
    """هل النص ما زال بالحروف اللاتينية (أي لم يُترجم)؟"""
    letters = [c for c in text or "" if c.isalpha()]
    return not letters or sum(c.isascii() for c in letters) / len(letters) > 0.5


QUOTE_RE = re.compile(r'[«"“„]([^»"”]+)[»"”]')


PREFIX_RE = re.compile(
    r'^\s*(?:ال)?(?:كتاب|كاتب|مؤلف|سلسلة(?: الكتب| كتب)?)\s*'
    r'(?:المعنون|بعنوان|المسمى|الذي يحمل عنوان|الذي يحمل اسم)?\s*[:：]?\s*')


def strip_wrapping(text):
    text = PREFIX_RE.sub("", text or "").strip()
    return text.strip(' "«»“”„.:،').strip()


def translate_term(text, kind, is_name=False):
    """ترجمة عنوان أو اسم قصير.
    خدمة الترجمة كثيرًا ما تعيد العناوين كما هي لأنها تعاملها كأسماء علم (بسبب الحروف الكبيرة)،
    فنجرب عدة صيغ ونأخذ أول نتيجة عربية."""
    if is_name:
        # الأسماء لا تُصغَّر حروفها حتى لا تُترجم معانيها (Wade → خوض)
        attempts = [text, f'{kind} "{text}"', f"{kind} {text}"]
    else:
        attempts = [
            text.lower(),                 # confessions of zeno → اعترافات زينو
            f"{kind} {text.lower()}",     # the book titled confessions of zeno
            f'{kind} "{text}"',
            text,
        ]
    for q in attempts:
        result = translate(q)
        if not result:
            continue
        m = QUOTE_RE.search(result)
        candidate = m.group(1).strip() if m else strip_wrapping(result)
        if candidate and not is_latin(candidate):
            return candidate
    return ""


def short_description(text, max_chars=MAX_DESCRIPTION_CHARS):
    """وصف مختصر: أول جملتين أو ثلاث من الفقرة الأولى."""
    text = clean_description(text)
    first = text.split("\n")[0] if text else ""
    sentences = re.split(r"(?<=[.!?])\s+", first)
    out = ""
    for sent in sentences:
        if out and len(out) + len(sent) > max_chars:
            break
        out = (out + " " + sent).strip()
    return out


def fill_arabic(book):
    """يكمل الترجمات الناقصة. يعيد True إن تغيّر شيء."""
    if not TRANSLATE:
        return False
    changed = False
    wd = book.get("wd", {})

    title_ar = wd.get("title_ar") or book.get("title_ar_mt", "")
    if not title_ar or is_latin(title_ar):
        book["title_ar_mt"] = translate_term(book["title"], "The book titled")
        changed = True

    names_ar = book.setdefault("names_ar", {})
    wd_ar = {a.get("name_en"): a.get("name_ar") for a in wd.get("authors", [])}
    people = book.get("authors", []) + book.get("translators", []) + book.get("illustrators", [])
    for n in people:
        cur = names_ar.get(n) or wd_ar.get(n) or ""
        if cur and not is_latin(cur):
            if names_ar.get(n) != cur:
                names_ar[n] = cur
                changed = True
            continue
        names_ar[n] = translate_term(n, "The writer", is_name=True)
        changed = True

    coll_ar = book.setdefault("collections_ar", {})
    for c in book.get("collections", []):
        cur = coll_ar.get(c, "")
        if not cur or is_latin(cur):
            coll_ar[c] = translate_term(c, "The book series")
            changed = True

    short = short_description(book.get("description"))
    if short and (book.get("short_desc_src") != short or not book.get("short_desc_ar")):
        book["short_desc_src"] = short
        book["short_desc_ar"] = translate(short)
        changed = True
    return changed


def format_book(book):
    wd = book.get("wd", {})
    names_ar = book.get("names_ar", {})
    lines = [MARKER]

    title_ar = wd.get("title_ar") or book.get("title_ar_mt", "")
    lines.append(f"العنوان: {ar_name(book['title'], title_ar if not is_latin(title_ar) else '')}")

    wd_authors = {a.get("name_en"): a for a in wd.get("authors", [])}
    wd_list = wd.get("authors", [])
    for i, name in enumerate(book["authors"] or []):
        a = wd_authors.get(name) or (wd_list[i] if i < len(wd_list) else {})
        life = " - ".join(x for x in (fmt_year(a.get("birth")), fmt_year(a.get("death"))) if x)
        line = f"المؤلف: {ar_name(name, names_ar.get(name) or a.get('name_ar'))}"
        lines.append(line + (f" — {life}" if life else ""))
    if not book["authors"]:
        lines.append("المؤلف: غير مذكور")

    if book.get("translators"):
        lines.append("المترجم: " + "، ".join(ar_name(n, names_ar.get(n)) for n in book["translators"]))
    if book.get("illustrators"):
        lines.append("الرسام: " + "، ".join(ar_name(n, names_ar.get(n)) for n in book["illustrators"]))

    subj_ar = [SUBJECTS_AR.get(s, s) for s in book.get("subjects", [])]
    lines.append(f"التصنيف الموضوعي: {'، '.join(subj_ar) or 'غير مذكور'}")
    if book.get("collections"):
        coll_ar = book.get("collections_ar", {})
        lines.append("ضمن مجموعات: " + " | ".join(ar_name(c, coll_ar.get(c)) for c in book["collections"]))

    lines.append(f"سنة النشر الأصلية: {fmt_year(wd.get('pub_year')) or 'غير معروفة'}")

    if book.get("short_desc_ar"):
        lines.append(f"نبذة (ترجمة آلية): {book['short_desc_ar']}")
    elif SHOW_ENGLISH_IF_NOT_TRANSLATED and book.get("short_desc_src"):
        lines.append(f"نبذة (لم تُترجم): {book['short_desc_src']}")

    lines.append(f"رابط القراءة في صفحة واحدة: {book['single_page']}")
    return "\n".join(lines)


# ---------- التشغيل ----------

def cache_path(url):
    slug = url[len(BASE + "/ebooks/"):].replace("/", "__")
    return os.path.join(CACHE_DIR, slug + ".json")


def parse_args():
    p = argparse.ArgumentParser(description="جمع معلومات كتب Standard Ebooks")
    p.add_argument("--limit", type=int, default=MAX_BOOKS, help="عدد الكتب الجديدة المطلوب جمعها")
    p.add_argument("--delay", type=float, default=DELAY_SECONDS, help="ثوانٍ بين الطلبات")
    p.add_argument("--cache-dir", default=CACHE_DIR)
    p.add_argument("--out", default=OUT_FILE)
    p.add_argument("--skip-file", help="ملف JSON بقائمة روابط كتب مسجلة لا تُعاد")
    p.add_argument("--refresh-list", action="store_true", help="إعادة جلب قائمة روابط الكتب من الموقع")
    p.add_argument("--no-wikidata", action="store_true")
    p.add_argument("--no-translate", action="store_true")
    return p.parse_args()


def load_book(url):
    """الكتاب من الملف المؤقت إن وُجد، وإلا من الموقع (ثم يُحفظ مؤقتًا)."""
    path = cache_path(url)
    if os.path.exists(path):
        with open(path, encoding="utf-8") as f:
            book = json.load(f)
        # إكمال أي ترجمة فشلت سابقًا
        if fill_arabic(book):
            with open(path, "w", encoding="utf-8") as f:
                json.dump(book, f, ensure_ascii=False, indent=1)
        return book, False

    html = get(url)
    if not html:
        return None, True
    book = parse_book(url, html)
    if USE_WIKIDATA:
        book["wd"] = wikidata_info(book["wikipedia"])
    fill_arabic(book)
    with open(path, "w", encoding="utf-8") as f:
        json.dump(book, f, ensure_ascii=False, indent=1)
    return book, True


def main():
    global CACHE_DIR, DELAY_SECONDS, USE_WIKIDATA, TRANSLATE
    args = parse_args()
    CACHE_DIR = args.cache_dir
    DELAY_SECONDS = max(0.0, args.delay)
    USE_WIKIDATA = not args.no_wikidata
    TRANSLATE = not args.no_translate

    os.makedirs(CACHE_DIR, exist_ok=True)
    if args.refresh_list:
        try:
            os.remove(os.path.join(CACHE_DIR, "_list.json"))
        except FileNotFoundError:
            pass
    urls = list_book_urls()

    skip = set()
    if args.skip_file and os.path.exists(args.skip_file):
        with open(args.skip_file, encoding="utf-8") as f:
            skip = set(json.load(f))
    pending = [u for u in urls if u not in skip]
    if args.limit:
        pending_now = pending[:args.limit]
    else:
        pending_now = pending

    books, failed = [], []
    for i, url in enumerate(pending_now, 1):
        print(f"[{i}/{len(pending_now)}] {url}", flush=True)
        book, fetched = load_book(url)
        if book is None:
            failed.append(url)
        else:
            book["summary_ar"] = format_book(book)
            book["public_domain_note"] = public_domain_note(book)
            books.append(book)
        if fetched and i < len(pending_now):
            time.sleep(DELAY_SECONDS)

    result = {
        "books": books,
        "failed": failed,
        "total": len(urls),
        "remaining": len(pending) - len(books),
    }
    with open(args.out, "w", encoding="utf-8") as f:
        json.dump(result, f, ensure_ascii=False)

    print(f"تم: {len(books)} كتابًا، فشل {len(failed)}، المتبقي {result['remaining']} من {len(urls)}", flush=True)


if __name__ == "__main__":
    # ويندوز: الطباعة بالعربية في طرفية cp1252 تُسقط السكربت
    try:
        sys.stdout.reconfigure(encoding="utf-8")
        sys.stderr.reconfigure(encoding="utf-8")
    except AttributeError:
        pass
    main()
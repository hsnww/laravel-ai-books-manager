# -*- coding: utf-8 -*-
r"""
تنزيل كتاب كامل من Standard Ebooks (نسخة الصفحة الواحدة) إلى ملف نصي واحد،
مع وضع العلامة ##### قبل كل عنوان (كتاب، فصل، قسم...) لاستخدامها عند الاستيراد.

نسخة التطبيق من download_book-standardebooks.py (الأصل محفوظ في مجلد download-books).
يستدعيها Laravel من App\Jobs\DownloadStandardEbookJob. الإضافات على الأصل:
    - الرابط والملف الناتج من سطر الأوامر.
    - حذف صفحات الموقع التي ليست من الكتاب (صفحة العنوان، Imprint، Colophon، Uncopyright)
      والحواشي الختامية (أرقام الإحالة إليها تُحذف من النص أصلًا).
    - دمج العنوان الذي لا نص تحته في العنوان التالي: "Book I" ثم "I — Of the Division of Labour"
      يصيران عنوانًا واحدًا، فلا تنتج فصول فارغة عند التقسيم الآلي على #####.

التشغيل:
    pip install requests beautifulsoup4
    python download_text.py --url ".../text/single-page" --out book.txt

يطبع في آخر سطر JSON: {"out": ..., "sections": عدد الفصول, "chars": عدد الحروف}
"""

import argparse
import json
import sys
import time

import requests
from bs4 import BeautifulSoup, NavigableString

# ===== الإعدادات =====
URL = "https://standardebooks.org/ebooks/adam-smith/the-wealth-of-nations/text/single-page"
OUT_FILE = "the_wealth_of_nations.txt"
MARKER = "#####"
REMOVE_NOTE_NUMBERS = True   # حذف أرقام الإحالة إلى الحواشي من داخل النص
# أقسام الموقع التي ليست من نص الكتاب (epub:type أو id في الصفحة)
MATTER_TYPES = {"titlepage", "imprint", "colophon", "copyright-page", "endnotes", "loi", "toc", "halftitlepage"}
MATTER_IDS = {"titlepage", "imprint", "colophon", "uncopyright", "endnotes", "loi", "toc", "halftitlepage"}
# احتياط: عناوين الأقسام نفسها إن لم تحمل الصفحة epub:type
MATTER_TITLES = {"imprint", "colophon", "uncopyright", "endnotes", "list of illustrations", "table of contents"}
MIN_SECTION_CHARS = 300      # قسم أقصر من هذا يُضم إلى القسم التالي (عنوان جزء ووصفه مثلًا)
# =====================

HEADERS = {"User-Agent": "Mozilla/5.0 (BookDownloader/1.0; personal use)"}
HEADING_TAGS = ["h1", "h2", "h3", "h4", "h5", "h6"]
BLOCK_TAGS = ["p", "div", "li", "tr", "blockquote", "section", "article",
              "header", "footer", "table", "dd", "dt"]


def fetch(url, retries=5):
    for attempt in range(1, retries + 1):
        try:
            r = requests.get(url, headers=HEADERS, timeout=120)
            if r.status_code == 429:
                wait = r.headers.get("Retry-After")
                wait = int(wait) if wait and wait.isdigit() else 15 * attempt
                print(f"  الموقع طلب التمهل، انتظار {wait} ثانية...", flush=True)
                time.sleep(wait)
                continue
            r.raise_for_status()
            r.encoding = "utf-8"
            return r.text
        except requests.RequestException as e:
            print(f"  محاولة {attempt} فشلت: {e}", flush=True)
            time.sleep(5 * attempt)
    return None


def heading_text(tag):
    """نص العنوان في سطر واحد، مثل: Book I · Chapter II · Of the Principle..."""
    parts = [t.get_text(" ", strip=True) for t in tag.find_all(HEADING_TAGS + ["p"])] \
        if tag.name == "hgroup" else [tag.get_text(" ", strip=True)]
    return " — ".join(p for p in parts if p)


def is_matter(tag):
    types = set((tag.get("epub:type") or "").split())
    return bool(types & MATTER_TYPES) or (tag.get("id") or "") in MATTER_IDS


def build_text(html, keep_matter=False):
    soup = BeautifulSoup(html, "html.parser")

    # عناصر الموقع التي ليست من الكتاب
    for tag in soup(["script", "style", "noscript", "nav", "iframe"]):
        tag.decompose()
    for tag in soup.select("body > header, body > footer"):
        tag.decompose()

    root = soup.find("main") or soup.body or soup

    if not keep_matter:
        for tag in root.find_all(["section", "article", "aside"]):
            if not tag.decomposed and is_matter(tag):
                tag.decompose()

    if REMOVE_NOTE_NUMBERS:
        for a in root.select('a[epub\\:type~="noteref"], a.noteref'):
            a.decompose()

    # 1) العناوين: hgroup (عنوان رئيسي + فرعي) تُعامل كعنوان واحد
    for hg in root.find_all("hgroup"):
        text = heading_text(hg)
        hg.replace_with(NavigableString(f"\n\n{MARKER}\n{text}\n\n"))
    for h in root.find_all(HEADING_TAGS):
        text = heading_text(h)
        h.replace_with(NavigableString(f"\n\n{MARKER}\n{text}\n\n"))

    # 2) فواصل الأسطر بين الفقرات
    for br in root.find_all("br"):
        br.replace_with("\n")
    for tag in root.find_all(BLOCK_TAGS):
        tag.append("\n")

    text = clean(root.get_text())
    return text if keep_matter else tidy_sections(text)


def clean(text):
    out, blank = [], False
    for line in (" ".join(l.split()) for l in text.splitlines()):
        if line:
            out.append(line)
            blank = False
        elif not blank:
            out.append("")
            blank = True
    return "\n".join(out).strip() + "\n"


def tidy_sections(text):
    """يحذف أقسام الموقع المتبقية، ويدمج كل عنوان بلا نص (أو بسطر وصف قصير، مثل
    "Book I" ووصفه) في القسم الذي يليه: يُضم عنوانه إلى عنوان التالي ونصه إلى أول نصه."""
    lines = text.split("\n")
    preface, sections, current = [], [], None
    i = 0
    while i < len(lines):
        if lines[i] == MARKER:
            title = lines[i + 1] if i + 1 < len(lines) else ""
            current = {"title": title, "body": []}
            sections.append(current)
            i += 2
            continue
        (current["body"] if current else preface).append(lines[i])
        i += 1

    sections = [s for s in sections if s["title"].strip().lower() not in MATTER_TITLES]

    merged, titles, intro = [], [], []
    for n, s in enumerate(sections):
        body = "\n".join(s["body"]).strip()
        if len(body) < MIN_SECTION_CHARS and n < len(sections) - 1:
            titles.append(s["title"])
            if body:
                intro.append(body)
            continue
        merged.append({"title": " — ".join(titles + [s["title"]]),
                       "body": "\n\n".join(intro + [body]).strip()})
        titles, intro = [], []

    out = ["\n".join(preface).strip()] if "\n".join(preface).strip() else []
    for s in merged:
        out.append(f"{MARKER}\n{s['title']}\n\n{s['body']}")
    return "\n\n".join(out).strip() + "\n"


def main():
    p = argparse.ArgumentParser(description="تنزيل نص كتاب من Standard Ebooks")
    p.add_argument("--url", default=URL)
    p.add_argument("--out", default=OUT_FILE)
    p.add_argument("--keep-matter", action="store_true", help="إبقاء صفحات الموقع والحواشي كما في الأصل")
    args = p.parse_args()

    print(f"جلب الكتاب: {args.url}", flush=True)
    html = fetch(args.url)
    if html is None:
        print(json.dumps({"error": "تعذر تنزيل الصفحة"}, ensure_ascii=False))
        sys.exit(1)

    text = build_text(html, keep_matter=args.keep_matter)
    with open(args.out, "w", encoding="utf-8") as f:
        f.write(text)

    count = sum(1 for line in text.splitlines() if line == MARKER)
    print(json.dumps({"out": args.out, "sections": count, "chars": len(text)}, ensure_ascii=False))


if __name__ == "__main__":
    # ويندوز: الطباعة بالعربية في طرفية cp1252 تُسقط السكربت
    try:
        sys.stdout.reconfigure(encoding="utf-8")
        sys.stderr.reconfigure(encoding="utf-8")
    except AttributeError:
        pass
    main()

#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
تحويل كتاب مُصدَّر من المكتبة الشاملة (HTML) إلى نص بعلامات ##### قبل كل عنوان، لأداة
"استيراد من الشاملة" في لوحة الإدارة (App\\Services\\ShamelaImportService).

- يجمع الأجزاء بترتيب أسماء الملفات (001، 002 ... 010)، و"المقدمة" أولًا.
- يحذف رأس كل صفحة، ويصل الجملة المقطوعة بين صفحتين، ويحذف تكرار مستويات العنوان.
- يقرأ بيانات الكتاب من صفحة الغلاف (العنوان والمؤلف ووفاته والمحقق والناشر وسنة النشر).

الاستخدام:
    python html_to_txt.py --manifest files.json --out-dir DIR [--split-parts]
        [--keep-page-marks] [--no-join] [--keep-title-dups] [--keep-empty-sections]

files.json: [{"path": "مسار الملف", "name": "001.htm"}]؛ والملف htm أو html أو zip يحويها.
الناتج: ملف نصي (أو ملف لكل جزء) في DIR، وملخص JSON في DIR/result.json.
"""
import argparse, json, os, re, sys, zipfile
from html.parser import HTMLParser

SEP = "#####"
BLOCK = {"p", "div", "tr", "li", "h1", "h2", "h3", "h4", "h5", "h6", "table"}
VOID = {"br", "hr", "meta", "link", "img", "input"}
SKIP = {"script", "style", "head", "title"}
INVISIBLE = dict.fromkeys(map(ord, "‌‍‎‏‪‫‬﻿"), None)


class PageParser(HTMLParser):
    def __init__(self, heading_classes, headings_on, keep_marks):
        super().__init__(convert_charrefs=True)
        self.hc = set(heading_classes)
        self.headings_on = headings_on
        self.keep_marks = keep_marks
        self.out, self.stack = [], []
        self.skip = self.drop = self.head = 0
        self.hbuf = []
        self.pn_buf = None

    def _classes(self, attrs):
        return (dict(attrs).get("class") or "").split()

    def handle_starttag(self, tag, attrs):
        if tag in VOID:
            if tag == "br":
                self._w("\n")
            return
        cls = self._classes(attrs)
        kind = None
        if tag in SKIP:
            kind = "skip"
        elif "PageHead" in cls or "PartName" in cls:
            kind = "drop"
        elif "PageNumber" in cls:
            kind = "pagenum" if self.keep_marks else "drop"
        elif self.headings_on and any(c in self.hc for c in cls):
            kind = "heading"
        self.stack.append((tag, kind))
        if kind == "skip":
            self.skip += 1
        elif kind == "drop":
            self.drop += 1
        elif kind == "pagenum":
            self.drop += 1
            self.pn_buf = []
        elif kind == "heading":
            if self.head == 0:
                self.hbuf = []
            self.head += 1
        elif tag in BLOCK:
            self._w("\n")

    def handle_endtag(self, tag):
        for i in range(len(self.stack) - 1, -1, -1):
            if self.stack[i][0] == tag:
                kind = self.stack[i][1]
                del self.stack[i:]
                if kind == "skip":
                    self.skip -= 1
                elif kind == "drop":
                    self.drop -= 1
                elif kind == "pagenum":
                    self.drop -= 1
                    txt = "".join(self.pn_buf or []).strip()
                    self.pn_buf = None
                    if txt:
                        self.out.append(f"\n{txt}\n")
                elif kind == "heading":
                    self.head -= 1
                    if self.head == 0:
                        t = re.sub(r"\s+", " ", "".join(self.hbuf).translate(INVISIBLE).replace("\xa0", " ")).strip()
                        if t:
                            self.out.append(f"\n{SEP}\n{t}\n")
                        self.hbuf = []
                elif tag in BLOCK:
                    self._w("\n")
                return
        if tag == "p":          # الشاملة تكتب </p> دون <p> افتتاحية
            self._w("\n")

    def _w(self, s):
        if self.pn_buf is not None and self.drop and not self.skip:
            self.pn_buf.append(s)
            return
        if self.skip or self.drop:
            return
        (self.hbuf if self.head else self.out).append(s)

    def handle_data(self, data):
        self._w(data)


def natural_key(name):
    base = os.path.basename(name)
    # "المقدمة.htm" قبل "الكتاب.htm" و"001.htm"
    intro = 0 if re.match(r"(ال)?مقدمة", base) else 1
    return intro, [int(t) if t.isdecimal() else t for t in re.split(r"(\d+)", base)]


def decode(raw):
    for enc in ("utf-8-sig", "cp1256"):
        try:
            return raw.decode(enc)
        except UnicodeDecodeError:
            pass
    return raw.decode("utf-8", errors="replace")


def tidy(t):
    t = t.translate(INVISIBLE).replace("\xa0", " ").replace("\r", "")
    t = re.sub(r"[ \t]+", " ", t)
    t = re.sub(r" ?\n ?", "\n", t)
    return t.strip("\n")


def norm(s):
    return re.sub(r"[^\w]", "", s.translate(INVISIBLE))


def drop_title_dups(text):
    lines = text.split("\n")
    out, i = [], 0
    while i < len(lines):
        out.append(lines[i])
        if lines[i] == SEP and i + 1 < len(lines):
            title = lines[i + 1]
            out.append(title)
            target = norm(title)
            j, acc, cand = i + 2, "", []
            while j < len(lines) and len(acc) < len(target):
                if lines[j].strip() == "":
                    cand.append(j); j += 1; continue
                n = norm(lines[j])
                if target.startswith(acc + n):
                    acc += n; cand.append(j); j += 1
                else:
                    break
            if acc == target and acc:
                i = j          # تخطَّ الأسطر المكررة
                continue
            i += 2
            continue
        i += 1
    return "\n".join(out)


END = tuple(".؟?!:؛\"»}])…")
MAX_BYTES = 400 * 1024 * 1024   # مجموع HTML بعد فك الضغط
MAX_TITLE = 190                 # حد عنوان الفصل في النظام: 200 حرف


class ConvertError(Exception):
    """خطأ متوقع: code يترجمه التطبيق، وdetail اسم الملف المعني"""

    def __init__(self, code, detail=""):
        super().__init__(f"{code}: {detail}")
        self.code, self.detail = code, detail


def load_sources(manifest):
    """[(اسم الملف، قارئ محتواه)] مرتبة؛ ملفات zip تُقرأ من الذاكرة ولا تُفك على القرص"""
    sources, total = [], 0
    for item in manifest:
        path, name = item["path"], item["name"]
        if name.lower().endswith(".zip"):
            try:
                z = zipfile.ZipFile(path)
            except zipfile.BadZipFile:
                raise ConvertError("bad_zip", name)
            for info in z.infolist():
                entry = info.filename
                if not info.flag_bits & 0x800:   # ويندوز يحفظ الأسماء العربية بترميز قديم
                    try:
                        entry = entry.encode("cp437").decode("cp720")
                    except UnicodeError:
                        pass
                if info.is_dir() or "__MACOSX" in entry or not re.search(r"\.html?$", entry, re.I):
                    continue
                if info.flag_bits & 0x1:
                    raise ConvertError("bad_zip", name)
                total += info.file_size
                sources.append((os.path.basename(entry), lambda z=z, info=info: z.read(info)))
        else:
            total += os.path.getsize(path)
            sources.append((name, lambda path=path: open(path, "rb").read()))
        if total > MAX_BYTES:
            raise ConvertError("too_large", name)
    return sorted(sources, key=lambda s: natural_key(s[0]))


def read_pages(html, heading_classes, keep_marks):
    """[(نص الصفحة، هل هي صفحة كتاب؟)]؛ صفحة الغلاف بلا PageHead"""
    res = []
    for ch in re.split(r"<div class=['\"]PageText['\"]>", html)[1:]:
        is_page = "PageHead" in ch
        ps = PageParser(heading_classes, is_page, keep_marks)
        ps.feed(ch)
        ps.close()
        res.append((tidy("".join(ps.out)), is_page))
    return res


def convert(pages, join=True, title_dups=False):
    parts, last = [], ""
    for pg, is_page in pages:
        if not pg:
            continue
        if parts:
            joinable = (join and is_page and not last.endswith(END)
                        and not pg.startswith(SEP) and last.split("\n")[-1].strip() != SEP)
            parts.append(" " if joinable else "\n")
        parts.append(pg)
        last = pg
    book = re.sub(r"\n{3,}", "\n\n", "".join(parts))
    if not title_dups:
        book = drop_title_dups(book)
    return re.sub(r"\n{3,}", "\n\n", book).strip() + "\n"


def to_sections(text):
    """[عنوان أو None (ما قبل أول علامة)، أسطر النص]"""
    sections = [[None, []]]
    lines = iter(text.split("\n"))
    for line in lines:
        if line == SEP:
            sections.append([next(lines, "").strip(), []])
        elif line.strip():
            sections[-1][1].append(line.strip())
    return [s for s in sections if s[0] is not None or s[1]]


def merge_empty(sections):
    """عنوان لا نص تحته يُضم إلى العنوان التالي («باب الطهارة — فصل في المياه») فلا يصير فصلًا فارغًا"""
    out = []
    for title, body in sections:
        prev = out[-1] if out else None
        if title and prev and prev[0] and not prev[1] and len(prev[0]) + 3 + len(title) <= MAX_TITLE:
            prev[0], prev[1] = f"{prev[0]} — {title}", body
        else:
            out.append([title, body])
    return out


def render(sections):
    """فقرة في كل سطر وبينها سطر فارغ: لا يخلط قارئ التطبيق الفقرات القصيرة بأسطر مكسورة"""
    blocks = [(f"{SEP}\n{t}\n\n" if t is not None else "") + "\n\n".join(b) for t, b in sections]
    return "\n\n".join(b.rstrip("\n") for b in blocks) + "\n"


# --- بيانات الغلاف ---------------------------------------------------------

def hijri_to_gregorian(year):
    return int(year * 0.970224 + 621.577)


def year_in(text, allow_bare=False):
    """سنة ميلادية من "1407 هـ - 1987 م" أو "1388 هـ"، أو رقم مجرد إن سُمح به"""
    m = re.search(r"(\d{4})\s*م(?!\w)", text)
    if m:
        return int(m.group(1))
    m = re.search(r"(\d{3,4})\s*ه", text)
    if m:
        return hijri_to_gregorian(int(m.group(1)))
    m = re.search(r"\b(\d{4})\b", text) if allow_bare else None
    if not m:
        return None
    y = int(m.group(1))
    return y if y >= 1500 else hijri_to_gregorian(y)


def cover_meta(cover, html):
    """بيانات الكتاب من نص صفحة الغلاف ("المؤلف: ..." في كل سطر)"""
    lines = [l.strip() for l in cover.split("\n") if l.strip()]
    fields = {}
    for line in lines:
        m = re.match(r"([^:]{2,40}?)\s*:\s*(.+)$", line)
        if m:
            fields.setdefault(m.group(1).strip(), m.group(2).strip())

    def first(*names):
        return next((fields[n] for n in names if fields.get(n)), "")

    title = first("الكتاب", "اسم الكتاب")
    if not title:
        m = re.search(r"<title>(.*?)</title>", html, re.S)
        title = re.sub(r"\s+-\s+(جـ?|الجزء|المقدمة|الكتاب)\b.*$", "", tidy(m.group(1))) if m else ""
    title = re.sub(r"\s*\[[^\]]*\]\s*", " ", title).strip(" .") or title

    raw_author = first("المؤلف", "المؤلفون", "تأليف", "المصنف")
    death = None
    for group in re.findall(r"\(([^()]*)\)", raw_author):
        m = re.search(r"(\d{1,4})\s*ه", group)
        if m and re.search(r"(^|\s)ت\s|المتوف|وفاة|[-–]\s*\d{1,4}\s*ه", " " + group):
            # "(661 - 728 هـ)": الوفاة هي الأخيرة قبل "هـ"
            death = hijri_to_gregorian(int(m.group(1)))
        else:
            m = re.search(r"(?:^|\s)(?:ت|المتوفى)\s*:?\s*(\d{4})\s*م", group)
            death = int(m.group(1)) if m else death
    author = re.sub(r"\s*\((?=[^()]*(?:\d|المتوف))[^()]*\)", "", raw_author)
    author = re.sub(r"\s+", " ", author).strip(" .،")
    if not author and lines:      # سطر الغلاف الأول: "اسم الكتاب (المؤلف المختصر)"
        m = re.search(r"\(([^()\d]{3,80})\)$", lines[0])
        author = m.group(1).strip() if m else ""

    return {
        "title": title,
        "author": author,
        "author_death_year": death,
        "editor": first("المحقق", "تحقيق", "حققه", "دراسة وتحقيق", "تحقيق ودراسة", "تحقيق وتعليق", "إعداد وتصنيف",
                        "المترجم", "ترجمة", "اعتنى به", "ضبط وتحقيق"),
        "publisher": first("الناشر", "دار النشر"),
        "publication_year": year_in(first("الطبعة")) or year_in(first("عام النشر", "سنة النشر"), True),
        "category": first("القسم"),
    }


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--manifest", required=True)
    ap.add_argument("--out-dir", required=True)
    ap.add_argument("--heading-classes", default="title")
    ap.add_argument("--split-parts", action="store_true")
    ap.add_argument("--keep-page-marks", action="store_true")
    ap.add_argument("--no-join", action="store_true")
    ap.add_argument("--keep-title-dups", action="store_true")
    ap.add_argument("--keep-empty-sections", action="store_true")
    a = ap.parse_args()

    hc = [c.strip() for c in a.heading_classes.split(",")]
    os.makedirs(a.out_dir, exist_ok=True)

    def finish(data, code=0):
        with open(os.path.join(a.out_dir, "result.json"), "w", encoding="utf-8") as f:
            json.dump(data, f, ensure_ascii=False)
        sys.exit(code)

    def write(number, label, pages):
        text = convert(pages, not a.no_join, a.keep_title_dups)
        sections = to_sections(text)
        if not a.keep_empty_sections:
            sections = merge_empty(sections)
        out = f"part_{number:03d}.txt"
        with open(os.path.join(a.out_dir, out), "w", encoding="utf-8", newline="\n") as f:
            f.write(render(sections))
        return {
            "file": out, "label": label, "pages": sum(1 for _, p in pages if p),
            "words": sum(len(l.split()) for _, b in sections for l in b),
            "sections": len(sections),
            "titles": [(t or b[0])[:MAX_TITLE] for t, b in sections[:300]],
        }

    try:
        with open(a.manifest, encoding="utf-8") as f:
            sources = load_sources(json.load(f))
        if not sources:
            raise ConvertError("no_html")
        outputs, merged, meta = [], [], None
        for i, (name, read) in enumerate(sources):
            html = decode(read())
            pages = read_pages(html, hc, a.keep_page_marks)
            if not any(p and t for t, p in pages):
                raise ConvertError("not_shamela", name)
            if meta is None:
                meta = cover_meta(next((t for t, p in pages if not p), ""), html)
            if a.split_parts:
                stem = os.path.splitext(name)[0]
                outputs.append(write(i + 1, str(int(stem)) if stem.isdecimal() else stem, pages))
            else:
                # الغلاف يتكرر في كل جزء: يكفي غلاف الأول
                merged += pages if i == 0 else [p for p in pages if p[1]]
        if not a.split_parts:
            outputs.append(write(1, "", merged))
    except ConvertError as e:
        finish({"error": e.code, "detail": e.detail}, 2)

    finish({"meta": meta, "files": [n for n, _ in sources], "outputs": outputs})


if __name__ == "__main__":
    main()

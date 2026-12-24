"""
يبني خطوط الموقع وأيقوناته لتُخدم من نطاقنا بدل الخدمات الخارجية (أسرع عرض للصفحة):

  1) خطوط Google (IBM Plex Sans Arabic وInter وLiterata وNoto Naskh Arabic): تُنزَّل ملفات woff2
     إلى resources/fonts/web ويُكتب resources/css/fonts.css.
  2) أيقونات Font Awesome 6.0.0: يُؤخذ من الحزمة الرسمية ما تستعمله القوالب فقط (ملف الخط مصغَّر
     إلى هذه الأيقونات) إلى resources/fonts/fa ويُكتب resources/css/icons.css.

Vite يضمّهما إلى public/build بأسماء فيها بصمة المحتوى، فيُخزَّنان في المتصفح دائمًا.

أعد تشغيله بعد إضافة أيقونة fa-... جديدة في القوالب (وإلا ظهرت فارغة)، ثم npm run build:

    python -m pip install fonttools brotli
    python tools/build-web-fonts.py            # الأيقونات فقط
    python tools/build-web-fonts.py --fonts    # والخطوط أيضًا (تنزيل من Google)
"""

import io
import json
import re
import subprocess
import sys
import tarfile
import tempfile
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
CSS_DIR = ROOT / "resources/css"
FA_VERSION = "6.0.0"

GOOGLE_CSS = (
    "https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700"
    "&family=Inter:wght@400;500;600;700&family=Literata:opsz,wght@7..72,400;7..72,600;7..72,700"
    "&family=Noto+Naskh+Arabic:wght@400;500;600;700&display=swap"
)
# متصفح حديث: Google يعطيه woff2 مقسمًا حسب الحروف (unicode-range)، فلا يُنزَّل إلا ما تحتاجه الصفحة
CHROME_UA = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36"

# أيقونات تُركَّب أسماؤها في القوالب (fa-arrow-{{ $rtl ? 'right' : 'left' }})
EXTRA_ICONS = {f"fa-{b}-{d}" for b in ("arrow", "chevron") for d in ("left", "right", "up", "down")}


def fetch(url: str) -> bytes:
    req = urllib.request.Request(url, headers={"User-Agent": CHROME_UA})
    with urllib.request.urlopen(req, timeout=60) as r:
        return r.read()


# الخطوط العربية: Google يفصل الحروف العربية عن اللاتينية في ملفين لكل وزن، والمسافة والأرقام في اللاتيني،
# فالنص العربي يحتاج الملفين معًا، ويقفز عند وصول الثاني. نصنع لكل وزن ملفًا واحدًا (عربي + لاتيني)
# من ملفات الخط الكاملة في مستودع Google الرسمي (OFL).
GOOGLE_FONTS_REPO = "https://raw.githubusercontent.com/google/fonts/main/ofl/"
MERGE_SOURCES = {
    "IBM Plex Sans Arabic": {
        400: "ibmplexsansarabic/IBMPlexSansArabic-Regular.ttf",
        500: "ibmplexsansarabic/IBMPlexSansArabic-Medium.ttf",
        600: "ibmplexsansarabic/IBMPlexSansArabic-SemiBold.ttf",
        700: "ibmplexsansarabic/IBMPlexSansArabic-Bold.ttf",
    },
    # خط متغير: ملف واحد لكل الأوزان
    "Noto Naskh Arabic": {w: "notonaskharabic/NotoNaskhArabic%5Bwght%5D.ttf" for w in (400, 500, 600, 700)},
}


def unicode_set(ranges: str) -> set[int]:
    out: set[int] = set()
    for part in ranges.split(","):
        part = part.strip().removeprefix("U+")
        if "-" in part:
            a, b = part.split("-")
            out.update(range(int(a, 16), int(b, 16) + 1))
        elif part:
            out.add(int(part, 16))
    return out


def merge_arabic_latin(css: str, out_dir: Path) -> str:
    from fontTools import subset

    block_re = re.compile(r"/\* ([\w-]+) \*/\s*@font-face \{(.*?)\}\s*", re.S)
    blocks = [(m, m.group(1), m.group(2)) for m in block_re.finditer(css)]

    def key(body: str) -> tuple[str, int]:
        return re.search(r"font-family: '([^']+)'", body).group(1), int(re.search(r"font-weight: (\d+)", body).group(1))

    built: dict[str, str] = {}  # مصدر → اسم الملف المدمج (الخط المتغير يُبنى مرة)
    replace: dict[str, str] = {}
    for m, sub, body in blocks:
        family, weight = key(body)
        source = MERGE_SOURCES.get(family, {}).get(weight)
        if sub != "arabic" or not source:
            continue
        latin = next(b for _, s, b in blocks if s == "latin" and key(b) == (family, weight))
        ranges = re.search(r"unicode-range: ([^;]+);", body).group(1) + ", " + re.search(r"unicode-range: ([^;]+);", latin).group(1)
        if source not in built:
            font = subset.load_font(io.BytesIO(fetch(GOOGLE_FONTS_REPO + source)), subset.Options())
            opts = subset.Options()
            opts.flavor = "woff2"
            opts.layout_features = ["*"]
            opts.name_IDs = ["*"]
            sub_ = subset.Subsetter(opts)
            sub_.populate(unicodes=unicode_set(ranges))
            sub_.subset(font)
            buf = io.BytesIO()
            subset.save_font(font, buf, opts)
            name = family.lower().replace(" ", "") + ("" if "%5B" in source else f"-{weight}") + "-arabic-latin.woff2"
            (out_dir / name).write_bytes(buf.getvalue())
            built[source] = name
            print(f"merged {name}: {len(buf.getvalue()) // 1024}KB")
        new = re.sub(r"url\('[^']+'\)", f"url('../fonts/web/{built[source]}')", m.group(0))
        new = re.sub(r"unicode-range: [^;]+;", f"unicode-range: {ranges};", new)
        replace[m.group(0)] = new
        replace[next(mm.group(0) for mm, s, b in blocks if s == "latin" and key(b) == (family, weight))] = ""

    for old, new in replace.items():
        css = css.replace(old, new)
    return css


def build_google_fonts() -> None:
    out_dir = ROOT / "resources/fonts/web"
    out_dir.mkdir(parents=True, exist_ok=True)
    for old in out_dir.glob("*.woff2"):
        old.unlink()

    css = fetch(GOOGLE_CSS).decode()
    names: dict[str, str] = {}

    def local(m: re.Match) -> str:
        url = m.group(1)
        if url not in names:
            # .../s/ibmplexsansarabic/v15/Qw3CZ....woff2 → ibmplexsansarabic-Qw3CZ....woff2
            parts = url.split("/")
            names[url] = f"{parts[-3]}-{parts[-1]}"
            (out_dir / names[url]).write_bytes(fetch(url))
        return f"url('../fonts/web/{names[url]}')"

    css = re.sub(r"url\((https://fonts\.gstatic\.com/[^)]+)\)", local, css)
    css = merge_arabic_latin(css, out_dir)
    # ملفات Google التي حلّ محلها ملف مدمج
    for f in out_dir.glob("*.woff2"):
        if f.name not in css:
            f.unlink()
    (CSS_DIR / "fonts.css").write_text(
        "/* خطوط Google مستضافة على الموقع. يولّده tools/build-web-fonts.py --fonts: لا تعدّله يدويًا */\n" + css,
        encoding="utf-8",
    )

    # خطوط الواجهة تُطلب مع الصفحة (preload في partials/fonts) فتصل قبل الرسم الأول ولا يقفز النص عند وصولها:
    # أوزان العربية الثلاثة الظاهرة أعلى الصفحات (400 و500 و600) للصفحات العربية، وInter (ملف واحد لكل الأوزان) لغيرها، وأيقونات solid للكل
    def file_for(family: str, subset_name: str, weight: int = 400) -> str:
        for m in re.finditer(r"/\* ([\w-]+) \*/\s*@font-face \{(.*?)\}", css, re.S):
            body = m.group(2)
            if m.group(1) == subset_name and f"font-family: '{family}'" in body and f"font-weight: {weight}" in body:
                return "resources/fonts/web/" + re.search(r"web/([^']+)'", body).group(1)
        raise SystemExit(f"no {family} {subset_name} {weight} in Google CSS")

    # (أزرار المشاركة في أعلى صفحة الكتاب تستعمل أيقونات brands، وملفها 2KB فقط)
    icons = ["resources/fonts/fa/fa-solid-900.woff2", "resources/fonts/fa/fa-brands-400.woff2"]
    preload = {
        # (ملف "arabic" هنا هو المدمج: الحروف العربية مع المسافة والأرقام اللاتينية)
        "rtl": [file_for("IBM Plex Sans Arabic", "arabic", w) for w in (400, 500, 600)] + icons,
        "ltr": [file_for("Inter", "latin")] + icons,
        # خط القراءة (ملف واحد لكل الأوزان) لصفحات الكتب فقط، حسب اتجاه لغة المحتوى: عنوان الكتاب ونصه به
        "read": {"rtl": file_for("Noto Naskh Arabic", "arabic"), "ltr": file_for("Literata", "latin")},
    }
    (out_dir / "preload.json").write_text(json.dumps(preload, indent=4) + "\n", encoding="utf-8")
    print(f"fonts: {len(names)} files; preload {preload}")


def used_icons() -> set[str]:
    names = set(EXTRA_ICONS)
    for folder in ("resources/views", "resources/js", "app"):
        for f in (ROOT / folder).rglob("*"):
            if f.suffix in (".php", ".js") and f.is_file():
                names.update(re.findall(r"\bfa-[a-z0-9]+(?:-[a-z0-9]+)*", f.read_text(encoding="utf-8", errors="ignore")))
    return names


def top_level_rules(css: str):
    """(المحدِّد، الجسم كاملًا) لكل قاعدة في المستوى الأعلى، و@media/@keyframes كتلة واحدة"""
    i, depth, start = 0, 0, 0
    while i < len(css):
        c = css[i]
        if c == "{":
            depth += 1
        elif c == "}":
            depth -= 1
            if depth == 0:
                block = css[start : i + 1].strip()
                yield block[: block.index("{")].strip(), block
                start = i + 1
        i += 1


def build_icons() -> None:
    from fontTools import subset

    with tempfile.TemporaryDirectory() as tmp:
        subprocess.run(
            ["npm", "pack", f"@fortawesome/fontawesome-free@{FA_VERSION}", "--silent", "--pack-destination", tmp],
            check=True, shell=sys.platform == "win32", stdout=subprocess.DEVNULL,
        )
        tgz = next(Path(tmp).glob("*.tgz"))
        with tarfile.open(tgz) as t:
            css = t.extractfile("package/css/all.css").read().decode()
            fonts = {n: t.extractfile(f"package/webfonts/{n}.ttf").read()
                     for n in ("fa-solid-900", "fa-regular-400", "fa-brands-400")}

    wanted = used_icons()
    kept, codepoints, found = [], set(), set()
    icon_rule = re.compile(r"^\.(fa-[a-z0-9-]+)::?before$")
    for selector, block in top_level_rules(css):
        if selector.startswith("@font-face"):
            # ما يخص FA 6 فقط (الأسماء القديمة "Font Awesome 5" و"FontAwesome" لا تستعملها القوالب)
            if "Font Awesome 6" in block:
                block = re.sub(r', url\("[^"]+\.ttf"\) format\("truetype"\)', "", block)
                block = block.replace('url("../webfonts/', 'url("../fonts/fa/')
                kept.append(block)
            continue
        sels = [s.strip() for s in selector.split(",")]
        if all(icon_rule.match(s) for s in sels):
            names = [icon_rule.match(s).group(1) for s in sels]
            if not wanted.intersection(names):
                continue
            found.update(n for n in names if n in wanted)
            cp = re.search(r'content:\s*"\\([0-9a-f]+)"', block)
            if cp:
                codepoints.add(int(cp.group(1), 16))
        kept.append(block)

    out_dir = ROOT / "resources/fonts/fa"
    out_dir.mkdir(parents=True, exist_ok=True)
    for name, data in fonts.items():
        font = subset.load_font(io.BytesIO(data), subset.Options())
        opts = subset.Options()
        opts.flavor = "woff2"
        opts.layout_features = ["*"]
        sub = subset.Subsetter(opts)
        sub.populate(unicodes=codepoints)
        sub.subset(font)
        buf = io.BytesIO()
        subset.save_font(font, buf, opts)
        (out_dir / f"{name}.woff2").write_bytes(buf.getvalue())
        print(f"{name}: {len(data) // 1024}KB -> {len(buf.getvalue()) // 1024}KB")

    header = (
        f"/* Font Awesome Free {FA_VERSION} (أيقونات CC BY 4.0، خطوط OFL 1.1، الكود MIT: fontawesome.com/license/free)\n"
        "   الأيقونات التي تستعملها القوالب فقط. يولّده tools/build-web-fonts.py: لا تعدّله يدويًا */\n"
    )
    (CSS_DIR / "icons.css").write_text(header + "\n".join(kept) + "\n", encoding="utf-8")
    # أسماء fa-* ليست أيقونات (fa-spin، fa-fw...) أو أخطاء إملائية: تُعرض للمراجعة فقط
    utilities = {s[1:] for s, _ in top_level_rules(css) if re.match(r"^\.fa-[a-z0-9-]+$", s)}
    missing = sorted(wanted - found - utilities)
    print(f"icons: {len(found)} kept, {len(codepoints)} glyphs; not found in FA {FA_VERSION}: {', '.join(missing) or 'none'}")


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    if "--fonts" in sys.argv:
        build_google_fonts()
    build_icons()

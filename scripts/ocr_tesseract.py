"""Free OCR for scanned PDFs: Tesseract (best model when available) + layout-aware cleanup.

Usage: ocr_tesseract.py <pdf> <lang> [tessdata_dir]
Prints {"pages": ["...", ...]} — one cleaned text per page, in order.
Pages are processed in parallel across CPU cores.

Cleanup steps (measured on scanned Arabic books):
  * crop the scanner margins (border lines and edge stripes become stray symbols)
  * drop low-confidence tokens that contain no letters
  * rebuild paragraphs: a line clearly shorter than the column ends its paragraph
"""
import json
import os
import re
import statistics
import sys
from multiprocessing import Pool

import fitz  # PyMuPDF
import pytesseract
from PIL import Image

WINDOWS_TESSERACT = r'C:\Program Files\Tesseract-OCR\tesseract.exe'
if os.name == 'nt' and os.path.exists(WINDOWS_TESSERACT):
    pytesseract.pytesseract.tesseract_cmd = WINDOWS_TESSERACT

LETTER = re.compile(r'[A-Za-z\u0621-\u064A\u0671-\u06D3]')
MARKS = re.compile(r'[\u200e\u200f\u202a-\u202e\u0640]')  # direction marks, tatweel

CROP = 0.05            # fraction trimmed from each edge
MIN_CONFIDENCE = 50    # below this, letter-free tokens are treated as noise
SHORT_LINE = 0.75      # line narrower than this share of the column ends a paragraph


def keep_token(text: str, conf: float) -> bool:
    if LETTER.search(text):
        return True
    return conf >= MIN_CONFIDENCE and any(ch.isdigit() for ch in text)


def page_text(image: Image.Image, lang: str) -> str:
    data = pytesseract.image_to_data(image, lang=lang, config='--psm 6', output_type=pytesseract.Output.DICT)

    tokens = {}
    for i, word in enumerate(data['text']):
        word = MARKS.sub('', word).strip()
        if not word or not keep_token(word, float(data['conf'][i])):
            continue
        key = (data['block_num'][i], data['par_num'][i], data['line_num'][i])
        tokens.setdefault(key, []).append((data['left'][i], data['width'][i], word))

    rows = []
    for words in tokens.values():
        # رموز من حرف واحد على حافتي السطر (يمينًا ويسارًا) بقايا هوامش المسح:
        # تُحذف ولا تُحسب في عرض السطر. الكلمات تبقى بترتيب قراءة Tesseract.
        while words:
            leftmost = min(words, key=lambda t: t[0])
            rightmost = max(words, key=lambda t: t[0] + t[1])
            edge = next((t for t in (leftmost, rightmost) if len(t[2]) == 1), None)
            if edge is None:
                break
            words.remove(edge)
        if len(LETTER.findall(''.join(w for _, _, w in words))) < 2:
            continue
        rows.append({
            'words': [w for _, _, w in words],
            'x0': min(t[0] for t in words),
            'x1': max(t[0] + t[1] for t in words),
        })
    if not rows:
        return ''

    widths = sorted(l['x1'] - l['x0'] for l in rows)
    column = statistics.median(widths[len(widths) // 2:])  # typical full-line width

    paragraphs, current = [], []
    for line in rows:
        current.append(' '.join(line['words']))
        if line['x1'] - line['x0'] < SHORT_LINE * column:
            paragraphs.append(' '.join(current))
            current = []
    if current:
        paragraphs.append(' '.join(current))
    return '\n\n'.join(paragraphs)


def ocr_page(args):
    pdf, index, lang, tessdata = args
    if tessdata:
        # متغير بيئة بدل --tessdata-dir: لا مشاكل اقتباس مع المسارات التي فيها مسافات
        os.environ['TESSDATA_PREFIX'] = tessdata
    doc = fitz.open(pdf)  # نحتفظ بالمستند: بعض إصدارات PyMuPDF تُلغي الصفحة إن حُرِّر مستندها
    pix = doc[index].get_pixmap(dpi=300, colorspace=fitz.csGRAY)
    image = Image.frombytes('L', (pix.width, pix.height), pix.samples)
    w, h = image.size
    image = image.crop((int(w * CROP), int(h * CROP), int(w * (1 - CROP)), int(h * (1 - CROP))))
    return page_text(image, lang)


def main():
    pdf, lang = sys.argv[1], sys.argv[2]
    tessdata = sys.argv[3] if len(sys.argv) > 3 else None
    count = len(fitz.open(pdf))
    with Pool(min(count, os.cpu_count() or 1)) as pool:
        pages = pool.map(ocr_page, [(pdf, i, lang, tessdata) for i in range(count)])
    sys.stdout.write(json.dumps({'pages': pages}, ensure_ascii=False))


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8')  # Windows consoles default to a legacy code page
    try:
        main()
    except Exception as e:
        sys.stdout.write(json.dumps({'error': str(e)}, ensure_ascii=False))
        sys.exit(1)

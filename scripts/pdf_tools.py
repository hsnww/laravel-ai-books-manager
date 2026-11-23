"""PDF utilities for the book splitter (PyMuPDF).

Every command prints one JSON object to stdout.

  info   <pdf>                              -> {"pages": N}
  thumbs <pdf> <out_dir> <width_px>         -> renders p0001.png ... (skips existing files)
  page   <pdf> <page_number> <out_png> <width_px>
  split  <pdf> <spec.json>                  -> spec: [{"start": 1, "end": 12, "out": "/path/0001.pdf"}, ...]
"""
import json
import os
import sys

import fitz  # PyMuPDF


def out(payload):
    sys.stdout.write(json.dumps(payload, ensure_ascii=False))
    sys.stdout.flush()


def render(page, path, width):
    zoom = width / page.rect.width
    page.get_pixmap(matrix=fitz.Matrix(zoom, zoom), colorspace=fitz.csGRAY).save(path)


def main(argv):
    cmd = argv[1]
    doc = fitz.open(argv[2])

    if cmd == 'info':
        return out({'pages': len(doc)})

    if cmd == 'thumbs':
        out_dir, width = argv[3], int(argv[4])
        os.makedirs(out_dir, exist_ok=True)
        made = 0
        for i, page in enumerate(doc, start=1):
            path = os.path.join(out_dir, f'p{i:04d}.png')
            if not os.path.exists(path):
                render(page, path, width)
                made += 1
        return out({'pages': len(doc), 'rendered': made})

    if cmd == 'page':
        number, path, width = int(argv[3]), argv[4], int(argv[5])
        if not 1 <= number <= len(doc):
            raise ValueError(f'page {number} out of range 1..{len(doc)}')
        render(doc[number - 1], path, width)
        return out({'page': number, 'path': path})

    if cmd == 'split':
        with open(argv[3], encoding='utf-8') as f:
            spec = json.load(f)
        written = []
        for part in spec:
            start, end = int(part['start']), int(part['end'])
            if not 1 <= start <= end <= len(doc):
                raise ValueError(f'invalid range {start}-{end} for {len(doc)} pages')
            os.makedirs(os.path.dirname(part['out']), exist_ok=True)
            piece = fitz.open()
            piece.insert_pdf(doc, from_page=start - 1, to_page=end - 1)
            piece.save(part['out'], garbage=3, deflate=True)
            piece.close()
            written.append({'out': part['out'], 'pages': end - start + 1})
        return out({'parts': written})

    raise ValueError(f'unknown command: {cmd}')


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8')  # Windows consoles default to a legacy code page
    try:
        main(sys.argv)
    except Exception as e:  # report errors as JSON so PHP can show them
        out({'error': str(e)})
        sys.exit(1)

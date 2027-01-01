#!/usr/bin/env bash
# يولّد أيقونات الموقع وصور المشاركة من ملفات SVG (public/favicon.svg و resources/brand).
# يعمل داخل صورة Docker المحلية: فيها rsvg-convert وخط Tajawal وPython. شغّله بعد تغيير الشعار أو الاسم:
#   bash tools/build-brand-images.sh
set -euo pipefail
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")/.."
root="$(pwd -W 2>/dev/null || pwd)"
docker run --rm -i --user root -v "$root:/w" -w /w --entrypoint sh ai-books-manager:latest <<'SH'
set -e
for l in ar en; do rsvg-convert -w 1200 -h 630 resources/brand/og-home-$l.svg -o public/images/og-home-$l.png; done
rsvg-convert -w 180 -h 180 resources/brand/apple-touch-icon.svg -o public/apple-touch-icon.png
rsvg-convert -w 512 -h 512 public/favicon.svg -o public/images/logo-512.png
rsvg-convert -w 96 -h 96 public/favicon.svg -o public/images/favicon.png   # لوحة الإدارة (Filament)
for s in 16 32 48; do rsvg-convert -w $s -h $s public/favicon.svg -o /tmp/i$s.png; done
python3 - <<'PY'
import struct
sizes = [16, 32, 48]
data = [open(f'/tmp/i{s}.png', 'rb').read() for s in sizes]
offset = 6 + 16 * len(sizes)
head = struct.pack('<HHH', 0, 1, len(sizes))
for s, d in zip(sizes, data):
    head += struct.pack('<BBBBHHII', s, s, 0, 0, 1, 32, len(d), offset)
    offset += len(d)
open('public/favicon.ico', 'wb').write(head + b''.join(data))
PY
SH

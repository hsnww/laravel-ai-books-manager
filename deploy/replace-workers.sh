#!/bin/sh
# يستبدل عمّال الطابور على الخادم بعد تحديث حاوية الموقع. يشغّله deploy/deploy.sh منفصلًا عن جلسة SSH.
#
# العمّال المحليون (queue-local) أولًا وبسرعة: مهامهم 15-30 ثانية وتتحمل الإعادة، فيُمهلون دقيقة
# لا 15 دقيقة. كان Docker ينتظر مهمة واحدة عالقة 15 دقيقة كاملة قبل تشغيل أي عامل جديد،
# فتتوقف المعالجة كلها (2026-12-15). ثم يُستبدل الباقون، وانتظارهم لا يوقف المعالجة المحلية.
set -u
cd "$(dirname "$0")"
DC="docker compose -f docker-compose.prod.yml"

echo "== $(date +%T) إيقاف العمّال المحليين (مهلة 60 ثانية)"
$DC stop -t 60 queue-local

# لم يبقَ عامل محلي يعمل: رسالة من أُوقف بالقوة تعود للانتظار الآن لا بعد 32 دقيقة
echo "== $(date +%T) تحرير مهام ai-local المحجوزة"
$DC exec -T app php artisan queue:release-reserved ai-local

echo "== $(date +%T) تشغيل العمّال المحليين الجدد"
$DC up -d --no-deps queue-local

echo "== $(date +%T) استبدال بقية العمّال (قد ينتظر حتى تنتهي المهمة الجارية)"
$DC up -d --no-deps queue queue-ai

echo "== $(date +%T) إزالة الحاويات اليتيمة والتأكد من تشغيل الكل"
$DC up -d --remove-orphans
$DC up -d
docker image prune -f
echo "== $(date +%T) انتهى"

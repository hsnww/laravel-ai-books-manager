#!/usr/bin/env bash
# نشر نبراس على الخادم: يبني الصورة هنا (جهاز التطوير)، وينقلها إلى الخادم، ثم يعيد تشغيل الحاويات.
# الخادم صغير، فلا يُبنى عليه شيء.
#
#   bash deploy/deploy.sh                # البناء والنقل والتشغيل
#   SKIP_BUILD=1 bash deploy/deploy.sh   # نقل الصورة الموجودة دون بناء
#
# على الخادم مرة واحدة قبل أول نشر: Docker (deploy/forge-recipe.sh) و ~/nibrasbooks/.env
set -euo pipefail

HOST="${DEPLOY_HOST:-forge@167.172.169.63}"
DIR="${DEPLOY_DIR:-nibrasbooks}"
IMAGE="ai-books-manager:latest"

cd "$(dirname "$0")/.."

if [ -z "${SKIP_BUILD:-}" ]; then
    echo "== بناء الصورة"
    docker build -t "$IMAGE" .
fi

echo "== تجهيز المجلد على الخادم"
ssh "$HOST" "mkdir -p ~/$DIR && test -f ~/$DIR/.env" || {
    echo "لا يوجد ~/$DIR/.env على الخادم. أنشئه من deploy/env.production.example أولًا." >&2
    exit 1
}
scp deploy/docker-compose.prod.yml deploy/replace-workers.sh "$HOST:~/$DIR/"

echo "== نقل الصورة (مضغوطة)"
docker save "$IMAGE" | gzip -1 | ssh "$HOST" 'gunzip | docker load'

echo "== تشغيل الموقع أولًا"
# العمّال ممهَلون حتى 15-30 دقيقة لإنهاء مهمتهم الجارية؛ لو استُبدلت الحاويات معًا بقي الموقع متوقفًا (502)
# طوال الانتظار. فتُستبدل حاوية الموقع وحدها أولًا، ثم العمّال (والموقع يعمل).
ssh "$HOST" "cd ~/$DIR && docker compose -f docker-compose.prod.yml up -d --no-deps app"

echo "== تجهيز الصفحة الرئيسية (النشر يمسح النسخ المخزنة)"
# بعده يجددها cron الخادم كل 5 دقائق (deploy/page-cache.cron). فشله لا يوقف النشر: تُبنى مع أول زيارة
ssh "$HOST" 'for i in $(seq 1 30); do [ "$(docker inspect -f "{{.State.Health.Status}}" nibras-app-1)" = healthy ] && break; sleep 2; done
    timeout 120 docker exec nibras-app-1 php artisan page-cache:warm' || echo "  لم تُجهَّز؛ تُبنى مع أول زيارة"

echo "== استبدال العمّال: المحليون أولًا خلال دقيقة، ثم الباقون (قد ينتظرون حتى تنتهي مهمتهم الجارية)"
# يعمل على الخادم منفصلًا عن جلسة SSH: انقطاع الاتصال أثناء الانتظار الطويل كان يوقف الأمر في منتصفه،
# فتبقى حاويات العمّال "Created" دون تشغيل ويتوقف الطابور بصمت (2026-12-11). الخطوات في deploy/replace-workers.sh
ssh "$HOST" "cd ~/$DIR && nohup sh replace-workers.sh > deploy-workers.log 2>&1 < /dev/null &"

echo "== التحقق من تشغيل كل الحاويات"
# ننتظر حتى لا تبقى حاوية لم تُشغَّل (Created/Exited/Restarting)، ونعيد التشغيل إن انتهى الأمر وبقي منها شيء
# (BUSY طوال السكربت كله لا أوامر compose وحدها: بين خطوتيه يكون العمّال المحليون موقوفين عمدًا،
#  وتشغيلهم من هنا قبل تحرير مهامهم يعطي المهمة الجارية لعاملين)
for i in $(seq 1 80); do
    sleep 30
    state=$(ssh -o ServerAliveInterval=15 "$HOST" "cd ~/$DIR && docker compose -f docker-compose.prod.yml ps -a --format '{{.Name}} {{.State}}'; pgrep -f '[r]eplace-workers.sh' >/dev/null && echo BUSY || true") || continue
    if echo "$state" | grep -q BUSY; then
        echo "  ... ما زال الاستبدال جاريًا ($((i / 2)) د)"
        continue
    fi
    if echo "$state" | grep -qvE ' running$'; then
        echo "  حاويات لم تعمل، إعادة التشغيل:"; echo "$state" | grep -vE ' running$'
        ssh "$HOST" "cd ~/$DIR && docker compose -f docker-compose.prod.yml up -d"
        continue
    fi
    echo "$state"
    echo "== تم: كل الحاويات تعمل"
    exit 0
done
echo "!! لم تعمل كل الحاويات خلال 40 دقيقة. راجع: ssh $HOST 'cat ~/$DIR/deploy-workers.log; docker ps -a'" >&2
exit 1

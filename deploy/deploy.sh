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
scp deploy/docker-compose.prod.yml "$HOST:~/$DIR/docker-compose.prod.yml"

echo "== نقل الصورة (مضغوطة)"
docker save "$IMAGE" | gzip -1 | ssh "$HOST" 'gunzip | docker load'

echo "== تشغيل الموقع أولًا"
# العمّال ممهَلون حتى 15-30 دقيقة لإنهاء مهمتهم الجارية؛ لو استُبدلت الحاويات معًا بقي الموقع متوقفًا (502)
# طوال الانتظار. فتُستبدل حاوية الموقع وحدها أولًا، ثم العمّال (والموقع يعمل).
ssh "$HOST" "cd ~/$DIR && docker compose -f docker-compose.prod.yml up -d --no-deps app"

echo "== استبدال العمّال (قد ينتظر حتى تنتهي المهمة الجارية)"
ssh "$HOST" "cd ~/$DIR && docker compose -f docker-compose.prod.yml up -d --remove-orphans && docker image prune -f >/dev/null && docker compose -f docker-compose.prod.yml ps"

#!/bin/bash
# Forge ← Recipes ← New Recipe (User: root)، ثم شغّله على الخادم zajwal-hex. مرة واحدة.
# يثبّت Docker، ويسمح للمستخدم forge بإدارته، ويضيف ذاكرة swap، ويسمح للحاويات بالوصول إلى MySQL الخادم.
set -e

# 1) Docker من مستودعه الرسمي
install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
chmod a+r /etc/apt/keyrings/docker.asc
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") stable" > /etc/apt/sources.list.d/docker.list
apt-get update
apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin

# سجلات الحاويات: حد للحجم حتى لا تملأ القرص
mkdir -p /etc/docker
cat > /etc/docker/daemon.json <<'JSON'
{ "log-driver": "json-file", "log-opts": { "max-size": "10m", "max-file": "3" } }
JSON
systemctl enable --now docker
systemctl restart docker

# 2) المستخدم forge يدير Docker دون sudo
usermod -aG docker forge

# 3) swap إضافي 2GB (الخادم 2GB فقط)
if [ ! -f /swapfile-nibras ]; then
    fallocate -l 2G /swapfile-nibras
    chmod 600 /swapfile-nibras
    mkswap /swapfile-nibras
    swapon /swapfile-nibras
    echo '/swapfile-nibras none swap sw 0 0' >> /etc/fstab
fi

# 4) الحاويات (شبكات Docker 172.16.0.0/12) تصل إلى MySQL الخادم؛ لا يُفتح المنفذ للعالم
ufw allow from 172.16.0.0/12 to any port 3306 proto tcp

docker --version
docker compose version
free -h

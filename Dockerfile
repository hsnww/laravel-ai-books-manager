# syntax=docker/dockerfile:1

############################################
# 1) بناء ملفات الواجهة (Vite + Tailwind)
############################################
FROM node:22-bookworm-slim AS assets
WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
# Tailwind يفحص ملفات Blade/PHP لاستخراج الأصناف المستخدمة
COPY app ./app
RUN npm run build


############################################
# 2) التطبيق: PHP-FPM + Nginx + Python + Tesseract
############################################
FROM serversideup/php:8.3-fpm-nginx-bookworm AS app

USER root

# امتدادات PHP المطلوبة لـ Filament
RUN install-php-extensions intl gd exif

# Python + Tesseract OCR (عربي + إنجليزي) لاستخراج نص PDF
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        python3 python3-venv \
        tesseract-ocr tesseract-ocr-ara tesseract-ocr-eng \
    && rm -rf /var/lib/apt/lists/*

# أغلفة الكتب: تحويل SVG إلى PNG (librsvg يشكّل العربية ويرتّب الاتجاه عبر Pango/HarfBuzz)
# وخطوط لكل اللغات: Amiri ونوتو (عربي/لاتيني/سيريلي/هندي...) ونوتو CJK (صيني/ياباني/كوري)
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        librsvg2-bin fontconfig fonts-hosny-amiri fonts-noto-core fonts-noto-cjk \
    && fc-cache -f \
    && rm -rf /var/lib/apt/lists/*

# خطوط Google يختارها المدير لعنوان الغلاف ووصفه (رخصة OFL، ملفاتها في المستودع فلا تحتاج الشبكة)
COPY resources/fonts/cover /usr/share/fonts/truetype/nibras-cover
RUN fc-cache -f

# نماذج Tesseract الأدق (tessdata_best) للقارئ المجاني: أدق بوضوح من نماذج الحزمة السريعة
ADD --chmod=644 https://github.com/tesseract-ocr/tessdata_best/raw/main/ara.traineddata /usr/share/tesseract-ocr/best/ara.traineddata
ADD --chmod=644 https://github.com/tesseract-ocr/tessdata_best/raw/main/eng.traineddata /usr/share/tesseract-ocr/best/eng.traineddata
# ADD يُنشئ المجلد بصلاحيات الملفات (644) فيمنع الدخول إليه
RUN chmod 755 /usr/share/tesseract-ocr/best

# مكتبات Python في بيئة معزولة
COPY scripts/requirements.txt /tmp/requirements.txt
RUN python3 -m venv /opt/venv \
    && /opt/venv/bin/pip install --no-cache-dir -r /tmp/requirements.txt \
    && rm /tmp/requirements.txt

# سجل الوصول مع مدة كل طلب (rt/urt/app/cache)
COPY docker/nginx/log-format.conf /etc/nginx/conf.d/00-nibras-log-format.conf
COPY docker/nginx/access-log.conf /etc/nginx/server-opts.d/zz-nibras-access-log.conf

WORKDIR /var/www/html

# اعتماديات Composer أولًا للاستفادة من cache الطبقات
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

# كود التطبيق
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build

RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p storage/app/public storage/app/private storage/logs \
        storage/framework/cache/data storage/framework/sessions storage/framework/views \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

ENV PYTHON_BIN=/opt/venv/bin/python \
    TESSERACT_TESSDATA_DIR=/usr/share/tesseract-ocr/best \
    # رفع ملفات PDF حتى 100MB
    PHP_UPLOAD_MAX_FILE_SIZE=100M \
    PHP_POST_MAX_SIZE=100M \
    NGINX_CLIENT_MAX_BODY_SIZE=100M \
    # استخراج النص ومعالجة AI تعمل حاليًا داخل الطلب نفسه
    PHP_MAX_EXECUTION_TIME=900

USER www-data

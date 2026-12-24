FROM node:24.24.0-bookworm-slim AS frontend
WORKDIR /var/www/client
COPY client/package.json client/package-lock.json ./
RUN npm ci
COPY client/ ./
RUN npm run prod

FROM nginx:1.30-alpine AS nginx
COPY public/favicon.ico /var/www/public/
COPY --from=frontend /var/www/public/dist /var/www/public/dist
COPY docker/http.conf docker/nginx.conf docker/start-nginx.sh /etc/nginx/shop/
RUN sed -i 's/\r$//' /etc/nginx/shop/start-nginx.sh
CMD ["sh", "/etc/nginx/shop/start-nginx.sh"]

FROM php:8.3-fpm AS php
RUN apt-get update && apt-get install -y --no-install-recommends \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libzip-dev unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install pdo_mysql gd zip pcntl \
    && php --ri mbstring \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php/php.ini /usr/local/etc/php/conf.d/shop.ini
# Keep one-time login URLs and client addresses out of FPM access logs.
RUN printf '%s\n' '[www]' 'access.format = "%t %m %s"' > /usr/local/etc/php-fpm.d/shop.conf
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www
COPY server/ server/
RUN composer install --working-dir=server --no-dev --optimize-autoloader --no-interaction --prefer-dist
COPY public/ public/
COPY --from=frontend /var/www/public/dist public/dist
RUN install -d -o www-data -g www-data server/storage server/storage/files server/logs public/Upload public/Download

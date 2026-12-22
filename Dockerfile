# Stage 1: Build frontend assets
FROM node:22-alpine AS assets
WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts

COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# Stage 2: PHP 8.3 runtime
FROM php:8.3-cli-alpine
WORKDIR /var/www/html

RUN apk add --no-cache \
        sqlite \
        sqlite-dev \
        libzip-dev \
        libxml2-dev \
        oniguruma-dev \
        curl-dev \
    && docker-php-ext-install \
        pdo_sqlite \
        mbstring \
        zip \
        xml \
        curl

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY . .
COPY --from=assets /app/public/build ./public/build

RUN composer install --no-dev --optimize-autoloader --no-interaction \
    && sed -i 's/\r$//' /var/www/html/docker/entrypoint.sh \
    && chmod +x /var/www/html/docker/entrypoint.sh

EXPOSE 10000

ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]

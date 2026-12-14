FROM php:8.3-fpm-alpine

RUN apk add --no-cache \
    bash \
    curl \
    ffmpeg \
    freetype-dev \
    icu-dev \
    libjpeg-turbo-dev \
    libpng-dev \
    libwebp-dev \
    libzip-dev \
    nodejs \
    npm \
    oniguruma-dev \
    supervisor \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) bcmath gd intl mbstring opcache pcntl pdo_mysql zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/huipper/apps/web
COPY apps/web/composer.json apps/web/composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

COPY apps/web/package.json apps/web/package-lock.json ./
RUN npm ci

COPY apps/web/ ./
RUN npm run build:ssr \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 9000 8080 13714
CMD ["php-fpm"]

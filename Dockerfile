# ==============================================================================
# Stage 1: Base PHP 8.3 CLI + ekstensi umum Laravel
# ==============================================================================
FROM php:8.3-cli AS base

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=0

WORKDIR /var/www/html

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        curl \
        libzip-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libonig-dev \
        libxml2-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo \
        pdo_mysql \
        mbstring \
        xml \
        bcmath \
        zip \
        gd \
        opcache \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer


# ==============================================================================
# Stage 2: Test stage (wajib bernama 'test' sesuai kontrak pipeline)
# ==============================================================================
FROM base AS test

COPY . .

RUN composer install --no-interaction --prefer-dist

# Siapkan environment default untuk kebutuhan unit/feature test di pipeline
RUN if [ ! -f .env ] && [ -f .env.example ]; then cp .env.example .env; fi \
    && php artisan key:generate --force --no-interaction || true \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

CMD ["php", "artisan", "test"]


# ==============================================================================
# Stage 3: Production / Runtime image untuk service 'app'
# ==============================================================================
FROM base AS app

COPY . .

RUN composer install \
        --no-dev \
        --optimize-autoloader \
        --no-interaction \
        --prefer-dist

RUN if [ ! -f .env ] && [ -f .env.example ]; then cp .env.example .env; fi \
    && php artisan key:generate --force --no-interaction || true \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
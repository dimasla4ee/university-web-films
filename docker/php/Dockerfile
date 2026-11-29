# Работа № 5: образ PHP-FPM для киносервиса.
# Версии базовых образов зафиксированы тегами (не latest).
FROM php:8.2.27-fpm-alpine3.21

# Системные зависимости: только то, что нужно для pdo_mysql и работы с изображениями.
RUN apk add --no-cache \
        libpng-dev \
        libjpeg-turbo-dev \
        freetype-dev \
        icu-dev \
        oniguruma-dev \
        tzdata \
        curl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring gd intl opcache \
    && apk del libpng-dev libjpeg-turbo-dev freetype-dev icu-dev oniguruma-dev

# Composer фиксированной версии из официального образа.
COPY --from=composer:2.8.5 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_MEMORY_LIMIT=-1

WORKDIR /var/www

# Сначала только манифесты: слой зависимостей кэшируется и не пересобирается
# при изменении кода приложения.
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
    && composer clear-cache

# Код приложения
COPY . .

# Права: PHP-FPM работает от www-data, запись нужна только в storage/
RUN mkdir -p storage/cache storage/logs storage/uploads/posters \
    && chown -R www-data:www-data storage \
    && chmod -R 775 storage

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Healthcheck контейнера: PHP-FPM отвечает на ping (см. zz-app.ini: ping.path)
HEALTHCHECK --interval=15s --timeout=3s --start-period=20s --retries=5 \
    CMD SCRIPT_NAME=/ping SCRIPT_FILENAME=/ping REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9000 || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]

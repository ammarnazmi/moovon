# FrankenPHP: PHP and a web server in one image
FROM dunglas/frankenphp:1-php8.3

RUN install-php-extensions zip opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN mkdir -p storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache \
    && composer dump-autoload --optimize --no-dev \
    && php artisan package:discover

# Import the timetables into the image, so the app has data even if data.gov.my is down when it starts
RUN touch database/database.sqlite \
    && php artisan migrate --force \
    && php artisan gtfs:import

CMD ["sh", "docker/start.sh"]

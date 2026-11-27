# NOT BUILT OR RUN on the development machine (no Docker available). Staging use only.
FROM node:22-alpine AS assets
WORKDIR /app
COPY package*.json vite.config.js ./
RUN npm ci
COPY resources ./resources
RUN npm run build

FROM php:8.4-fpm-alpine
RUN apk add --no-cache nginx libpng-dev libjpeg-turbo-dev libzip-dev icu-dev postgresql-dev oniguruma-dev \
 && docker-php-ext-configure gd --with-jpeg \
 && docker-php-ext-install gd zip intl pdo_pgsql pdo_mysql mbstring opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer install --no-dev --optimize-autoloader --no-interaction \
 && chown -R www-data:www-data storage bootstrap/cache
COPY deploy/nginx.conf /etc/nginx/http.d/default.conf
EXPOSE 8080
HEALTHCHECK CMD wget -qO- http://localhost:8080/health || exit 1
CMD ["sh", "-c", "php artisan migrate --force && php-fpm -D && nginx -g 'daemon off;'"]

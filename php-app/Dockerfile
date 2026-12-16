FROM php:8.3-fpm
RUN docker-php-ext-install pdo_mysql && pecl install redis && docker-php-ext-enable redis
WORKDIR /app
COPY public /app/public

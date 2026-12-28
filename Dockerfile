FROM php:8.3-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libcurl4-openssl-dev \
 && docker-php-ext-install pdo_mysql curl \
 && rm -rf /var/lib/apt/lists/*

RUN a2enmod rewrite \
 && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf

RUN echo "date.timezone=Asia/Jakarta" > /usr/local/etc/php/conf.d/zona-waktu.ini

COPY server/ /var/www/html/
RUN mkdir -p /var/www/storage/cache && chown -R www-data:www-data /var/www/storage

EXPOSE 80
FROM composer:2 AS composer
FROM php:8.4-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
    libcurl4-openssl-dev libonig-dev libpng-dev libzip-dev \
    && docker-php-ext-install -j$(nproc) pdo_mysql curl mbstring gd bcmath zip \
    && a2enmod rewrite headers remoteip \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY . .
RUN php docker/build-source.php \
    && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && rm -rf install \
    && cp docker/config.php config.php \
    && mkdir -p storage lang/override \
    && chown -R www-data:www-data storage cronbot vpnbot lang/override \
    && mkdir -p /opt/sherlock-vpnbot \
    && cp -a vpnbot/Default vpnbot/update vpnbot/index.php /opt/sherlock-vpnbot/
COPY docker/apache.conf /etc/apache2/conf-available/sherlock.conf
RUN a2enconf sherlock
RUN sed -i 's/access.log combined/access.log pathonly/' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' 'LogFormat "%h %l %u %t %m %U %H %>s %b" pathonly' > /etc/apache2/conf-available/pathonly.conf \
    && a2enconf pathonly \
    && printf '%s\n' 'session.cookie_secure=1' 'session.use_strict_mode=1' > /usr/local/etc/php/conf.d/sherlock.ini
COPY docker/entrypoint.sh /usr/local/bin/sherlock-entrypoint
RUN chmod +x /usr/local/bin/sherlock-entrypoint
ENTRYPOINT ["sherlock-entrypoint"]
CMD ["apache2-foreground"]

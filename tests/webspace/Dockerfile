# Imitates cheap shared hosting: Apache with .htaccess, a fixed web folder, no shell functions.
ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-apache

COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions gd intl exif pdo_mysql zip opcache

RUN a2enmod rewrite headers
COPY php.ini /usr/local/etc/php/conf.d/zz-webspace.ini
COPY apache.conf /etc/apache2/sites-available/000-default.conf

# /home/kunde is what the customer sees by FTP, /home/kunde/html is the web folder
RUN mkdir -p /home/kunde/html && chown -R www-data:www-data /home/kunde
WORKDIR /home/kunde

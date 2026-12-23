FROM composer:2.11 AS composer_installer

# Set working directory
RUN mkdir -p /usr/local/composer

WORKDIR /usr/local/composer

COPY ./composer.json ./composer.lock ./
RUN /usr/bin/composer install --prefer-dist --no-scripts --no-progress

# Use the official Node image
FROM node:26-slim AS node_installer

# Set working directory
RUN mkdir -p /usr/local/node

WORKDIR /usr/local/node

COPY ./package*.json ./
RUN npm ci

# Use an official PHP-FPM image (adjust version as needed)
FROM php:8.4-fpm

# Install PHP extensions
RUN apt-get update && apt-get install -y \
	libfreetype-dev libjpeg62-turbo-dev libpng-dev \
	libcurl4-openssl-dev libxml2-dev libxslt1-dev \
	&& docker-php-ext-configure gd --with-freetype --with-jpeg \
	&& docker-php-ext-install -j$(nproc) gd mysqli xsl \
	&& rm -rf /var/lib/apt/lists/*

# Copy the custom configuration file
COPY ./Dockerfile/php.ini /usr/local/etc/php/php.ini
COPY ./Dockerfile/lbbs-entrypoint.sh /usr/local/bin/lbbs-entrypoint.sh
RUN chmod +x /usr/local/bin/lbbs-entrypoint.sh \
	&& mkdir -p /var/lib/php/sessions \
	&& chown -R www-data:www-data /var/lib/php/sessions

# Install the solr extension via PECL
RUN pecl install solr-2.9.3 \
	&& docker-php-ext-enable solr

WORKDIR /var/www/html

# Copy web application files used by php-fpm
COPY .htaccess /var/www/html/.htaccess
COPY ./bbs /var/www/html/bbs
COPY ./gen_ex /var/www/html/gen_ex
COPY ./lib /var/www/html/lib
COPY ./manage /var/www/html/manage
COPY ./term /var/www/html/term

RUN mkdir -p /var/www/html/bbs/cache \
	/var/www/html/bbs/upload \
	/var/www/html/bbs/images/face/upload_photo \
	/var/www/html/conf /var/www/html/stat \
	/var/www/html/export_xml \
	/var/www/html/gen_ex/attachment \
	/var/www/html/gen_ex/pack \
	/var/www/html/gen_ex/static

# Seed default configuration templates for a fresh conf volume.
COPY ./TODO/conf/db_conn.conf.php /var/www/html/conf/db_conn.conf.php
COPY ./TODO/conf/site.conf.php /var/www/html/conf/site.conf.php
COPY ./TODO/conf/smtp.conf.php /var/www/html/conf/smtp.conf.php
COPY ./TODO/conf/badwords.conf /var/www/html/conf/badwords.conf
COPY ./TODO/conf/deny_reg.conf /var/www/html/conf/deny_reg.conf
COPY ./TODO/conf/solr.conf.php /var/www/html/conf/solr.conf.php

# Kept outside the web document root so an entrypoint can refresh runtime
# volumes that are mounted over /var/www/html/gen_ex without replacing it.
COPY --chown=www-data:www-data ./gen_ex /usr/share/lbbs/gen_ex

# Copy the composer binary from the installer stage into your final image
COPY --from=composer_installer /usr/local/composer/vendor /var/www/html/vendor

# Copy the node modules from the installer stage into your final image
COPY --from=node_installer /usr/local/node/node_modules /var/www/html/node_modules

# Set ownership to www-data user and group
RUN chown -R www-data:www-data /var/www/html

ENTRYPOINT ["/usr/local/bin/lbbs-entrypoint.sh", "docker-php-entrypoint"]
CMD ["php-fpm"]

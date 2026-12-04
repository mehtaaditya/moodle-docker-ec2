FROM php:8.3-apache-bookworm

ARG MOODLE_VERSION=5.3.1

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        libcurl4-openssl-dev \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libxml2-dev \
        libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" curl gd intl mysqli opcache soap zip \
    && a2enmod headers rewrite \
    && rm -rf /var/lib/apt/lists/*

RUN curl --fail --location --retry 3 \
        "https://download.moodle.org/download.php/direct/stable503/moodle-${MOODLE_VERSION}.tgz" \
        --output /tmp/moodle.tgz \
    && tar -xzf /tmp/moodle.tgz --strip-components=1 -C /var/www/html \
    && rm /tmp/moodle.tgz \
    && mkdir -p /var/www/moodledata \
    && chown -R root:root /var/www/html \
    && chmod -R a-w /var/www/html \
    && chown www-data:www-data /var/www/moodledata

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && printf '%s\n' \
        '<Directory /var/www/html/public>' \
        '    AllowOverride All' \
        '    Require all granted' \
        '</Directory>' \
        > /etc/apache2/conf-available/moodle.conf \
    && a2enconf moodle

RUN printf '%s\n' \
        'memory_limit=256M' \
        'max_input_vars=5000' \
        'upload_max_filesize=100M' \
        'post_max_size=100M' \
        'opcache.enable=1' \
        'session.cookie_httponly=1' \
        'session.cookie_samesite=Lax' \
        > /usr/local/etc/php/conf.d/moodle.ini

COPY config.php /var/www/html/config.php
COPY theme/steadyframe /var/www/html/public/theme/steadyframe
COPY local/courserag /var/www/html/public/local/courserag
COPY tools/moodle.exporter.php /opt/moodle-exporter/moodle.exporter.php
RUN chmod -R a-w /var/www/html/public/local/courserag \
    && chmod 0444 /opt/moodle-exporter/moodle.exporter.php

EXPOSE 80

# An OpenCart shop for the end-to-end tests. shop.sh builds and starts it.
ARG PHP
FROM php:${PHP}-apache
ARG OPENCART
# The Debian of PHP 7.4 is only in the archive.
RUN if grep -q bullseye /etc/os-release; then \
        echo 'deb [check-valid-until=no] http://archive.debian.org/debian bullseye main' >/etc/apt/sources.list; fi
RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev libpng-dev libjpeg62-turbo-dev \
    && docker-php-ext-configure gd --with-jpeg && docker-php-ext-install mysqli gd zip && rm -rf /var/lib/apt/lists/*
RUN curl -fsSL "https://github.com/opencart/opencart/archive/refs/tags/${OPENCART}.tar.gz" \
    | tar xz --strip-components=2 -C /var/www/html "opencart-${OPENCART}/upload" \
    && cp config-dist.php config.php && cp admin/config-dist.php admin/config.php && chown -R www-data:www-data .

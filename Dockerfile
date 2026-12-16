FROM php:8.4-cli-bookworm

ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates curl git unzip zip gnupg \
    libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
    libxml2-dev libonig-dev default-mysql-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
       bcmath exif gd intl mbstring opcache pcntl pdo_mysql zip xml \
    && rm -rf /var/lib/apt/lists/*

RUN mkdir -p /etc/apt/keyrings \
    && curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key \
       | gpg --dearmor -o /etc/apt/keyrings/nodesource.gpg \
    && echo "deb [signed-by=/etc/apt/keyrings/nodesource.gpg] https://deb.nodesource.com/node_22.x nodistro main" \
       > /etc/apt/sources.list.d/nodesource.list \
    && apt-get update && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*

# artisan serve runs on the PHP CLI, where OPcache is off by default: every request would
# compile the whole framework again from the bind mount. Timestamps are still checked
# (every 2 s), so code edits show up without a restart.
RUN printf '%s\n' 'opcache.enable_cli=1' 'opcache.memory_consumption=192' 'opcache.interned_strings_buffer=16' 'opcache.max_accelerated_files=20000' \
       > /usr/local/etc/php/conf.d/zz-jars-opcache.ini

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

COPY docker/entrypoint.sh /usr/local/bin/jars-entrypoint
# Strip Windows line endings: a CRLF checkout makes the shebang "/bin/sh\r" and the
# container fails with "exec /usr/local/bin/jars-entrypoint: no such file or directory".
RUN sed -i 's/\r$//' /usr/local/bin/jars-entrypoint && chmod +x /usr/local/bin/jars-entrypoint

EXPOSE 8000

ENTRYPOINT ["jars-entrypoint"]
# --no-reload keeps the container's environment (DB_HOST=jars-db from
# docker-compose.yml). Without it, artisan serve drops most environment
# variables and re-reads .env, whose DB_HOST=127.0.0.1 is unreachable from
# inside the container, so every page that touches the database fails.
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]

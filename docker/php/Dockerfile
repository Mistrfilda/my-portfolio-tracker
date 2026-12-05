FROM php:8.6-fpm AS php-base

RUN apt-get update && apt-get install -y \
    curl \
    gnupg \
    git \
    zip \
    unzip \
    libzip-dev \
    libxml2-dev \
    libicu-dev \
    libonig-dev \
    nano \
    wget \
    && curl -fsSL https://deb.nodesource.com/setup_26.x | bash - \
    && apt-get install -y nodejs \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install simplexml pdo_mysql intl sockets zip calendar mbstring

COPY --from=ghcr.io/php/pie:1.5.5-bin /pie /usr/local/bin/pie
RUN pie install --no-interaction --no-cache phpredis/phpredis:6.4.0RC1

FROM php-base AS dev

RUN apt-get update && apt-get install -y --no-install-recommends \
    python3 \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/php/custom-php.ini /usr/local/etc/php/conf.d/

ENV COMPOSER_HOME=/tmp/composer

WORKDIR /var/www
RUN mkdir -p /var/www/temp \
    && chown -R www-data:www-data /var/www/temp

USER www-data

EXPOSE 9000

CMD ["php-fpm"]

FROM php-base AS php-build

WORKDIR /var

COPY composer.json composer.lock patches.json patches.lock.json ./
COPY patches/ ./patches
COPY package.json package-lock.json .npmrc ./
RUN curl -sS https://getcomposer.org/installer | php \
    && php composer.phar install --no-dev --optimize-autoloader \
    && npm ci --omit=dev

COPY . .

COPY docker/config-docker.local.neon /var/config/config-docker.local.neon

COPY docker/php/custom-php.ini /usr/local/etc/php/conf.d/

RUN rm -rf /var/www/build/admin
RUN mv /var/www/prod-build/build/admin /var/www/build/admin

RUN chown -R www-data:www-data /var/www && chmod -R 755 /var/www
RUN mkdir -p /var/log /var/temp \
    && chown -R www-data:www-data /var/log /var/temp

WORKDIR /var/puppeter

ARG CHROMIUM_VERSION=156.0.8078.47-1~deb13u1
ARG CHROMIUM_SNAPSHOT=20261023T000000Z

RUN printf 'deb [check-valid-until=no] https://snapshot.debian.org/archive/debian-security/%s/ trixie-security main\n' "${CHROMIUM_SNAPSHOT}" > /etc/apt/sources.list.d/chromium-snapshot.list \
    && apt-get update \
    && apt-get install -y \
        chromium=${CHROMIUM_VERSION} \
        chromium-common=${CHROMIUM_VERSION} \
        chromium-sandbox=${CHROMIUM_VERSION} \
        libnss3 \
        libnspr4 \
        libatk1.0-0 \
        libatk-bridge2.0-0 \
        libgbm1 \
        libgtk-3-0 \
        libxdamage1 \
        libxfixes3 \
        libxrandr2 \
        libxkbcommon0 \
        fonts-liberation \
        xdg-utils \
    && rm /etc/apt/sources.list.d/chromium-snapshot.list \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

ENV PUPPETEER_SKIP_DOWNLOAD=true
RUN npm ci --omit=dev

WORKDIR /var/www

EXPOSE 9000

CMD ["php-fpm"]

ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-cli-alpine

# Install system dependencies. gd is built with PNG support only: the
# two-factor QR-code test renders a PNG; nothing needs JPEG, WebP or fonts.
RUN apk add --no-cache \
    git \
    bash \
    curl-dev \
    libzip-dev \
    zlib-dev \
    ca-certificates \
    linux-headers \
    libpng-dev \
    icu-dev \
    icu-data-full \
    libxml2-dev \
    sqlite-dev \
    oniguruma-dev \
    && docker-php-ext-install gd intl mbstring pdo_sqlite zip \
    && apk del linux-headers \
    && rm -rf /var/cache/apk/* /tmp/*

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /app

# Run tests
CMD ["vendor/bin/phpunit"]
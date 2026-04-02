# ==========================================================================
# Modern Laravel PHP-FPM Dockerfile with Node.js Multi-Stage Build
# Inspired by refactorian/laravel-docker and Laravel community best practices
# ==========================================================================

# ==========================================================================
# Node.js Assets Build Stage (for Vite)
# ==========================================================================
FROM node:24-alpine AS assets

# Set working directory
WORKDIR /var/www/html

# Copy package files
COPY package*.json ./
COPY vite.config.ts ./
COPY eslint.config.js ./

# Install Node.js dependencies
RUN npm ci

# Copy source files needed for building
COPY resources/ ./resources/
COPY public/ ./public/

# Build assets for production
RUN npm run build

# ==========================================================================
# Base PHP-FPM Stage
# ==========================================================================
FROM php:8.4-fpm-alpine AS base

# Install system dependencies for Alpine
RUN apk add --no-cache \
    git \
    curl \
    libpng-dev \
    libxml2-dev \
    zip \
    unzip \
    oniguruma-dev \
    libzip-dev \
    freetype-dev \
    libjpeg-turbo-dev \
    postgresql-dev \
    icu-dev \
    supervisor \
    bash \
    linux-headers \
    $PHPIZE_DEPS

# Install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        bcmath \
        gd \
        pdo_mysql \
        pdo_pgsql \
        zip \
        pcntl \
        intl \
        exif \
        opcache

# Install Redis extension
RUN pecl install redis && docker-php-ext-enable redis

# Install Composer
COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

# Configure PHP-FPM
COPY .docker/app/php-fpm.conf /usr/local/etc/php-fpm.d/www.conf
COPY .docker/app/php.ini /usr/local/etc/php/conf.d/laravel.ini

# Set working directory
WORKDIR /var/www/html

# ==========================================================================
# Development Stage
# ==========================================================================
FROM base AS development

# Install Xdebug for development
RUN pecl install xdebug && docker-php-ext-enable xdebug

# Copy Xdebug configuration
COPY .docker/app/xdebug.ini /usr/local/etc/php/conf.d/xdebug.ini

# Arguments for user creation
ARG WWWGROUP=1000
ARG WWWUSER=1000

# Create user and group
RUN addgroup -g ${WWWGROUP} -S laravel \
    && adduser -u ${WWWUSER} -S laravel -G laravel

# Switch to laravel user BEFORE copying files (modern approach)
USER laravel

# Create necessary directories with proper permissions
RUN mkdir -p /var/www/html/storage/logs \
    && mkdir -p /var/www/html/bootstrap/cache

# Expose port
EXPOSE 9000

# Start PHP-FPM
CMD ["php-fpm"]

# ==========================================================================
# Production Stage
# ==========================================================================
FROM base AS production

# Arguments for user creation
ARG WWWGROUP=1005
ARG WWWUSER=33

# Create user and group
RUN addgroup -g ${WWWGROUP} -S laravel \
    && adduser -u ${WWWUSER} -S laravel -G laravel

# Switch to laravel user BEFORE copying files (modern approach)
USER laravel

# Copy built assets from Node.js stage
COPY --from=assets --chown=laravel:laravel /var/www/html/public/build ./public/build

# Create necessary directories with proper permissions
RUN mkdir -p /var/www/html/storage/logs \
    && mkdir -p /var/www/html/bootstrap/cache

# Switch back to root to modify PHP-FPM config
USER root

# Update PHP-FPM to run as laravel user (modern Laravel 12 approach)
RUN sed -i 's/user = www-data/user = laravel/g' /usr/local/etc/php-fpm.d/www.conf \
    && sed -i 's/group = www-data/group = laravel/g' /usr/local/etc/php-fpm.d/www.conf

# Switch back to laravel user
USER laravel

# Expose port
EXPOSE 9000
# Start PHP-FPM
CMD ["php-fpm"]

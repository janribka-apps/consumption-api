# Same base image digest as Dockerfile.prod; Dependabot updates both in one PR.
FROM php:8.4-fpm@sha256:5361cdab417e1b2b01e23634a5e093b12ad3a8c1fbcac4ee9e0e954fad2ba5d7

# Install dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip

# Clear cache
RUN apt-get clean && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN docker-php-ext-install pdo_mysql mysqli mbstring exif pcntl bcmath

# Get Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Install Xdebug and Redis
RUN pecl install xdebug \
    && pecl install redis \
    && docker-php-ext-enable xdebug \
    && docker-php-ext-enable redis

# Copy Xdebug configuration
COPY xdebug.ini "${PHP_INI_DIR}/conf.d"

# Set working directory
WORKDIR /var/www/html/api

# Pre-create Xdebug log and ensure permissions
RUN touch /tmp/xdebug.log && chmod 777 /tmp/xdebug.log

# Expose port 9003
EXPOSE 9003

CMD ["php-fpm"]
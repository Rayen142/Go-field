FROM php:8.2-fpm

# 1. Install system dependencies (Termasuk libicu-dev untuk intl)
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    libhiredis-dev \
    libzip-dev \
    libicu-dev

# 2. Clear cache
RUN apt-get clean && rm -rf /var/lib/apt/lists/*

# 3. Install PHP extensions (Termasuk intl)
RUN docker-php-ext-configure intl \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip intl

# 4. Install Redis
RUN pecl install redis && docker-php-ext-enable redis

# 5. Get latest Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# 6. Set working directory
WORKDIR /var/www

# 7. Copy existing application directory contents
COPY . /var/www

# 8. Install dependencies (Sekarang harusnya sukses karena intl sudah ada)
RUN composer install --no-interaction --optimize-autoloader --no-dev

# 9. Set permissions
RUN chown -R www-data:www-data /var/www \
    && chmod -R 775 /var/www/storage \
    && chmod -R 775 /var/www/bootstrap/cache

EXPOSE 9000
CMD ["php-fpm"]
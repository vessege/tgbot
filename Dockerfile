FROM php:8.2-apache

# Kerakli kengaytmalar
RUN apt-get update && apt-get install -y \
    libcurl4-openssl-dev \
    libssl-dev \
    zip \
    unzip \
    && docker-php-ext-install pdo pdo_mysql curl \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Apache mod_rewrite yoqish
RUN a2enmod rewrite

# Fayllarni ko'chirish
COPY . /var/www/html/

# logs papkasini yaratish
RUN mkdir -p /var/www/html/logs && chmod 777 /var/www/html/logs

# Apache konfiguratsiya
RUN echo '<Directory /var/www/html>\n\
    AllowOverride All\n\
    Require all granted\n\
</Directory>' >> /etc/apache2/apache2.conf

EXPOSE 80

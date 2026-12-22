FROM php:8.2-apache

# Install required PHP extensions for TripClaim MY (PDO MySQL, bcmath, opcache)
RUN docker-php-ext-install -j$(nproc) pdo_mysql bcmath opcache \
    && a2enmod rewrite headers

# Copy hardened Apache & PHP configs
COPY deploy/docker-apache.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/docker-php.ini /usr/local/etc/php/conf.d/99-tripclaim.ini

WORKDIR /var/www/html

# Copy application source
COPY . /var/www/html

# Ensure private storage directories exist outside public/ and are owned by www-data
RUN mkdir -p /var/www/html/storage/receipts /var/www/html/storage/exports /var/www/html/storage/logs \
    && chown -R www-data:www-data /var/www/html/storage \
    && chmod -R 750 /var/www/html/storage \
    && sed -i 's/\r$//' /var/www/html/deploy/docker-entrypoint.sh \
    && chmod +x /var/www/html/deploy/docker-entrypoint.sh

EXPOSE 80

ENTRYPOINT ["/var/www/html/deploy/docker-entrypoint.sh"]
CMD ["apache2-foreground"]

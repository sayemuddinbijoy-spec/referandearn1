FROM php:8.2-apache

# Install required extensions
RUN docker-php-ext-install mysqli pdo pdo_mysql

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Copy application files
COPY . /var/www/html/

# Set proper permissions
RUN chown -R www-data:www-data /var/www/html/ \
    && chmod 755 /var/www/html/ \
    && chmod 664 /var/www/html/users.json /var/www/html/error.log \
    && touch /var/www/html/users.json /var/www/html/error.log \
    && chown www-data:www-data /var/www/html/users.json /var/www/html/error.log

# Set working directory
WORKDIR /var/www/html/

# Health check
HEALTHCHECK --interval=30s --timeout=3s --start-period=5s --retries=3 \
    CMD curl -f http://localhost/ || exit 1

EXPOSE 80
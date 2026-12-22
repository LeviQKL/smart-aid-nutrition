# Smart Aid Nutrition — Vercel Container Runtime image (PHP 8.3 + Apache)
FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers expires \
    && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && printf 'ServerName localhost\n' > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername

# Vercel Functions cap request bodies at 4.5 MB, so PHP accepts 4 MB uploads.
RUN printf '%s\n' \
    'expose_php=Off' \
    'display_errors=Off' \
    'log_errors=On' \
    'error_log=/dev/stderr' \
    'memory_limit=256M' \
    'upload_max_filesize=4M' \
    'post_max_size=5M' \
    'max_execution_time=30' \
    'date.timezone=Asia/Jakarta' \
    > /usr/local/etc/php/conf.d/zz-smartaid.ini

WORKDIR /var/www/html
COPY . /var/www/html/

RUN mkdir -p /var/www/html/uploads && chown -R www-data:www-data /var/www/html/uploads

EXPOSE 80

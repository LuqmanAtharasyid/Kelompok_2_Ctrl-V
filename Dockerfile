FROM php:8.2-apache

# Pasang ekstensi PDO MySQL dan aktifkan mod_rewrite & mod_headers
RUN docker-php-ext-install pdo pdo_mysql \
    && a2enmod rewrite headers

# Set AllowOverride All agar .htaccess bekerja di /var/www/html
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

WORKDIR /var/www/html
COPY . /var/www/html

RUN mkdir -p /var/www/html/uploads/bukti_bayar \
    && chown -R www-data:www-data /var/www/html/uploads

EXPOSE 80

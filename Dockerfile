FROM php:8.2-apache

# Pasang ekstensi PDO MySQL dan aktifkan mod_rewrite & mod_headers
RUN docker-php-ext-install pdo pdo_mysql \
    && a2enmod rewrite headers

# Hardening Apache: aktifkan AllowOverride All (.htaccess) & sembunyikan detail versi server
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && printf 'ServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-available/zz-koskita-security.conf \
    && a2enconf zz-koskita-security

# Hardening PHP 8.2: nonaktifkan expose_php & display_errors pada runtime container
RUN printf 'expose_php = Off\ndisplay_errors = Off\ndisplay_startup_errors = Off\nlog_errors = On\nupload_max_filesize = 4M\npost_max_size = 6M\n' \
    > /usr/local/etc/php/conf.d/koskita-hardening.ini

WORKDIR /var/www/html
COPY . /var/www/html

RUN mkdir -p /var/www/html/uploads/bukti_bayar \
    && chown -R www-data:www-data /var/www/html/uploads

EXPOSE 80

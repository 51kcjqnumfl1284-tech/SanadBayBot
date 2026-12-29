FROM php:8.3-apache-bookworm

# curl, mbstring, json و phar مضمنة في الصورة الرسمية؛ mysqlnd مضمن و mysqli يُضاف هنا.
# mariadb-client يوفر mysqldump و mysql لسكربتي النسخ والاستعادة.
RUN apt-get update \
 && apt-get install -y --no-install-recommends mariadb-client \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install mysqli \
 && php -r 'foreach (["mysqli","mysqlnd","curl","mbstring","json","phar"] as $e) { if (!extension_loaded($e)) { fwrite(STDERR, "missing $e\n"); exit(1); } }' \
 && command -v mysqldump mysql \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

ENV SANAD_STORAGE=/data \
    BACKUP_DIR=/data/backups \
    PORT=8080

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
RUN echo 'Listen ${PORT}' > /etc/apache2/ports.conf \
 && echo 'ServerName localhost' > /etc/apache2/conf-enabled/servername.conf \
 && mkdir -p /var/www/health && echo ok > /var/www/health/healthz

COPY . /var/www/html
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/sanad-entrypoint

EXPOSE 8080
ENTRYPOINT ["sanad-entrypoint"]
CMD ["apache2-foreground"]

FROM php:8.3-apache

# mariadb-client: لازم لـ bin/backup.php و bin/restore.php
RUN docker-php-ext-install mysqli \
 && apt-get update && apt-get install -y --no-install-recommends default-mysql-client && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . .

# Only public/ is served; app/, bin/, storage/ stay outside the web root.
RUN sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
 && sed -ri 's!\*:80>!*:${PORT}>!' /etc/apache2/sites-available/000-default.conf \
 && sed -ri 's!^Listen 80$!Listen ${PORT}!' /etc/apache2/ports.conf \
 && printf '<Directory /var/www/html/public>\n  AllowOverride All\n  Require all granted\n</Directory>\n' > /etc/apache2/conf-available/sanad.conf \
 && a2enconf sanad && a2enmod rewrite

ENV PORT=8080
CMD ["sh", "bin/start.sh"]

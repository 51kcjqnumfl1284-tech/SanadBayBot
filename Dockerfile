FROM php:8.3-apache

RUN docker-php-ext-install mysqli

WORKDIR /var/www/html
COPY . .

# Only public/ is served; app/, bin/, storage/ stay outside the web root.
RUN sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
 && sed -ri 's!\*:80>!*:${PORT}>!' /etc/apache2/sites-available/000-default.conf \
 && sed -ri 's!^Listen 80$!Listen ${PORT}!' /etc/apache2/ports.conf \
 && printf '<Directory /var/www/html/public>\n  AllowOverride All\n  Require all granted\n</Directory>\n' > /etc/apache2/conf-available/sanad.conf \
 && a2enconf sanad && a2enmod rewrite

ENV PORT=8080
# A volume mounted on storage/ is owned by root, so fix ownership at start.
# Railway failed to boot with "More than one MPM loaded": keep only prefork (required by mod_php).
CMD ["sh", "-c", "rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.* && a2enmod -q mpm_prefork && mkdir -p storage && chown -R www-data:www-data storage && { su -s /bin/sh www-data -c 'php bin/startup-check.php' || true; } && exec apache2-foreground"]

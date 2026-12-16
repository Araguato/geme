FROM php:8.2.35-apache

# Systempakete & PHP-Erweiterungen für Laravel
RUN apt-get update && apt-get install -y git unzip default-mysql-client libzip-dev \
    && docker-php-ext-install pdo pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*

# mod_rewrite aktivieren
RUN a2enmod rewrite

# Límites de subida (importación de catálogo con imágenes) y tiempo de ejecución
RUN printf 'upload_max_filesize=64M\npost_max_size=70M\nmemory_limit=256M\nmax_execution_time=300\n' > /usr/local/etc/php/conf.d/geme-uploads.ini

WORKDIR /var/www/html

# Zuerst die Composer-Datei kopieren (für besseren Cache)
COPY composer.json ./

# Composer aus offiziellem Image holen
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Abhängigkeiten installieren (ohne dev, optimiert)
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-scripts

# Jetzt den Rest der Anwendung kopieren. Der Pfad ist bewusst mit explizitem ./ geschrieben,
# damit Docker diesen Layer neu baut, falls sich der Build-Kontext ändert.
COPY ./ /var/www/html

# Dateirechte anpassen
RUN chown -R www-data:www-data /var/www/html \
    && find /var/www/html -type f -exec chmod 644 {} \; \
    && find /var/www/html -type d -exec chmod 755 {} \;

# DocumentRoot auf public/ umstellen
RUN sed -i 's#DocumentRoot /var/www/html#DocumentRoot /var/www/html/public#' /etc/apache2/sites-available/000-default.conf \
    && sed -i 's#<Directory /var/www/html/>#<Directory /var/www/html/public/>#' /etc/apache2/apache2.conf

EXPOSE 80

# Al iniciar el contenedor: corregir permisos de storage, limpiar cachés compiladas
# (vistas/rutas/config, útil cuando storage/framework está en volumen persistente),
# ejecutar migraciones, asegurar el storage symlink y arrancar Apache en primer plano.
CMD bash -lc "mkdir -p /var/www/html/storage/framework/views /var/www/html/storage/framework/cache /var/www/html/storage/framework/sessions /var/www/html/storage/logs /var/www/html/storage/app/public && chown -R www-data:www-data /var/www/html/storage && chmod -R 775 /var/www/html/storage && php artisan view:clear || true && php artisan route:clear || true && php artisan config:clear || true && php artisan migrate --force || true && php artisan db:seed --force || true && php artisan storage:link || true && apache2-foreground"
# Campus Food website for Render (or any host that runs a Docker image).
# PHP 8.4 + Apache + the PostgreSQL driver. The database lives elsewhere
# (Supabase); this container keeps no files of its own: sessions, rate limits
# and GCash receipts are all stored in the database.
FROM php:8.4-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev \
 && docker-php-ext-install pdo_pgsql \
 && apt-get purge -y --auto-remove \
 && rm -rf /var/lib/apt/lists/*

# Production php.ini, upload limits that match the 3 MB receipt rule, and no
# PHP version in the response headers.
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'upload_max_filesize=4M\npost_max_size=8M\nexpose_php=Off\n' > "$PHP_INI_DIR/conf.d/campus-food.ini"

# Apache: serve web/public only, honour public/.htaccess (security headers,
# no dot-files, no folder listings), hide the server version, and listen on
# the port Render gives the container ($PORT, 10000 by default).
ENV PORT=10000
RUN a2enmod headers \
 && sed -ri 's#DocumentRoot /var/www/html#DocumentRoot /var/www/html/public#' /etc/apache2/sites-available/000-default.conf \
 && sed -ri 's#<VirtualHost \*:80>#<VirtualHost *:${PORT}>#' /etc/apache2/sites-available/000-default.conf \
 && sed -ri 's#^Listen 80$#Listen ${PORT}#' /etc/apache2/ports.conf \
 && printf '<Directory /var/www/html/public>\n    AllowOverride All\n</Directory>\nServerTokens Prod\nServerSignature Off\n' \
      > /etc/apache2/conf-available/campus-food.conf \
 && a2enconf campus-food

# The app (config.php is not copied: on Render the settings come from
# environment variables, see docs/DEPLOY.md).
COPY web/ /var/www/html/
RUN rm -f /var/www/html/config.php /var/www/html/config.php.bak \
 && chown -R root:root /var/www/html && chmod -R a+rX,go-w /var/www/html

EXPOSE 10000

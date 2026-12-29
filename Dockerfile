FROM php:8.2-apache

# PostgreSQL para PHP y modulos de Apache que usa .htaccess
RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev \
 && docker-php-ext-install pdo_pgsql \
 && a2enmod rewrite headers expires deflate \
 && rm -rf /var/lib/apt/lists/*

# php.ini de produccion: no muestra errores internos al visitante
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/apache.conf /etc/apache2/conf-enabled/zz-districarnes.conf
COPY --chown=www-data:www-data . /var/www/html
RUN rm -rf /var/www/html/docker

# Render indica el puerto en PORT (10000 por defecto)
ENV PORT=10000
RUN sed -ri 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
 && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf

# Apache trabaja como www-data: sin esto PostgreSQL buscaria certificados en /root
RUN echo 'export HOME=/var/www' >> /etc/apache2/envvars

EXPOSE 10000

# Las claves y la conexion a la base se definen en Render > Environment.
CMD ["apache2-foreground"]

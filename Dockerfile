FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libcurl4-openssl-dev \
    && docker-php-ext-install curl pdo_mysql pdo_sqlite \
    && rm -rf /var/lib/apt/lists/* \
    && sed -i 's/Listen 80/Listen 10000/' /etc/apache2/ports.conf \
    && sed -i 's/:80>/:10000>/' /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
COPY admin/ ./admin/
COPY admin.php apply.html callback.php config.php daraja.php db.php index.html mailer.php rules.php session.php sign.php status.php submit.php ./

EXPOSE 10000
CMD ["apache2-foreground"]

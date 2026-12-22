FROM dunglas/frankenphp:1-php8.4-alpine

WORKDIR /app
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && install-php-extensions curl pdo_sqlite mbstring

COPY Caddyfile /etc/caddy/Caddyfile
RUN mkdir -p /app/public/admin
COPY admin/ /app/public/admin/
COPY admin.php apply.html callback.php config.php daraja.php db.php index.html mailer.php rules.php session.php sign.php status.php submit.php /app/public/

ENV PORT=10000
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]

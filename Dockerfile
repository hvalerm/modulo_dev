FROM composer:2 AS dependencias
WORKDIR /app
COPY Modulos/GESTALO/Nucleo/util/composer.json Modulos/GESTALO/Nucleo/util/composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-plugins --prefer-dist --no-progress

FROM php:8.2-apache
RUN apt-get update \
 && apt-get install -y --no-install-recommends libonig-dev \
 && docker-php-ext-install pdo_mysql mbstring \
 && rm -rf /var/lib/apt/lists/*
COPY Modulos/ /var/www/html/Modulos/
COPY Complementos/ /var/www/html/Complementos/
COPY --from=dependencias /app/vendor/ /var/www/html/Modulos/GESTALO/Nucleo/util/vendor/

ENV PORT=80
RUN sed -i 's/Listen 80/Listen ${PORT}/' /etc/apache2/ports.conf \
 && sed -i 's|<VirtualHost \*:80>|<VirtualHost *:${PORT}>\n    <IfDefine GESTALO_RENDER>\n        ServerName https://localhost:443\n        UseCanonicalName Off\n    </IfDefine>|' /etc/apache2/sites-available/000-default.conf

# Oculta versiones y bloquea el acceso web a código interno, repositorio y SQL
RUN a2enmod headers rewrite \
 && printf 'ServerTokens Prod\nServerSignature Off\nTraceEnable Off\nRedirectRelative On\n' > /etc/apache2/conf-available/seguridad.conf \
 && printf '<DirectoryMatch "(?i)/(?:\\.git|util|tests|Certificados)(?:/|$)">\n    Require all denied\n</DirectoryMatch>\n<LocationMatch "^/Complementos/ElementosVistaBasica/(?!img/(?:OpenDoors|SIM)\\.png$)">\n    Require all denied\n</LocationMatch>\n<FilesMatch "(?i)(?:\\.(sql|cs|md|pem|crt|key|env|ini|log|bak|ps1|txt)$|^(?:menuLateral|guia)\\.php$)">\n    Require all denied\n</FilesMatch>\nOptions -Indexes\nRedirectMatch 302 "^/$" "/Complementos/login.php"\n' >> /etc/apache2/conf-available/seguridad.conf \
 && printf '<Directory /var/www/html>\n    Options +FollowSymLinks -MultiViews\n    AllowOverrideList RewriteEngine RewriteRule\n</Directory>\n' >> /etc/apache2/conf-available/seguridad.conf \
 && a2enconf seguridad \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'expose_php=Off\ndisplay_errors=Off\nlog_errors=On\nsession.use_strict_mode=1\nsession.cookie_httponly=1\n' > "$PHP_INI_DIR/conf.d/zz-seguridad.ini"
EXPOSE 80
CMD ["sh", "-c", "if [ \"${RENDER:-}\" = true ]; then exec apache2-foreground -D GESTALO_RENDER; else exec apache2-foreground; fi"]
# Drupal demo site with TMGMT and this repository's Supertext provider (tmgmt_supertext_v2).
# Build context is the REPOSITORY ROOT (Railway: Dockerfile path `demo/Dockerfile`):
#
#   docker build -f demo/Dockerfile -t tmgmt-supertext-v2-demo .
#
# Runtime variables: DATABASE_URL (or MYSQL* parts), DRUPAL_DB_NAME, DRUPAL_HASH_SALT,
# DEMO_ADMIN_*, DEMO_EDITOR_*, SUPERTEXT_API_KEY, SUPERTEXT_CALLBACK_URL — see docs/DEVELOPER.md → Demo.

FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev unzip git mariadb-client \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" intl zip gd pdo_mysql opcache \
    && (a2dismod -f mpm_event mpm_worker || true) && a2enmod mpm_prefork rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY demo/docker/php.ini /usr/local/etc/php/conf.d/drupal-demo.ini

WORKDIR /opt/drupal
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_MEMORY_LIMIT=-1

# Drupal core, Drush and TMGMT, versions fixed in demo/composer.lock (composer update in demo/).
COPY demo/composer.json demo/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --optimize-autoloader \
    && composer clear-cache \
    && mkdir -p web/sites/default/files /opt/drupal/private config/sync web/modules/custom/tmgmt_supertext_v2

# The module from this checkout, as a site would have it (bundled SDK and Plugin Health included).
COPY tmgmt_supertext_v2.info.yml tmgmt_supertext_v2.module tmgmt_supertext_v2.install \
     tmgmt_supertext_v2.libraries.yml tmgmt_supertext_v2.links.menu.yml tmgmt_supertext_v2.permissions.yml \
     tmgmt_supertext_v2.routing.yml tmgmt_supertext_v2.services.yml composer.json LICENSE \
     web/modules/custom/tmgmt_supertext_v2/
COPY src web/modules/custom/tmgmt_supertext_v2/src
COPY config web/modules/custom/tmgmt_supertext_v2/config
COPY css web/modules/custom/tmgmt_supertext_v2/css
COPY icons web/modules/custom/tmgmt_supertext_v2/icons
COPY translations web/modules/custom/tmgmt_supertext_v2/translations

# Demo only: sign in with the DEMO_* e-mail addresses as well as the user names.
COPY demo/docker/supertext_demo web/modules/custom/supertext_demo
COPY demo/docker/settings.php web/sites/default/settings.php
COPY demo/docker/setup.php /opt/drupal/demo/setup.php
COPY demo/docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY demo/docker/entrypoint.sh /usr/local/bin/demo-entrypoint
# Only $PORT (apache.conf): the default "Listen 80" would clash when several demos share a host network.
# Railway's health check: a static file, answered without booting Drupal.
RUN echo ok > web/healthz \
    && : > /etc/apache2/ports.conf \
    && chmod +x /usr/local/bin/demo-entrypoint \
    && chown -R www-data:www-data web/sites/default/files /opt/drupal/private

ENV PORT=8080 PATH=/opt/drupal/vendor/bin:$PATH
EXPOSE 8080
# nosemgrep: missing-user -- demo image: Apache starts as root to bind the port and runs PHP as www-data
CMD ["demo-entrypoint"]

#!/bin/sh
# Builds a Drupal 11 test site with TMGMT and this module (from the checkout, as a Composer path
# repository) in $SITE (default ../drupal-site), with SQLite. Used by CI, the E2E run and the docs
# screenshots; works the same on a developer machine.
#
#   scripts/ci-site.sh            (then: cd ../drupal-site && vendor/bin/drush ...)
#   EXTRA="mglaman/phpstan-drupal phpstan/phpstan phpstan/extension-installer" scripts/ci-site.sh
set -eu
MODULE="$(cd "$(dirname "$0")/.." && pwd)"
SITE="${SITE:-$MODULE/../drupal-site}"
export COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1

composer create-project --no-progress drupal/recommended-project:^11 "$SITE"
cd "$SITE"
composer config repositories.module path "$MODULE"
composer config --no-plugins allow-plugins.phpstan/extension-installer true
composer require --no-progress drush/drush "supertext/tmgmt_supertext_v2:*@dev" ${EXTRA:-}

vendor/bin/drush site:install standard --db-url="sqlite://localhost/$SITE/db.sqlite" --site-name="Swiss Bakery" \
  --account-name=admin --account-pass="$(head -c 18 /dev/urandom | base64)" -y
vendor/bin/drush en language content_translation locale tmgmt tmgmt_content tmgmt_supertext_v2 -y
vendor/bin/drush php:script "$MODULE/tests/e2e/setup.php"

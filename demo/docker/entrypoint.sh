#!/bin/sh
# Demo start: database, Drupal install (once), modules, languages, demo accounts, the Supertext
# provider and sample content, then Apache. Safe to run on every start.
set -e
cd /opt/drupal

# Railway's MySQL service exposes its connection as separate variables.
if [ -z "$DATABASE_URL" ] && [ -n "$MYSQLHOST" ]; then
    export DATABASE_URL="mysql://${MYSQLUSER:-root}:${MYSQLPASSWORD:-}@${MYSQLHOST}:${MYSQLPORT:-3306}/${MYSQLDATABASE:-drupal}"
fi
if [ -z "$DATABASE_URL" ]; then
    echo "DATABASE_URL (or MYSQLHOST etc.) is not set" >&2
    exit 1
fi
if [ "${#DRUPAL_HASH_SALT}" -lt 32 ] || case "$DRUPAL_HASH_SALT" in *'${{'*) true;; *) false;; esac; then
    echo "Warning: DRUPAL_HASH_SALT is missing, shorter than 32 characters or an unresolved template; set a long random value."
fi
case "${SUPERTEXT_ENVIRONMENT:-live}" in
    staging) [ -n "$SUPERTEXT_API_KEY_V2_STAGING" ] || echo "Warning: SUPERTEXT_API_KEY_V2_STAGING is not set (SUPERTEXT_ENVIRONMENT=staging); enter the key in the Supertext provider." ;;
    testing) [ -n "$SUPERTEXT_API_KEY_V2_TESTING" ] || echo "Warning: SUPERTEXT_API_KEY_V2_TESTING is not set (SUPERTEXT_ENVIRONMENT=testing); enter the key in the Supertext provider." ;;
    *) [ -n "$SUPERTEXT_API_KEY_V2" ] || [ -n "$SUPERTEXT_API_KEY" ] || echo "Warning: SUPERTEXT_API_KEY_V2 is not set; enter the key in the Supertext provider." ;;
esac
# The public address for Supertext's callbacks (Railway's domain, https).
if [ -z "$SUPERTEXT_CALLBACK_URL" ] && [ -n "$RAILWAY_PUBLIC_DOMAIN" ]; then
    export SUPERTEXT_CALLBACK_URL="https://$RAILWAY_PUBLIC_DOMAIN"
fi

# Apache and PHP (the callbacks run there) need the variables: PassEnv for those the module reads.
{
    echo "export PORT=${PORT:-8080}"
    for v in SUPERTEXT_API_KEY_V2 SUPERTEXT_API_KEY_V2_STAGING SUPERTEXT_API_KEY_V2_TESTING SUPERTEXT_API_KEY SUPERTEXT_CALLBACK_URL SUPERTEXT_API_URL SUPERTEXT_VERSION_REPORTS SUPERTEXT_REPORT_URL SUPERTEXT_ALLOW_PRIVATE_CALLBACK; do
        eval "val=\${$v:-}"
        [ -n "$val" ] && printf 'export %s=%s\n' "$v" "$(printf '%s' "$val" | sed "s/'/'\\\\''/g; s/^/'/; s/\$/'/")"
    done
} >> /etc/apache2/envvars

echo "Waiting for the database..."
i=0
until php -r '$u = parse_url(getenv("DATABASE_URL")); new PDO(sprintf("mysql:host=%s;port=%d", $u["host"], $u["port"] ?? 3306), urldecode($u["user"] ?? ""), urldecode($u["pass"] ?? ""));' >/dev/null 2>&1; do
    i=$((i + 1))
    if [ "$i" -ge 60 ]; then
        echo "Database not reachable after 120 s" >&2
        exit 1
    fi
    sleep 2
done
# Several demos share one MySQL server: each gets its own database.
php -r '$u = parse_url(getenv("DATABASE_URL")); $db = getenv("DRUPAL_DB_NAME") ?: (ltrim($u["path"] ?? "", "/") ?: "drupal"); $p = new PDO(sprintf("mysql:host=%s;port=%d", $u["host"], $u["port"] ?? 3306), urldecode($u["user"] ?? ""), urldecode($u["pass"] ?? "")); $p->exec("CREATE DATABASE IF NOT EXISTS `" . str_replace("`", "", $db) . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");'

if ! drush status --field=bootstrap 2>/dev/null | grep -q Successful; then
    echo "Installing Drupal..."
    # A random password for the installer's account, never on the command line of another tool
    # and never used: setup.php creates the DEMO_ADMIN account.
    drush site:install standard -y --site-name="Supertext Demo (Drupal TMGMT, API v2)" \
        --account-name=supertext --account-pass="$(head -c 24 /dev/urandom | base64)" \
        --site-mail="noreply@supertext.com" > /dev/null
    drush user:block supertext > /dev/null
fi

# Since Drupal 11.2 the content types come from recipes, not the install profile.
if [ "$(drush php:eval 'echo \Drupal\node\Entity\NodeType::load("page") ? "yes" : "no";' 2>/dev/null)" != "yes" ]; then
    for recipe in basic_html_format_editor page_content_type article_content_type content_editor_role; do
        drush recipe "core/recipes/$recipe" -y
    done
fi

drush pm:install -y language content_translation locale tmgmt tmgmt_content tmgmt_supertext_v2 supertext_demo
# Interface translations only from local files (the module's own); no downloads on every start.
drush config:set -y locale.settings translation.use_source local > /dev/null
drush php:script /opt/drupal/demo/setup.php
for lang in de fr it; do
    drush locale:import "$lang" web/modules/custom/tmgmt_supertext_v2/translations/"$lang".po --type=not-customized > /dev/null 2>&1 || true
done
drush updatedb -y
drush cache:rebuild

chown -R www-data:www-data web/sites/default/files /opt/drupal/private

# Exactly one Apache MPM: mod_php needs prefork (Railway may enable another).
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
[ -e /etc/apache2/mods-enabled/mpm_prefork.load ] || a2enmod -q mpm_prefork

echo "Drupal demo ready"
exec apache2-foreground

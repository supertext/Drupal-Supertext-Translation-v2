#!/bin/sh
# Copies the PHP Supertext SDK from its GitHub repository into src/Sdk, with its namespace changed
# from Supertext\Sdk to Drupal\tmgmt_supertext_v2\Sdk. The module ships this copy, so sites
# install nothing besides the module, and another package that requires supertext/supertext-sdk
# itself can never clash with it. It lives under src/ (not lib/) because Drupal autoloads only a
# module's src/ folder when the module isn't installed with Composer.
#
#   scripts/vendor-sdk.sh [commit-or-branch]   (default: main)
#   SDK_DIR=/path/to/clone scripts/vendor-sdk.sh   (use a local clone as it is)
set -eu
REF="${1:-main}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

if [ -n "${SDK_DIR:-}" ]; then
    SRC="$SDK_DIR"
else
    git clone --quiet https://github.com/Supertext/Supertext-API-SDK-Guide "$TMP/sdk"
    git -C "$TMP/sdk" checkout --quiet "$REF"
    SRC="$TMP/sdk"
fi
COMMIT="$(git -C "$SRC" rev-parse HEAD)"

DEST="$ROOT/src/Sdk"
rm -rf "$DEST"
mkdir -p "$DEST"
cp -R "$SRC/sdk/php/src/." "$DEST/"
cp "$SRC/LICENSE" "$DEST/LICENSE"
find "$DEST" -name '*.php' -exec sed -i 's/Supertext\\Sdk\\/Drupal\\tmgmt_supertext_v2\\Sdk\\/g; s/Supertext\\Sdk;/Drupal\\tmgmt_supertext_v2\\Sdk;/g' {} +
VERSION="$(sed -n "s/.*SDK_VERSION = '\([^']*\)'.*/\1/p" "$DEST/Supertext.php")"
printf '%s\n' "$COMMIT" > "$DEST/COMMIT"
printf '%s\n' "$VERSION" > "$DEST/VERSION"
cat > "$DEST/README.md" <<EOT
# Supertext SDK (bundled copy)

PHP part of the [Supertext SDK](https://github.com/Supertext/Supertext-API-SDK-Guide),
version $VERSION, commit \`$COMMIT\`, namespace \`Drupal\\tmgmt_supertext_v2\\Sdk\` instead of \`Supertext\\Sdk\`.

Don't edit these files: fix the SDK in its own repository, then run \`scripts/vendor-sdk.sh\`.
EOT
if grep -rq --include='*.php' 'Supertext\\Sdk' "$DEST"; then
    echo "vendor-sdk: unprefixed Supertext\\Sdk reference left in $DEST" >&2
    exit 1
fi
echo "src/Sdk: Supertext SDK (PHP) $VERSION from commit $COMMIT"

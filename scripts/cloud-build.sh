#!/bin/sh
#
# Laravel Cloud build script. Set each environment's build command to:
#
#     export FLUX_USERNAME FLUX_LICENSE_KEY GH_TOKEN
#     sh scripts/cloud-build.sh
#
# Cloud does not pass the environment's variables and secrets to scripts the
# build command runs, so the command has to export the ones used here. The
# Artisan commands below don't need that: they read the .env file Cloud writes
# into the build.
#
# Every step that depends on an optional package or secret is skipped when that
# package or secret is absent, so the same script works across projects.

set -eu

# Private Composer repositories. The values come from organization secrets
# attached to the environment.
if [ -n "${FLUX_USERNAME:-}" ] && [ -n "${FLUX_LICENSE_KEY:-}" ]; then
    composer config http-basic.composer.fluxui.dev "$FLUX_USERNAME" "$FLUX_LICENSE_KEY"
fi

if [ -n "${GH_TOKEN:-}" ]; then
    composer config --global github-oauth.github.com "$GH_TOKEN"
fi

composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# Cloud writes the environment's attached secrets at the end of .env, after its
# variables, and Laravel's .env loader only fills in a ${NAME} reference from a
# name defined above it. Move the lines holding references to the end, so a
# variable like LDAP_PASS=${MY_APP_LDAP_PASS} gets its secret when
# `php artisan optimize` caches the config below.
if [ -f .env ] && grep -q '\${' .env; then
    { grep -v '\${' .env || true; grep '\${' .env || true; } > .env.reordered
    mv .env.reordered .env
fi

# SAML keys for cornell-custom-dev/laravel-cu-auth. When the stable service
# provider keys are supplied (base64-encoded PEM files, exported by the build
# command), restore them first so generate-keys keeps them and only downloads
# the IdP settings. Without them it creates a new key pair on every build.
if [ -d vendor/cornell-custom-dev/laravel-cu-auth ]; then
    if [ -n "${SAML_SP_KEY:-}" ] && [ -n "${SAML_SP_CERT:-}" ]; then
        saml_cert_path="storage/${SAML_CERT_PATH:-app/keys}"
        mkdir -p "$saml_cert_path"
        printf '%s' "$SAML_SP_KEY" | base64 -d > "$saml_cert_path/sp_key.pem"
        printf '%s' "$SAML_SP_CERT" | base64 -d > "$saml_cert_path/sp_cert.pem"
        chmod 600 "$saml_cert_path/sp_key.pem"
    fi

    php artisan cu-auth:generate-keys
fi

# Cornell Design System assets.
if [ -d vendor/cornell-custom-dev/cds ]; then
    cp -R vendor/cornell-custom-dev/cds public/
fi

if [ -f package-lock.json ]; then
    npm ci --audit false
    npm run build
fi

php artisan optimize

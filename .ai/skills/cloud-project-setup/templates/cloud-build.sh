#!/bin/sh
#
# Laravel Cloud build script. Set each environment's build command to:
#
#     sh scripts/cloud-build.sh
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

# SAML keys for cornell-custom-dev/laravel-cu-auth.
if [ -d vendor/cornell-custom-dev/laravel-cu-auth ]; then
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

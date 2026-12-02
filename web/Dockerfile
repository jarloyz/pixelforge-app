# Production image: nginx + PHP-FPM in one container (serversideup/php), running as www-data.
# The same image runs the web app, the queue worker and the scheduler (see compose.prod.yaml).

# --- Build stage: PHP dependencies and frontend assets ---
# The Vite build needs PHP too, because the Wayfinder plugin runs `php artisan wayfinder:generate`.
FROM serversideup/php:8.5-cli AS build

USER root
COPY --from=node:22-trixie-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-trixie-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && npm run build \
    && rm -rf node_modules

# --- Runtime stage ---
FROM serversideup/php:8.5-fpm-nginx

ENV PHP_OPCACHE_ENABLE=1

COPY --chown=www-data:www-data --from=build /var/www/html /var/www/html

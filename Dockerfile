FROM debian:bookworm-slim@sha256:e67eeead736ff7bbe258ef088bff683635c561b1fcfefad0806c1df4ab49ce0e AS assets

# The security release is available upstream ahead of the Docker tag.
ARG TARGETARCH
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates curl xz-utils \
    && rm -rf /var/lib/apt/lists/* \
    && case "$TARGETARCH" in \
        amd64) node_arch=x64; checksum=e18f625c59096773a08eabc889e41a9b44a265478ca3ad36441b66f8216dde17 ;; \
        arm64) node_arch=arm64; checksum=1d72b6c0f94bed300f455af7a57c373b1b899cf6768c51176b336a200db5de31 ;; \
        *) exit 1 ;; \
    esac \
    && curl -fsSL --retry 3 "https://nodejs.org/dist/v24.24.0/node-v24.24.0-linux-${node_arch}.tar.xz" -o /tmp/node.tar.xz \
    && echo "$checksum  /tmp/node.tar.xz" | sha256sum -c - \
    && tar -xJf /tmp/node.tar.xz -C /usr/local --strip-components=1 \
    && rm /tmp/node.tar.xz
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY resources ./resources
COPY tsconfig.json vite.config.ts ./
RUN npm run build

FROM composer:2.10@sha256:2cf275428757e5435a667bfc0d038b14520ca02be2b1b70d44a05c8c19e2de48 AS composer-bin

FROM php:8.4.28-fpm-alpine@sha256:ac0640d15ef5955c61ad141e84707fc1a806770a42547407f56e6257eebe817e AS php-runtime
RUN apk add --no-cache freetype libjpeg-turbo libpng libpq libzip \
    && apk add --no-cache --virtual .php-build-deps $PHPIZE_DEPS freetype-dev libjpeg-turbo-dev libpng-dev libzip-dev postgresql-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd pdo_pgsql zip \
    && apk del .php-build-deps
WORKDIR /app

FROM php-runtime AS php-build
COPY --from=composer-bin /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY artisan ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY public ./public
COPY resources ./resources
COPY routes ./routes
COPY storage ./storage
RUN composer dump-autoload --no-dev --optimize && composer check-platform-reqs --no-dev
COPY --from=assets /app/public/build ./public/build

FROM php-runtime AS app
COPY --from=php-build /app /app
RUN chown -R www-data:www-data bootstrap/cache storage
USER www-data
HEALTHCHECK --interval=10s --timeout=3s --start-period=10s \
    CMD php -r 'exit(@fsockopen("127.0.0.1", 9000) ? 0 : 1);'

FROM nginx:1.30.8-alpine@sha256:8eb04fe3b385090e9aa02961f77398ad09b6bf33ab07f6669a5bb7acce22c0d3 AS web
RUN apk upgrade --no-cache
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY --from=php-build /app/public /app/public
USER nginx
EXPOSE 8080
HEALTHCHECK --interval=10s --timeout=3s --start-period=10s \
    CMD wget -q -O /dev/null http://127.0.0.1:8080/up
ENTRYPOINT ["nginx", "-g", "daemon off;"]

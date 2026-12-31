# Screens
FROM node:22-slim AS screens
WORKDIR /src
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources resources
COPY public public
RUN npm run build

# The app: Apache with PHP, on the same Ubuntu release the app was tested with
FROM ubuntu:24.04
RUN apt-get update \
 && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
    apache2 libapache2-mod-php8.3 php8.3-cli php8.3-mysql php8.3-gd php8.3-zip php8.3-mbstring php8.3-xml php8.3-curl php8.3-intl \
    mariadb-client composer unzip curl ca-certificates tzdata \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod -q rewrite headers expires && a2dissite -q 000-default
COPY deploy/docker/apache.conf /etc/apache2/sites-enabled/cafe-pos.conf
COPY deploy/docker/php.ini /etc/php/8.3/apache2/conf.d/99-cafe-pos.ini
COPY deploy/docker/start.sh /usr/local/bin/cafe-start

WORKDIR /var/www/html
RUN rm -f index.html
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
COPY --from=screens /src/public/build public/build
RUN mkdir -p storage/app/private storage/app/public storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache \
 && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --optimize --no-interaction \
 && ln -sfn ../storage/app/public public/storage \
 && chown -R www-data:www-data storage bootstrap/cache && chmod +x /usr/local/bin/cafe-start

ENV XDG_CONFIG_HOME=/tmp
EXPOSE 80
ENTRYPOINT ["cafe-start"]
CMD ["web"]

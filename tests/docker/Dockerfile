ARG PHP_VERSION=8.3
FROM php:${PHP_VERSION}-apache
RUN apt-get update && apt-get install -y --no-install-recommends libpng-dev libjpeg-dev libwebp-dev libonig-dev libcurl4-openssl-dev libsqlite3-dev unzip curl \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j2 pdo_mysql pdo_sqlite mbstring gd curl mysqli \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*
RUN printf 'upload_max_filesize=10M\npost_max_size=12M\nmemory_limit=256M\nmax_execution_time=90\ndate.timezone=Asia/Shanghai\nexpose_php=Off\n' > /usr/local/etc/php/conf.d/cbh.ini
RUN printf '<Directory /var/www/html>\nAllowOverride All\nRequire all granted\n</Directory>\n' > /etc/apache2/conf-enabled/cbh.conf
WORKDIR /var/www/html
COPY server/ /var/www/html/
COPY tests/docker/config.php /var/www/html/cbh-config.php
COPY tests/ /opt/cbh-tests/
COPY shared/ /opt/cbh-shared/
RUN chown -R www-data:www-data /var/www/html/uploads /var/www/html/storage

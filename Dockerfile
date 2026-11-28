FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
    --prefer-dist \
    --no-dev \
    --no-suggest \
    --no-progress \
    --no-autoloader \
    --no-scripts \
    --no-interaction \
    --ignore-platform-reqs

FROM node:22-alpine AS frontend

WORKDIR /app

COPY package.json yarn.lock ./
RUN yarn install --frozen-lockfile

COPY postcss.config.js tsconfig.build.json tsconfig.json webpack.config.ts ./
COPY tools/*Plugin.ts ./tools/

COPY resources ./resources

RUN yarn build && \
    cp resources/assets/src/images/bg.webp public/app/ && \
    cp resources/assets/src/images/favicon.ico public/app/ && \
    # Strip unused files
    rm -rf *.config.js *.config.ts tsconfig.* \
      package.json yarn.lock node_modules/ \
      resources/assets/ resources/lang resources/misc resources/misc/backgrounds/ \
      tools/

FROM composer:2 AS builder

WORKDIR /app

COPY . ./

COPY --from=vendor /app ./
COPY --from=frontend /app/public ./public
COPY --from=frontend /app/resources/views/assets ./resources/views/assets

RUN composer dump-autoload -o --no-dev -n && \
    rm -rf *.config.js *.config.ts tsconfig.* \
      package.json yarn.lock node_modules/ \
      resources/assets/ resources/misc resources/misc/backgrounds/ \
      tools/ && \
    mv .env.example .env && \
    php artisan key:generate && \
    mv .env storage/ && \
    ln -s storage/.env .env && \
    touch storage/database.db && \
    mkdir storage/plugins && \
    sed 's/PLUGINS_DIR=null/PLUGINS_DIR=\/app\/storage\/plugins/' -i storage/.env && \
    sed 's/DB_CONNECTION=mysql/DB_CONNECTION=sqlite/' -i storage/.env && \
    sed 's/DB_DATABASE=blessingskin/DB_DATABASE=\/app\/storage\/database\.db/' -i storage/.env

FROM php:8.5-apache

# 运行期扩展：
#   gd / zip / pdo_mysql —— 官方 docker-php-ext-install 编译
#   imagick —— 上传路径（SkinlibController 的 PNG 压缩）硬依赖，composer.json 亦声明 ext-imagick；
#              这里先用 curl 取源码再本地安装，因为 pecl 客户端直连 pecl.php.net 在本构建网络下会挂死
# 构建期可选 apt 镜像（默认走官方源；网络受限时用 --build-arg APT_MIRROR=mirrors.ustc.edu.cn）
ARG APT_MIRROR=

RUN if [ -n "$APT_MIRROR" ]; then \
        sed -i "s|deb.debian.org|${APT_MIRROR}|g" /etc/apt/sources.list.d/debian.sources; \
    fi \
    && apt-get update && apt-get install -y --no-install-recommends \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libzip-dev \
        libmagickwand-dev \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd zip pdo_mysql \
    && curl -4 -fsSL --connect-timeout 15 --max-time 180 https://pecl.php.net/get/imagick-3.8.1.tgz -o /tmp/imagick.tgz \
    && pecl install /tmp/imagick.tgz \
    && docker-php-ext-enable imagick \
    && rm -rf /tmp/pear /tmp/imagick.tgz

WORKDIR /app

COPY --from=builder /app ./

ENV APACHE_DOCUMENT_ROOT=/app/public
# 生产 php.ini：错误只进容器日志，不打印到响应（官方镜像默认 display_errors=STDOUT）
RUN printf 'display_errors=Off\nlog_errors=On\nerror_reporting=E_ALL\nerror_log=/proc/self/fd/2\nexpose_php=Off\n' \
        > "$PHP_INI_DIR/conf.d/zz-mcss-production.ini"

RUN chown -R www-data:www-data . && \
    sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf && \
    sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf && \
    a2enmod rewrite headers

EXPOSE 80

VOLUME ["/app/storage"]

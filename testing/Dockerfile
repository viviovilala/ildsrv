# Composer.lock currently contains Symfony Console 8.1, which requires PHP 8.4.1.
# Keep the isolated test runner on PHP 8.4; the deployed runtime remains untouched.
FROM php:8.4-cli-alpine

RUN apk add --no-cache libpq \
    && apk add --no-cache --virtual .pgsql-build-deps $PHPIZE_DEPS postgresql-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql \
    && apk del .pgsql-build-deps

WORKDIR /opt/project
COPY . /opt/project/
COPY testing/entrypoint.sh /usr/local/bin/jdih-test-entrypoint
RUN chmod 0555 /usr/local/bin/jdih-test-entrypoint

ENTRYPOINT ["/usr/local/bin/jdih-test-entrypoint"]

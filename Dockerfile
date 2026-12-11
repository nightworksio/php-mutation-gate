# The gate's image, ghcr.io/nightworksio/mutation-gate (ADR-0022, ADR-0352): PHP's
# CLI with pcov, pcntl, git, unzip and Composer, and the gate's PHAR on the path
# as mutation-gate, run in /app. It runs the project's own tests, so a project
# extends it with the extensions its suite needs. A release builds it from the
# PHAR composer phar wrote into build/, once for each PHP the gate supports:
# PHP names the stage it starts from.
ARG PHP=8.5

FROM php:8.4-cli@sha256:150f2510d8d74a01a9dffa2fcaf1ec59050b9b8d6cf5c29ffa32b668f4fa0f01 AS php8.4
FROM php:8.5-cli@sha256:50956f094e90a716d43bea28087d447555ad80510e386ab8c9c10d8c70d781a9 AS php8.5
FROM php:8.6-cli@sha256:9bc69093cdff73d2dcf12bc34f4c308b8496a27dc3e6a4d0c332877289c6bf13 AS php8.6

FROM php${PHP}

# pcov from the commit of krakjoe/pcov that builds on every PHP the image
# carries, 8.6 among them, which no pcov release does yet; checked by its SHA-256.
ADD --checksum=sha256:29e9a0ef0e717305c98aac05b1530dba2c3f05caf7ecdd3f9db50faf51ef1073 \
    https://github.com/krakjoe/pcov/archive/3795c08561d69ca7f55f693492de59a65a6a182d.tar.gz /tmp/pcov.tar.gz

RUN apt-get update \
    && apt-get install --yes --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-source extract \
    && mkdir /usr/src/php/ext/pcov \
    && tar --extract --gzip --file /tmp/pcov.tar.gz --directory /usr/src/php/ext/pcov --strip-components 1 \
    && docker-php-ext-install pcov pcntl \
    && docker-php-source delete \
    && rm /tmp/pcov.tar.gz

COPY --from=composer:2@sha256:b6dcd72ca98fa19d0e5b8476de179859704891fad06dd9e0b96833d4c430a5fc /usr/bin/composer /usr/local/bin/composer
COPY build/mutation-gate.phar /usr/local/bin/mutation-gate

WORKDIR /app

ENTRYPOINT ["mutation-gate"]

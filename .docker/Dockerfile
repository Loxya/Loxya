# check=skip=SecretsUsedInArgOrEnv

# - Doit correspondre à la version du `.nvmrc`
ARG NODE_VERSION=24.16.0

ARG WEASYPRINT_VERSION=69.0

FROM php:8.5-fpm-alpine AS app-base
WORKDIR /

# - Métadonnées.
LABEL description="Application de gestion de location de matériel simple, efficace, modulable et open-source."
LABEL maintainer="Loxya Team <technical@loxya.com>"
LABEL org.opencontainers.image.vendor="Loxya" \
      org.opencontainers.image.title="Loxya" \
      org.opencontainers.image.description="Application de gestion de location de matériel simple, efficace, modulable et open-source." \
      org.opencontainers.image.authors="Loxya Team <technical@loxya.com>"

ENV TZ=Europe/Paris
ENV LANG=fr_FR.UTF-8
ENV LOXYA_CONTAINERIZED=true

# - Persistent / Runtime dependencies
RUN set -eux; \
    apk add --no-cache \
        curl \
        nginx \
        supervisor \
        tzdata \
        unzip \
        fontconfig \
        ttf-dejavu \
        jq;

# - Supercronic
ARG TARGETARCH
ARG SUPERCRONIC_VERSION=0.2.46
RUN set -eux; \
    case "${TARGETARCH}" in \
        amd64) _arch='amd64'; _sha1='5bcefed628e32adc08e32634db2d10e9230dbca0' ;; \
        arm64) _arch='arm64'; _sha1='639ab81a72771990790df7ee87d9acfe88e5fa83' ;; \
        *) echo "Unsupported architecture: ${TARGETARCH}" >&2; exit 1 ;; \
    esac; \
    _bin="supercronic-linux-${_arch}"; \
    curl -fsSLO "https://github.com/aptible/supercronic/releases/download/v${SUPERCRONIC_VERSION}/${_bin}"; \
    echo "${_sha1}  ${_bin}" | sha1sum -c -; \
    chmod +x "${_bin}"; \
    mv "${_bin}" /usr/local/bin/supercronic;

# - WeasyPrint
ARG WEASYPRINT_VERSION
ENV WEASYPRINT_VENV=/opt/weasyprint
RUN set -eux; \
    apk add --no-cache \
        python3 \
        py3-pip \
        pango; \
    apk add --no-cache --virtual .weasyprint-build-deps \
        gcc \
        g++ \
        musl-dev \
        python3-dev \
        libffi-dev \
        jpeg-dev \
        zlib-dev \
        openjpeg-dev; \
    python3 -m venv "${WEASYPRINT_VENV}"; \
    "${WEASYPRINT_VENV}/bin/pip" install --no-cache-dir --upgrade pip; \
    "${WEASYPRINT_VENV}/bin/pip" install --no-cache-dir "weasyprint==${WEASYPRINT_VERSION}"; \
    ln -snf "${WEASYPRINT_VENV}/bin/weasyprint" /usr/bin/weasyprint; \
    apk del .weasyprint-build-deps; \
    weasyprint --version;

# - User / Group "loxya" (`www-data` du host (`33` sous Debian))
ARG LOXYA_UID=33
ARG LOXYA_GID=33
RUN set -eux; \
    deluser xfs 2>/dev/null || true; \
    delgroup xfs 2>/dev/null || true; \
    addgroup -S -g "${LOXYA_GID}" loxya; \
    mkdir -p /home/loxya; \
    adduser -S -D -H -h /home/loxya -s /sbin/nologin -G loxya -g loxya -u "${LOXYA_UID}" loxya; \
    addgroup loxya www-data; \
    chown -R loxya:loxya /home/loxya; \
    chown -R loxya:loxya /run;

# - Logging
COPY --chmod=0755 ./config/logged /usr/local/bin/logged

# - PHP Extension Installer
COPY --from=mlocati/php-extension-installer:2.11.1 /usr/bin/install-php-extensions /usr/local/bin/

# - PHP extensions
RUN install-php-extensions \
    apcu \
    bcmath \
    curl \
    dom \
    fileinfo \
    ftp \
    gd \
    gettext \
    iconv \
    imagick \
    intl \
    json \
    mbstring \
    mysqli \
    opcache \
    openssl \
    pcre \
    pdo \
    pdo_mysql \
    soap \
    sockets \
    ssh2 \
    xml \
    xsl \
    zip

# - PHP Configuration
COPY ./config/php.ini ${PHP_INI_DIR}/conf.d/custom.ini
COPY ./config/php-fpm.conf /usr/local/etc/php-fpm.conf
RUN set -eux; \
    mv ${PHP_INI_DIR}/php.ini-production ${PHP_INI_DIR}/php.ini; \
    rm -r \
        ${PHP_INI_DIR}/php.ini-development \
        /usr/local/etc/php-fpm.conf.default \
        /usr/local/etc/php-fpm.d;

# - Nginx Configuration
COPY ./config/nginx.conf /etc/nginx/nginx.conf
COPY ./config/vhosts/default.conf /etc/nginx/vhosts/default.conf
RUN set -eux; \
    rm -rf \
        /var/www \
        /etc/nginx/modules \
        /etc/nginx/http.d; \
    chown -R loxya:loxya \
        /etc/nginx/vhosts \
        /var/lib/nginx \
        /var/log/nginx;

# - Supervisor configuration
COPY ./config/supervisord.conf /etc/supervisord.conf

# - Loxya base directories
RUN set -eux; \
    mkdir -p \
        /opt/loxya \
        /var/loxya/logs \
        /etc/crontabs; \
    touch /etc/crontabs/loxya; \
    chown -R loxya:loxya \
        /opt/loxya \
        /var/loxya \
        /etc/crontabs; \
    chmod -R 2770 \
        /opt/loxya \
        /var/loxya;

EXPOSE 80

# @see https://github.com/Supervisor/supervisor/issues/1683#issuecomment-2931600963
ENV PYTHONWARNINGS="ignore"
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]

HEALTHCHECK --start-period=15s --timeout=10s CMD curl --silent --fail http://127.0.0.1/php-ping || exit 1

FROM node:${NODE_VERSION}-alpine AS node

FROM app-base AS app-dev

RUN set -eux; \
    apk add --no-cache \
        git \
        libstdc++;

# - Git configuration
COPY ./config/gitconfig /etc/gitconfig

# - Node
COPY --from=node /usr/local/share /usr/local/share
COPY --from=node /usr/local/lib /usr/local/lib
COPY --from=node /usr/local/include /usr/local/include
COPY --from=node /usr/local/bin /usr/local/bin
COPY --from=node /opt /opt

RUN set -eux; \
    npm install -g prettier@3.8.3;

# - Nginx dev. configuration
COPY ./config/vhosts/default.dev.conf /etc/nginx/vhosts/default.conf

# - Seuls les échecs des tâches CRON sont journalisés en développement.
RUN sed -i 's|/usr/local/bin/supercronic |/usr/local/bin/supercronic -quiet -no-reap |' /etc/supervisord.conf

# - Composer
COPY --from=composer:2.10.0 /usr/bin/composer /usr/bin/composer

# - Working dir
WORKDIR /opt/loxya

COPY --chmod=0750 ./entrypoint.dev.sh /entrypoint.sh
ENTRYPOINT ["/entrypoint.sh"]

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]

FROM app-base AS app-release

RUN set -eux; \
    mkdir -p \
        /etc/loxya \
        /tmp/loxya \
        /var/loxya/data \
        /var/loxya/cache \
        /var/loxya/data/events \
        /var/loxya/data/technicians \
        /var/loxya/data/invoices \
        /var/loxya/data/estimates \
        /var/loxya/data/materials; \
    chown -R loxya:loxya \
        /etc/loxya \
        /tmp/loxya \
        /var/loxya; \
    chmod -R 2770 \
        /etc/loxya \
        /tmp/loxya \
        /var/loxya;

# - Le code étant figé dans l'image, OPcache n'a pas à revérifier les fichiers PHP.
RUN echo 'opcache.validate_timestamps = 0' >> ${PHP_INI_DIR}/conf.d/custom.ini

# - Copie des sources
COPY --chown=loxya:loxya --from=source . /opt/loxya
RUN set -eux; \
    rm -rf \
        /opt/loxya/data \
        /opt/loxya/src/var/logs \
        /opt/loxya/src/var/cache \
        /opt/loxya/src/var/tmp \
        /opt/loxya/src/App/Config/settings.json; \
    ln -snf /var/loxya/data /opt/loxya/data; \
    ln -snf /tmp/loxya /opt/loxya/src/var/tmp; \
    ln -snf /var/loxya/logs /opt/loxya/src/var/logs; \
    ln -snf /var/loxya/cache /opt/loxya/src/var/cache; \
    ln -snf /etc/loxya/settings.json /opt/loxya/src/App/Config/settings.json;

VOLUME ["/etc/loxya", "/var/loxya"]

COPY --chmod=0750 ./entrypoint.sh /entrypoint.sh
ENTRYPOINT ["/entrypoint.sh"]

# @see https://github.com/Supervisor/supervisor/issues/1683#issuecomment-2931600963
ENV PYTHONWARNINGS="ignore"
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]

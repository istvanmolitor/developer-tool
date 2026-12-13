# project-runner — a projekt-sandbox sidecar image-e.
#
# Ez NEM a developer-tool image-e és NEM egy projekt saját "app" image-e: egy
# önálló, megosztott futtatókörnyezet, amiben csak a `claude` bináris és néhány
# közös fejlesztői eszköz van. Minden projekt sidecarja EBBŐL a kész image-ből
# indul (nincs projekt-indításkori `npm install`), a projekt mappáját /workspace
# alá mountolva. A developer-tool kódja, PHP, composer — SEMMI ilyen nincs benne.
#
# Host-oldalon épül (nem futásidejű, docker.sock-on át indított build):
#   docker compose --profile sandbox build project-runner
# majd a queue worker futásidőben csak NÉVVEL hivatkozik rá (project-runner:latest).

FROM node:24-bookworm

LABEL org.opencontainers.image.title="project-runner"
LABEL org.opencontainers.image.description="Claude Code sandbox sidecar for developer-tool projects"

ENV DEBIAN_FRONTEND=noninteractive
ENV TZ=UTC
ENV LANG=C.UTF-8
# A frissítő kikapcsolva: a beégetett bináris verzióját a build rögzíti, a
# futásidejű önfrissítés elrontaná (ugyanaz az ok, mint a dev-tool image-nél).
ENV DISABLE_AUTOUPDATER=1

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        curl \
        ca-certificates \
        ripgrep \
        jq \
        less \
        nano \
        bash \
        unzip \
        sqlite3 \
        openssh-client \
        # PHP + extensions so agents can scaffold and run PHP/Laravel projects
        # (composer, artisan, Pest, Pint) inside the sandbox. Debian bookworm
        # ships PHP 8.2, which Laravel 11/12 supports.
        php-cli \
        php-mbstring \
        php-xml \
        php-curl \
        php-zip \
        php-sqlite3 \
        php-bcmath \
        php-intl \
        php-gd \
        php-gmp \
    && apt-get -y autoremove \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

# Composer (the PHP dependency manager) — installed from the official installer
# so it is current, not the distro's older package.
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer \
    && composer --version

# Claude Code CLI beégetve — pontosan ugyanaz a install.cjs minta, mint a
# docker/8.5/Dockerfile-ban: a globálisan telepített csomag postinstallja
# (install.cjs) másolja a platform-natív binárist a helyére; a záró
# `claude --version` elbuktatja a buildet, ha mégsem települt.
ARG CLAUDE_CODE_VERSION=2.1.332
RUN npm install -g @anthropic-ai/claude-code@${CLAUDE_CODE_VERSION} \
    && node "$(npm root -g)/@anthropic-ai/claude-code/install.cjs" \
    && claude --version

# A projekt fájljait a host-felhasználó birtokolja; a sidecar ugyanazzal az
# uid/gid-del fusson, hogy a /workspace mount jogosultsági ütközés nélkül
# írható legyen. A node:24 image-ben az 1000-es uid már a `node` user — ha a
# host-user is 1000, nincs új user, csak ráállunk; eltérő uid esetén a compose
# `user:` kulcsával felülírható futásidőben.
ARG RUNNER_UID=1000
ARG RUNNER_GID=1000
RUN ( getent group ${RUNNER_GID} >/dev/null || groupadd -g ${RUNNER_GID} runner ) \
    && ( getent passwd ${RUNNER_UID} >/dev/null || useradd -m -u ${RUNNER_UID} -g ${RUNNER_GID} -s /bin/bash runner )

WORKDIR /workspace
USER ${RUNNER_UID}:${RUNNER_GID}

FROM ubuntu:24.04

ARG DEBIAN_FRONTEND=noninteractive
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates curl gnupg unzip software-properties-common \
    && add-apt-repository ppa:ondrej/php \
    && install -d -m 0755 /etc/apt/keyrings \
    && curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key | gpg --dearmor -o /etc/apt/keyrings/nodesource.gpg \
    && echo "deb [signed-by=/etc/apt/keyrings/nodesource.gpg] https://deb.nodesource.com/node_24.x nodistro main" > /etc/apt/sources.list.d/nodesource.list \
    && curl -fsSL https://www.postgresql.org/media/keys/ACCC4CF8.asc | gpg --dearmor -o /etc/apt/keyrings/postgresql.gpg \
    && echo "deb [signed-by=/etc/apt/keyrings/postgresql.gpg] https://apt.postgresql.org/pub/repos/apt noble-pgdg main" > /etc/apt/sources.list.d/postgresql.list \
    && apt-get update && apt-get install -y --no-install-recommends nodejs postgresql-17 python3 php8.4-cli php8.4-curl php8.4-mbstring php8.4-pgsql php8.4-xml php8.4-zip \
    && curl -fsSL https://getcomposer.org/download/2.8.12/composer.phar -o /usr/local/bin/composer \
    && chmod 0755 /usr/local/bin/composer && rm -rf /var/lib/apt/lists/*

COPY tor2build-tool.py /usr/local/bin/tor2build-tool
COPY tor2build-start.sh /usr/local/bin/tor2build-start
COPY tor2build-versions.sh /usr/local/bin/tor2build-versions
COPY tor2build-network-check.py /usr/local/bin/tor2build-network-check
COPY tor2build-preview.py /usr/local/bin/tor2build-preview
RUN chmod 0555 /usr/local/bin/tor2build-tool /usr/local/bin/tor2build-start /usr/local/bin/tor2build-versions /usr/local/bin/tor2build-network-check /usr/local/bin/tor2build-preview \
    && useradd --create-home --uid 10001 runner \
    && install -d -o runner -g runner /workspace /tmp/tor2build-home
USER runner
WORKDIR /workspace
CMD ["/usr/local/bin/tor2build-start"]

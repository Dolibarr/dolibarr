# Docker file to build a docker env to use to run AI agent in a confined env.

FROM ubuntu:26.04

# The build has no controlling tty: tell debconf to use the noninteractive
# frontend from the start, so it does not try Dialog/Readline and warn on
# every apt-get install. An ARG does not leak into the built image.
ARG DEBIAN_FRONTEND=noninteractive

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
		ansible \
		bash \
		bash-completion \
		ca-certificates \
        cairosvg \
		cmake \
		composer \
        vim \
		wget \
		curl \
        dialog \
		dpkg-dev \
		gh \
		ghostscript \
		git \
		golang-go \
        graphviz \
        gzip \
		hurl \
		iptables \
		jq \
		libglib2.0-bin \
		libportaudio2 \
		liblzma-dev \
		libboost-iostreams-dev libboost-filesystem-dev libboost-date-time-dev \
		libboost-program-options-dev libboost-system-dev \
		memcached \
		mariadb-client \
		mariadb-server \
		nodejs \
		npm \
		openssh-client \
		patch \
		php \
		php-ast \
		php-curl \
		php-mysql \
		php-pgsql \
		php-mbstring \
		php-xml \
		php-gd \
		php-zip \
		php-intl \
		php-soap \
		php-ldap \
		php-imagick \
		php-cli \
		pgloader \
		po-debconf \
		postgresql-client \
		python3 \
		python3-pip \
		rpm \
		rsync \
		shellcheck \
		sox \
		sshpass \
		sudo \
		time \
		unzip \
		w3m \
		wine \
		wl-clipboard \
		xclip \
		zip \
        zstd \
    && rm -rf /var/lib/apt/lists/*

RUN curl -LsSf https://astral.sh/uv/install.sh | UV_INSTALL_DIR=/usr/local/bin sh

# pyperclip lets Vibe copy to the clipboard of the host (through xclip and the
# X server mounted by vibes.sh) instead of relying on the OSC 52 escape
# sequence, that the VTE terminals (GNOME Terminal, Tilix) do not support.
# libglib2.0-bin provides gdbus, used by open-on-host to reach the
# xdg-desktop-portal of the host session. wl-clipboard is the Wayland native
# equivalent of xclip (also used by pyperclip). See README.md.
# The packages downloaded by uv and composer are cached into /root/.cache (wheels, zips),
# duplicating into the image files already installed: the caches are removed into the
# same RUN, so they never enter a layer.
RUN mkdir -p /opt/vibe \
    && uv venv /opt/vibe \
    && uv pip install --python /opt/vibe/bin/python mistral-vibe pyperclip \
    && rm -rf /root/.cache/uv

ENV PATH="/opt/vibe/bin:$PATH"

# Python's webbrowser module (used by Vibe to open the links of the chat) runs
# the BROWSER program with the URL as argument. open-on-host forwards it to the
# xdg-desktop-portal of the host session over the D-Bus session bus, so the
# host opens the URL in its default browser (see open-on-host and README.md).
ENV BROWSER="/usr/local/bin/open-on-host"


# Install RTK - Rust Token Killer
RUN curl -fsSL https://raw.githubusercontent.com/rtk-ai/rtk/master/install.sh | RTK_INSTALL_DIR=/usr/local/bin sh \
    && chmod +x /usr/local/bin/rtk \
    && rtk --version \
    && rtk gain


# Install tx - Transifex CLI, used to push/pull the language files (configuration is the file .tx/config at repository root)
RUN ARCH="$(dpkg --print-architecture)" \
    && curl -fsSL "https://github.com/transifex/cli/releases/latest/download/tx-linux-${ARCH}.tar.gz" | tar xz -C /usr/local/bin tx \
    && chmod 755 /usr/local/bin/tx \
    && tx --version



RUN mkdir -p /opt/php-tools \
	&& composer require \
    --working-dir=/opt/php-tools \
	phpunit/phpunit ^9 \
    phan/phan \
    phpstan/phpstan:^2.2 \
	squizlabs/php_codesniffer \
    --ignore-platform-reqs \
	&& ln -s /opt/php-tools/vendor/bin/phpunit /usr/local/bin/phpunit \
	&& ln -s /opt/php-tools/vendor/bin/phan /usr/local/bin/phan \
	&& ln -s /opt/php-tools/vendor/bin/phpstan /usr/local/bin/phpstan \
	&& ln -s /opt/php-tools/vendor/bin/phpcs /usr/local/bin/phpcs \
	&& ln -s /opt/php-tools/vendor/bin/phpcbf /usr/local/bin/phpcbf \
	&& rm -rf /root/.cache/composer


# Install pre-commit - tool to manage git hooks (see https://pre-commit.com and dev/setup/pre-commit/README.md)
# Hooks configuration for Dolibarr is the file .pre-commit-config.yaml at repository root.
# Also installed into the system python: the git hooks generated on the host by "pre-commit install"
# run "/usr/bin/python3 -m pre_commit", which requires the module in the system python.
RUN uv venv /opt/pre-commit \
    && uv pip install --python /opt/pre-commit/bin/python pre-commit \
    && ln -s /opt/pre-commit/bin/pre-commit /usr/local/bin/pre-commit \
    && pre-commit --version \
    && uv pip install --system --break-system-packages pre-commit \
    && /usr/bin/python3 -m pre_commit --version \
    && rm -rf /root/.cache/uv


# Install Playwright (Python) and Chromium, to test the pages of Dolibarr in a browser (screenshots, javascript errors).
# The browsers go into /opt/pw-browsers (PLAYWRIGHT_BROWSERS_PATH), readable by the user created by the entrypoint.
# The libraries of Chromium are listed here so the build does not depend on the distributions known by
# "playwright install --with-deps". Only the headless shell is installed: the pages are tested headless and the
# container has no display for a headful browser. /usr/local/bin/chromium points to the headless shell binary,
# for the tools needing a Chrome binary (headless only).
ENV PLAYWRIGHT_BROWSERS_PATH=/opt/pw-browsers

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libasound2t64 \
        libatk-bridge2.0-0t64 \
        libatk1.0-0t64 \
        libatspi2.0-0t64 \
        libdrm2 \
        libgbm1 \
        libnspr4 \
        libnss3 \
        libxcomposite1 \
        libxdamage1 \
        libxfixes3 \
        libxi6 \
        libxkbcommon0 \
        libxrandr2 \
        libxres1 \
    && rm -rf /var/lib/apt/lists/* \
    && uv pip install --system --break-system-packages playwright \
    && /usr/bin/python3 -m playwright install chromium --only-shell \
    && chmod -R a+rX /opt/pw-browsers \
    && ln -s "$(ls /opt/pw-browsers/chromium_headless_shell-*/chrome-headless-shell-linux*/chrome-headless-shell | head -n 1)" /usr/local/bin/chromium \
    && ! ldd /usr/local/bin/chromium | grep "not found" \
    && /usr/bin/python3 -c 'from playwright.sync_api import sync_playwright; p = sync_playwright().start(); b = p.chromium.launch(); print("Chromium", b.version); b.close(); p.stop()' \
    && rm -rf /root/.cache/uv /root/.cache/ms-playwright


# Cache of the pre-commit hooks environments. It is not preloaded into the image (the image must not depend on the
# .pre-commit-config.yaml of a repository): vibes.sh mounts there a directory of the host, so each hook revision is
# downloaded once and kept for all the containers and repositories (see README.md).
# PRE_COMMIT_HOME must be a stable path: the environments contain absolute paths and are not relocatable.
ENV PRE_COMMIT_HOME=/var/cache/pre-commit

RUN mkdir -p /var/cache/pre-commit \
    && chmod 1777 /var/cache/pre-commit


# Guarantee that no email can be delivered from inside the container (see README.md):
# no MTA (sendmail/postfix/exim/...) is installed. The binary /usr/sbin/sendmail is a stub
# that stores the emails it receives into /var/mail/outbox instead of delivering them, so
# the code and the tests that send emails (the Dolibarr send mode "PHP mail function") run
# without error but no email ever leaves the container.
# Do not use a heredoc into a RUN: the classic builder (used when docker buildx is not
# installed) silently ignores its content, so the files are copied from the build context.
COPY sendmail-stub /usr/sbin/sendmail

RUN chmod 755 /usr/sbin/sendmail \
    && mkdir -p /var/mail/outbox \
    && chmod 1777 /var/mail/outbox \
    && for dir in /etc/php/*/cli/conf.d /etc/php/*/apache2/conf.d /etc/php/*/fpm/conf.d; do \
        if [ -d "$dir" ]; then \
            printf '%s\n' \
                '; Emails sent with mail() are stored by the sendmail stub into /var/mail/outbox, never delivered (see dev/build/docker-vibe/README.md)' \
                'sendmail_path = /usr/sbin/sendmail -t -i' \
                > "$dir/99-sendmail-stub.ini"; \
        fi; \
    done \
    && test ! -e /usr/lib/sendmail \
    && grep -q "X-SendmailStub-Args" /usr/sbin/sendmail \
    && echo "Subject: build test of the docker-vibe image" | /usr/sbin/sendmail -t \
    && php -r 'if (!mail("buildtest@localhost", "Build test", "Body of the build test")) { fwrite(STDERR, "mail() failed.\n"); exit(1); }' \
    && test "$(ls -1 /var/mail/outbox | wc -l)" -eq 2 \
    && rm -f /var/mail/outbox/*.eml


# Prompt (no heredoc into a RUN, see the sendmail stub above)
COPY bashrc-prompt /tmp/bashrc-prompt
RUN cat /tmp/bashrc-prompt >> /etc/bash.bashrc \
    && rm -f /tmp/bashrc-prompt \
    && grep -q "git_branch()" /etc/bash.bashrc

WORKDIR /workspace

# Add the launcher
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
# Add the URL opener used by the BROWSER environment variable (see above)
COPY open-on-host /usr/local/bin/open-on-host
# Add the xdg-open shim: the Rust TUI of Vibe (vibe-rs) opens the links of the
# chat with xdg-open, ignoring the BROWSER variable (only the Python parts of
# Vibe honor it), and xdg-utils is not installed into the image. The shim
# forwards to open-on-host, so a click on a link opens it on the host.
COPY xdg-open-shim /usr/local/bin/xdg-open
# Add the tool used by the launcher to block the outbound SMTP ports on the network stack
# shared with the VM (see docker-entrypoint.sh and README.md)
COPY smtpblock.sh /usr/local/bin/smtpblock.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh /usr/local/bin/open-on-host /usr/local/bin/xdg-open /usr/local/bin/smtpblock.sh
ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]

#!/bin/bash
# desktop-entrypoint.sh

USER_ID="${HOST_UID:-1000}"
GROUP_ID="${HOST_GID:-1000}"
USER_NAME="${HOST_USER:-developer}"
GROUP_NAME="${HOST_GROUP:-developer}"

# Block the outbound SMTP ports (25, 465, 587) from the container.
# The container uses --network=host, so the block is installed on the network stack shared
# with the VM (it requires the capability NET_ADMIN, added by vibes.sh).
# It guarantees that no email can be sent from the container (see dev/build/docker-vibe/README.md).
# When the unified cgroup v2 hierarchy is mounted, the block is scoped to the cgroup of the
# container (see smtpblock.sh), so the other processes of the VM (an MTA running on a
# production server for example) can still connect to these ports. The cgroup path must be
# the one seen from the host: vibes.sh starts the container with --cgroupns=host for that,
# otherwise the path read here is relative to the cgroup namespace of the container.
# Set the environment variable DOCKER_ALLOW_SMTP=1 to start a container without this protection.
if [ "${DOCKER_ALLOW_SMTP:-}" != "1" ]; then
    # Unified cgroup v2 hierarchy mounted ? (the paths of the scoped block are resolved
    # by the kernel into that hierarchy only, otherwise the block can not be scoped)
    SMTPBLOCK_CGROUP2=$(stat -fc %T /sys/fs/cgroup 2>/dev/null)
    SMTPBLOCK_CGROUP=""
    if [ "$SMTPBLOCK_CGROUP2" = "cgroup2fs" ]; then
        # cgroup of the container into the unified hierarchy, as seen by the kernel
        SMTPBLOCK_CGROUP=$(grep '^0::' /proc/self/cgroup 2>/dev/null | cut -d: -f3)
    fi

    if [ -n "$SMTPBLOCK_CGROUP" ] && [ "$SMTPBLOCK_CGROUP" != "/" ]; then
        echo "Block the outbound SMTP ports for the cgroup $SMTPBLOCK_CGROUP"
        if ! /usr/local/bin/smtpblock.sh --cgroup "$SMTPBLOCK_CGROUP"; then
            echo "ERROR: Failed to block the outbound SMTP ports 25, 465 and 587 of the container."
            echo "The container is stopped to guarantee that no email can be sent from it."
            echo "Run the container with the capability NET_ADMIN (--cap-add=NET_ADMIN),"
            echo "or set DOCKER_ALLOW_SMTP=1 to run it without the outbound SMTP ports block."
            exit 1
        fi
    elif [ "$SMTPBLOCK_CGROUP2" = "cgroup2fs" ]; then
        # Unified hierarchy mounted but the cgroup is not seen as from the host: the container
        # was not started with --cgroupns=host. Refuse to start rather than blocking the
        # SMTP ports of the whole machine.
        echo "ERROR: The cgroup of the container ($SMTPBLOCK_CGROUP) is not the one seen by the kernel."
        echo "The container must be started with --cgroupns=host (done by vibes.sh) so the SMTP block"
        echo "can be scoped to the only container, or with DOCKER_ALLOW_SMTP=1 to run without it."
        exit 1
    else
        # No unified cgroup v2 hierarchy (cgroup v1 on the VM, old distribution): the block
        # can not be scoped to the container, it is installed on the whole machine like before.
        if ! /usr/local/bin/smtpblock.sh; then
            echo "ERROR: Failed to block the outbound SMTP ports 25, 465 and 587."
            echo "The container is stopped to guarantee that no email can be sent from it."
            echo "Run the container with the capability NET_ADMIN (--cap-add=NET_ADMIN),"
            echo "or set DOCKER_ALLOW_SMTP=1 to run it without the outbound SMTP ports block."
            exit 1
        fi
    fi
fi

# Create group
EXISTING_GROUP=$(getent group "$GROUP_ID" | cut -d: -f1)

if [ -n "$EXISTING_GROUP" ]; then
    echo "GID $GROUP_ID already belongs to $EXISTING_GROUP"

    if [ "$EXISTING_GROUP" != "$GROUP_NAME" ]; then
        echo Changing groupname for "$EXISTING_GROUP" to "$GROUP_NAME"
        groupmod \
            --new-name "$GROUP_NAME" \
            "$EXISTING_GROUP"
    fi
else
    echo "Creating group $GROUP_NAME with GID $GROUP_ID"

    groupadd \
        --gid "$GROUP_ID" \
        "$GROUP_NAME"

    EXISTING_GROUP="$GROUP_NAME"
fi


# Create user
EXISTING_USER=$(getent passwd "$USER_ID" | cut -d: -f1)

if [ -n "$EXISTING_USER" ]; then
    echo "UID $USER_ID already belongs to $EXISTING_USER"

    if [ "$EXISTING_USER" != "$USER_NAME" ]; then
        echo Changing username for "$EXISTING_USER" to "$USER_NAME"
        usermod \
            --login "$USER_NAME" \
            --home "/home/$USER_NAME" \
            --move-home \
            "$EXISTING_USER"
    fi
else
    echo "Creating user $USER_NAME with UID $USER_ID"

    useradd \
        --uid "$USER_ID" \
        --gid "$GROUP_ID" \
        --create-home \
        --shell /bin/bash \
        "$USER_NAME"
fi

# The home directory of the user is created by docker itself (as root) to
# receive the volume mounts of vibes.sh, so it stays owned by root and the
# user can not write into it. Give it to the user so the tools can create
# their files into it (rtk: ~/.config/rtk, git: ~/.config/git, ...).
chown "$USER_NAME:$GROUP_NAME" "/home/$USER_NAME"

# Add the user to the group owning the Apache logs of the host (mounted by vibes.sh),
# so they can be read. The group is created when the GID does not exist into the image.
if [ -n "${HOST_APACHE_LOG_GID:-}" ] && [ "$HOST_APACHE_LOG_GID" != "0" ]; then
    LOG_GROUP=$(getent group "$HOST_APACHE_LOG_GID" | cut -d: -f1)
    if [ -z "$LOG_GROUP" ]; then
        LOG_GROUP="hostapachelog"
        groupadd --gid "$HOST_APACHE_LOG_GID" "$LOG_GROUP"
    fi
    usermod --append --groups "$LOG_GROUP" "$USER_NAME"
fi
# Same for the groups owning the mail logs of the host (mounted by vibes.sh), given as a list of GIDs.
for LOG_GID in ${HOST_MAIL_LOG_GIDS:-}; do
    if [ "$LOG_GID" != "0" ]; then
        LOG_GROUP=$(getent group "$LOG_GID" | cut -d: -f1)
        if [ -z "$LOG_GROUP" ]; then
            LOG_GROUP="hostmaillog$LOG_GID"
            groupadd --gid "$LOG_GID" "$LOG_GROUP"
        fi
        usermod --append --groups "$LOG_GROUP" "$USER_NAME"
    fi
done


# Allow the user to become root inside the container with a passwordless sudo
# (the account is created without a password, so a sudo asking for one would never work).
#echo "$USER_NAME ALL=(ALL) NOPASSWD:ALL" > "/etc/sudoers.d/$USER_NAME"
#chmod 440 "/etc/sudoers.d/$USER_NAME"


echo "Running as $USER_NAME ($USER_ID:$GROUP_ID)"

WORKDIR="$(pwd)"

if [ -n "$WORKDIR" ] && [ ! -L "$WORKDIR" ]; then
	echo "Create link /dolibarr"
	ln -fs "$WORKDIR" /dolibarr 2>/dev/null
fi
if [ -n "$WORKDIR" ] && [ ! -L "$WORKDIR/.vibeignore" ]; then
	echo "Create link $WORKDIR/.vibeignore"
	ln -fs .agentsignore .vibeignore 2>/dev/null
fi
if [ -n "$WORKDIR" ] && [ ! -L "$WORKDIR/.vibe" ]; then
	echo "Create link $WORKDIR/.vibe"
	ln -fs .agents .vibe 2>/dev/null
fi
if [ -n "$WORKDIR" ] && [ ! -L "$WORKDIR/AGENTS.md" ]; then
	echo "Create link $WORKDIR/AGENTS.md"
	ln -fs .agents/AGENTS.md AGENTS.md 2>/dev/null
fi


# Create .cache directory
mkdir -p "/home/$USER_NAME/.cache"
chmod 700 "/home/$USER_NAME/.cache"
chown -R "$USER_NAME:$USER_NAME" "/home/$USER_NAME/.cache"

export XDG_CACHE_HOME="/home/$USER_NAME/.cache"

# Expose the host graphical session (mounted by vibes.sh) to the vibe user.
# XDG_RUNTIME_DIR contains the sockets of the host session: the D-Bus session
# bus (used by open-on-host to open links in the browser of the host through
# the xdg-desktop-portal) and the Wayland socket (used to reach the clipboard).
# See README.md.
if [ -d "/run/user/$USER_ID" ]; then
    if [ -z "${XDG_RUNTIME_DIR:-}" ]; then
        export XDG_RUNTIME_DIR="/run/user/$USER_ID"
    fi
    if [ -S "/run/user/$USER_ID/bus" ]; then
        export DBUS_SESSION_BUS_ADDRESS="unix:path=/run/user/$USER_ID/bus"
    fi
fi

install -d -m 700 -o "$USER_NAME" -g "$USER_NAME" "/home/$USER_NAME/.ssh"

# When the ~/.ssh directory of the host is not mounted by vibes.sh (--show-secrets), generate
# a minimal known_hosts with the keys of github.com so git over SSH works. When it is mounted,
# it is kept as is: it is shared with the host, it must not be overwritten.
if [ ! -f "/home/$USER_NAME/.ssh/known_hosts" ]; then
    # shellcheck disable=SC2016  # $HOME must expand in the su subshell, not here
    su -s /bin/sh "$USER_NAME" -c \
        'ssh-keyscan -t ed25519,rsa github.com > "$HOME/.ssh/known_hosts" 2>/dev/null'

    chmod 644 "/home/$USER_NAME/.ssh/known_hosts"
fi


# --yolo is the default mode. Use --no-yolo to disable it.
VIBE_OPTIONS="--yolo"
KEEP_CONTAINER=0

for arg in "$@"; do
    case "$arg" in
        --yolo)
            VIBE_OPTIONS="--yolo"
            ;;
        --no-yolo)
            VIBE_OPTIONS=""
            ;;
        --no-exit)
            KEEP_CONTAINER=1
            ;;
    esac
done

echo "VIBE_OPTIONS=$VIBE_OPTIONS"

# Use the agent agent-power only when its file exists into the project (.vibe/agents) or the user (~/.vibe/agents)
# directory, otherwise vibe fails to start: it is then launched with its default agent.
USER_HOME=$(getent passwd "$USER_NAME" | cut -d: -f6)
VIBE_AGENT_OPTIONS=""
if [ -f "$WORKDIR/.vibe/agents/agent-power.toml" ] || [ -f "$USER_HOME/.vibe/agents/agent-power.toml" ]; then
    VIBE_AGENT_OPTIONS="--agent agent-power"
else
    echo "No agent-power.toml found into $WORKDIR/.vibe/agents nor $USER_HOME/.vibe/agents, vibe is launched with its default agent."
fi

echo "VIBE_AGENT_OPTIONS=$VIBE_AGENT_OPTIONS"

# Execute order. Once vibe has ended, stay into the container only when --no-exit was provided.
if [ "$KEEP_CONTAINER" = "1" ]; then
    exec runuser -u "$USER_NAME" -- "bash" --rcfile /etc/bash.bashrc -i -c 'vibe '"$VIBE_AGENT_OPTIONS $VIBE_OPTIONS"'; exec bash'
else
    exec runuser -u "$USER_NAME" -- "bash" --rcfile /etc/bash.bashrc -i -c 'vibe '"$VIBE_AGENT_OPTIONS $VIBE_OPTIONS"
fi

# How to run an IA Agent into a container.

## Windows users

Use `vibes.ps1`, the Windows equivalent of `vibes.sh`. Otherwise skip this section.

1. Install **Docker Desktop** (Linux containers) from https://www.docker.com/products/docker-desktop/ if not already installed. The script starts it when it is not running.
2. From PowerShell, at the root of your project:
````
powershell -ExecutionPolicy Bypass -File dev\build\docker-vibe\vibes.ps1
````

The first launch builds the image and takes some time. The configuration of Vibe (including the `.env` file with
your API keys, see below) is kept into `%USERPROFILE%\.vibe-docker`, mounted as `~/.vibe` into the container.

The options `--no-yolo`, `--no-exit`, `--no-cache`, `--clean-images` and `--help` are available. The rest of this
file describes `vibes.sh`.

Differences with Linux:
- To reach a service of Windows (MySQL or Apache of WAMP) from the container, use the host `host.docker.internal`
  instead of `localhost`. The service must accept this connection (MySQL user rights, Apache access rules, firewall).
- `gh` is optional: when it is installed and logged in on Windows, its token is passed to the container.
- The documents produced by the agent are into `%USERPROFILE%\agents_documents`.
- If the container stops with `Failed to block the outbound SMTP ports`, you can set `$env:DOCKER_ALLOW_SMTP=1`
  before the launch. Emails can then really be sent from the container (by default, the block is there precisely to
  prevent the agent from sending real emails from inside the container).
- When running from a module repository, set `$env:DOLIBARR_SOURCES_DIR` to the full path of the Dolibarr core
  sources if they are not named `dolibarr_dev` or `dolibarr` next to the current directory (see above).

### Create an alias for the launch command

Add a function to your PowerShell profile (`$PROFILE`; the file is created if it does not exist, edit it with `notepad $PROFILE`):
````
function vibes { & '.\dev\build\docker-vibe\vibes.ps1' @args }
````
Once saved into `$PROFILE`, the function persists across restarts: it is loaded automatically by every new PowerShell
session. It is lost only if it was typed directly into a console instead of being saved into the profile file.
Open a new PowerShell window: running `vibes` from the root of the project now launches `vibes.ps1`, with the
arguments passed through (`vibes --no-yolo`, `vibes --no-cache`, ...), the same way the alias
`alias vibes='dev/build/docker-vibe/vibes.sh'` works on Linux (see above).

## Prepare AI api key
With the payment mode of Mistral, the credential is stored into the OS system and not into the .vibe/.env directory so is not available into another docker container.
So you must first get it from your OS system keystore with:
````
secret-tool search --all xdg:schema org.freedesktop.Secret.Generic
````
And then copy the value in entry "secret" for section "MISTRAL_API_KEY" into the .vibe/.env file
````
MISTRAL_API_KEY='<your_api_key>'
````
and/or for Eurouter 

````
EUROUTER_API_KEY='<your_api_key>'
````

So now when running the container, the .vibe/.env file has your paid key that will be used to set the local variable MISTRAL_API_KEY.

## You can add an alias into your /etc/bash.bashrc or ~/.bashrc the line
````
alias vibes='dev/build/docker-vibe/vibes.sh'
````
 
## Prepare GitHub token key

````
gh auth login -h github.com -p https -w 
(or for a branch maintener: gh auth login -h github.com -p https -w -s workflow)
gh auth status
````

When vibes.sh is launched by another unix user than the one logged in to gh (root for example,
which has no gh token), add `--unix-user <unix_user>` to share the gh token of this user instead.
By default, when vibes.sh is launched by root and root has no gh token, the token of the user who
ran sudo (SUDO_USER) is used.

## Run vibe into a container
````
alias vibes='dev/build/docker-vibe/vibes.sh'
or
dev/build/docker-vibe/vibes.sh
````


This script will build the docker image, and then run it with the current directory mounted into the container and launch vibe.

### Running from a module repository (not the Dolibarr core)

When the current directory is not the Dolibarr core sources (the first line of its `README.md` file is not
`# DOLIBARR ERP & CRM`), the Dolibarr core sources are also mounted into the container, at the same path as on
the host, so they are available for development and tests. By default, `vibes.sh` looks for a sibling
directory named `dolibarr_dev` or `dolibarr` (in this order of preference) next to the current directory.

If your Dolibarr core sources are not named `dolibarr_dev` or `dolibarr`, or are not next to the current
directory, set `DOLIBARR_SOURCES_DIR` to their full path instead:
````
DOLIBARR_SOURCES_DIR=/path/to/your/dolibarr/sources vibes.sh
````
On Windows (PowerShell), with `vibes.ps1`:
````
$env:DOLIBARR_SOURCES_DIR = 'C:\wamp64\www\erp\develop'
dev\build\docker-vibe\vibes.ps1
````

Vibe is launched with the option `--yolo` by default. If you want to run vibe without this option, you can run
````
vibes --no-yolo
````

When you exit vibe (for example with CTRL+C), the container is stopped too, so you return immediately to your host.
If you want to stay into the container with a bash shell after vibe has ended, you can run
````
vibes --no-exit
````

Each time the image is rebuilt with changes, the previous image is kept untagged and fills the disk. To list the images generated by `vibes.sh` and remove the obsolete ones (without building nor running the container), you can run
````
vibes --clean-images
````
To only list these images (the current one, with its status against the build context, and the obsolete ones) and the containers using them, without removing anything, run `vibes --list-images`.

### Build (or rebuild) image of the container.
`vibes.sh` builds the image only when the files used by the Dockerfile (the directory `dev/build/docker-vibe` without `vibes.sh` and `README.md`) have changed since the last build (a hash of the build context is stored as a label of the image). Otherwise the last image built is used as is, whatever the directory `vibes.sh` is launched from: after a rebuild with `vibes --no-cache` from one repository, the containers launched later from the other repositories use this new image.

The build context does not contain any file of the repository (not even its `.pre-commit-config.yaml`, see the pre-commit section), so the image is the same for all the repositories. To build manually, from the root of this repository:
````
tar -cf - --sort=name --mtime=@0 --owner=0 --group=0 --numeric-owner --exclude=./vibes.sh --exclude=./README.md -C dev/build/docker-vibe . | sudo docker build -t docker-vibe --label org.dolibarr.docker-vibe=1 --no-cache -
````
An image built manually has no hash label, so the next `vibes.sh` builds it again (from the docker build cache).

### Run image
GIT_DIR=`basename $PWD` sudo docker run --rm -it -e HOST_UID="$(id -u)" -e HOST_GID="$(id -g)" -e HOST_USER="$(id -un)" --network=host --cap-add=NET_ADMIN -v "$HOME/git/test:/test" -v "$HOME/.vibe:/home/$(id -un)/.vibe" -v "$HOME/.cache/docker-vibe/pre-commit:/var/cache/pre-commit" --mount type=bind,src="$HOME/git/$GIT_DIR",dst=/$GIT_DIR -w /$GIT_DIR dockervibe bash

## Clipboard and links work with the desktop of the host

Two features of Vibe need to reach the desktop of the host, and a container cannot do it alone. The image and `vibes.sh` provide what is needed:

- **Copy to clipboard**: Vibe copies first through `pyperclip` (installed into the image), that uses `xclip` (installed into the image) to talk to the X server of the host, reached through the socket `/tmp/.X11-unix` mounted by `vibes.sh`. When this native copy works, Vibe verifies it by reading the clipboard back (the message "Selection copied to clipboard" without a hint is then displayed). `wl-clipboard` is also installed for the Wayland native equivalent (`wl-copy`, `wl-paste`).
- **Open links**: two paths are involved, because the parts of Vibe written in Python and its Rust TUI (`vibe-rs`) do not open the links the same way. The Python parts call the program declared in the `BROWSER` environment variable of the image: `open-on-host`. The Rust TUI ignores `BROWSER` and runs `xdg-open` instead, so the image installs the shim `xdg-open-shim` as `/usr/local/bin/xdg-open`, that forwards to `open-on-host`. `open-on-host` forwards the URL to the xdg-desktop-portal of the host session over the D-Bus session bus (socket into `XDG_RUNTIME_DIR`, mounted by `vibes.sh`), and the host opens the URL in its default browser. The container itself contains no browser. Without the shim, a click on a link of the chat does nothing: `xdg-open` does not exist inside the container and the TUI swallows the error.

It works out of the box when the container is started with `vibes.sh` from a terminal of the graphical session of the host (GNOME on Wayland or X11): `vibes.sh` passes the environment (`DISPLAY`, `WAYLAND_DISPLAY`, `XDG_SESSION_TYPE`, `XDG_RUNTIME_DIR`, `XAUTHORITY`) and mounts the host sockets (`/tmp/.X11-unix`, `XDG_RUNTIME_DIR`). Outside a graphical session (SSH, console), nothing is added and Vibe falls back to its own mechanisms: the OSC 52 escape sequence for the clipboard, that the terminals based on VTE (GNOME Terminal, Tilix) do not support, and the selection of the terminal itself (hold Shift while selecting, paste with the mouse wheel).

Security note: mounting `XDG_RUNTIME_DIR` gives the container an access to the session bus of the host, so to the same services as the applications of your session. It is consistent with the rest of this setup (the container already runs with `--network=host` and your repository mounted), but keep it in mind.

If the clipboard still does not work:
- Check that `DISPLAY` is set on the host (`echo $DISPLAY`). On a Wayland session, GNOME runs XWayland, so `DISPLAY` is normally defined and `xclip` works through it.
- If the copy fails with an authorization error, allow your own user to connect to the X server from the container with `xhost +si:localuser:$(id -un)` on the host (the connections from the container come with your UID).
- The links can also be opened with Shift+clic: it is then the terminal itself that opens them (OSC 8 hyperlinks), which bypasses the container.

## Voice features (microphone capture and speech playback) work in the container

The voice features of Vibe (see `/voice`) capture the microphone and play the synthesized speech through the Python library `sounddevice`, that needs the PortAudio library (`libportaudio2`, installed into the image) and an audio server to talk to. The container has no sound card, so `vibes.sh` passes it the audio server of the host session, like it does for the graphical session:
- the socket `XDG_RUNTIME_DIR/pulse/native` of the host is already reachable through the mount of `XDG_RUNTIME_DIR` (see the clipboard section above),
- the environment variable `PULSE_SERVER` points `sounddevice`/PortAudio at that socket,
- the PulseAudio cookie of the host (`~/.config/pulse`) is mounted read-only at the same path, so the server accepts the connections coming from the container.

It works out of the box when the container is started with `vibes.sh` from a terminal of the graphical session of the host, with PipeWire (the default of Ubuntu, that provides the same socket as PulseAudio) or PulseAudio. Outside a session with an audio server, nothing is added and Vibe disables its voice features: the warning `sounddevice unavailable, voice disabled` then appears into `~/.vibe/logs/vibe.log` after the container start.

If the voice is still disabled into the container with that warning:
- Check that the socket exists on the host: `ls $XDG_RUNTIME_DIR/pulse/native`.
- Check that `PULSE_SERVER` is set into the container: `echo $PULSE_SERVER`.
- The audio server of the host may have to be authorized to record from the microphone (the recording indicator of GNOME shows it).

## pre-commit
The tool `pre-commit` is installed into the image (see https://pre-commit.com).
Hooks for the Dolibarr repository are defined into the file `.pre-commit-config.yaml` at the repository root.
To activate the hooks on your commits, run into the container, once:
````
pre-commit install
````

The hooks environments are not preloaded into the image: each repository has its own `.pre-commit-config.yaml` (with its own revisions of the hooks), and the image must stay the same for all the repositories.
They are stored into the directory `/var/cache/pre-commit` of the container (declared with `PRE_COMMIT_HOME` in the Dockerfile), which is a directory of the host mounted by `vibes.sh`:
`~/.cache/docker-vibe/pre-commit` (`~/.cache/docker-claude/pre-commit` for `claudes.sh`, the environments are not shared between the two images).
So the hooks of a revision are downloaded only once, at their first use, then reused by all the next containers, whatever the repository.
This cache grows with the old revisions of the hooks: to clean it, run `pre-commit gc` into the container (removes the unused revisions) or remove the directory from the host.

## JDK, Android SDK and Gradle cache

On Linux, `vibes.sh` shares the host JDK and Android SDK with the container when they are available. `JAVA_HOME` is used when set, otherwise the JDK is detected from `javac`, then `/usr/lib/jvm/default-java`, then `~/Android` (`~/Android/android-studio/jbr` first, then the other `~/Android/*` directories containing a JDK, the highest version first). The SDK path comes from `ANDROID_SDK_ROOT`, then `ANDROID_HOME`, then `$HOME/Android/Sdk`.
These directories are mounted read-only at the same absolute path and the variables are propagated into the container. `PATH` includes the JDK `bin`, SDK `platform-tools` and `cmdline-tools/latest/bin` directories. A warning is displayed and the container starts without them when they are not found.
The Gradle cache is persistent and shared between containers and repositories: `~/.cache/docker-vibe/gradle` on the host is mounted as `~/.gradle` into the container. These launcher changes do not require an image rebuild.
For Android projects, `local.properties` must use the same SDK path (`sdk.dir=...`) or be absent so `ANDROID_SDK_ROOT` is used. Install the required SDK packages on the host: the read-only mount does not allow `sdkmanager` to install them from the container. This setup is provided by `vibes.sh`, not by `vibes.ps1`.

## Playwright and Chromium

Playwright for Python and Chromium are installed into the image, to test the pages of Dolibarr in a browser (screenshots, javascript errors).
The browsers are into `/opt/pw-browsers` (`PLAYWRIGHT_BROWSERS_PATH`) and the headless shell is also available at `/usr/local/bin/chromium` (only the headless shell is installed: the pages are tested headless, the container has no display for a headful browser).
Playwright is installed into the system python: run the scripts with `/usr/bin/python3`, because `python3` is the python of the Vibe venv (`/opt/vibe/bin` is first into the `PATH`).

## Transifex CLI

The Transifex client `tx` is installed into the image (see https://github.com/transifex/cli).
The project configuration is the file `.tx/config` at the repository root.
When the file `~/.transifexrc` exists on the host, `vibes.sh` mounts it read-only at the same path into the container, so `tx` uses the API token of the host.
Otherwise, provide the token with the environment variable `TX_TOKEN` (for example `export TX_TOKEN=...` into the container).

## Documents produced by the agent

`vibes.sh` creates the directory `/tmp/agents_documents` on the host and mounts it at the same path into the container, so the documents produced by the agent
for the user (reports, slides, graphs, exports, test artifacts, ...) are shared with the host without touching the git working directory of the project.
The directory is shared between the host and all the AI agent containers running on it: each agent should write into a subdirectory named after itself (for example `/tmp/agents_documents/vibe/`).
The instruction to write its documents there is given to the agent into `~/.vibe/AGENTS.md` of the host (the whole `~/.vibe` is mounted into the container).
Beware: `/tmp` is purged at reboot: the documents must be taken out of the host directory before a reboot of the host.

## Apache logs of the host

When the directory `/var/log/apache2` exists on the host, `vibes.sh` mounts it read-only at the same path into the container, so the agent can read the Apache logs (for example `tail /var/log/apache2/error.log`).
The directory is owned by the group `adm` on Debian/Ubuntu and is not readable by others: the user of the container is added to the group with the same GID by `docker-entrypoint.sh`.

## Mail logs of the host

The files `/var/log/mail.log`, `/var/log/phpmail.log` and `/var/log/phpsendmail.log` are each mounted read-only at the same path into the container when they exist on the host (for example `tail /var/log/mail.log`).
The user of the container is added by `docker-entrypoint.sh` to the groups owning these files (except `root`), so they can be read.
A bind mount follows the file and not its name: after a rotation of the log on the host (logrotate), the container keeps showing the old file until it is restarted.

## No email can be delivered

No MTA is installed into the image (no postfix, no exim, no sendmail daemon, ...). The binary `/usr/sbin/sendmail` is a stub that stores the emails it receives into the directory `/var/mail/outbox/` instead of delivering them:
- Emails sent with the PHP function `mail()` (the Dolibarr send mode "PHP mail function") succeed from the point of view of the code, but are only stored: inspect them with `ls /var/mail/outbox/`.
- The build fails if a package installs a real MTA (it checks that `/usr/sbin/sendmail` is still the stub).

Known limits (this is a protection against accidental emails, not a security sandbox):
- Only the sendmail path is intercepted into the image itself. The Dolibarr send modes "SMTP socket" and "SwiftMailer" (see `htdocs/core/class/smtps.class.php`) use the network: they are closed by the block of the outbound SMTP ports of the VM, installed at each container start (see next section).
- The emails sent through HTTP APIs (SendGrid, Mailjet, ...) on the port 443 are not concerned: they are indistinguishable from any other HTTPS call.

### Block the outbound SMTP ports of the container

The containers are run with `--network=host` (and `--cgroupns=host`), so their network connections are the ones of the machine that runs them: the image can not block them itself, it must be done at the level of the machine with iptables. The script `smtpblock.sh` does it. It is installed into the image (`/usr/local/bin/smtpblock.sh`) and called by `docker-entrypoint.sh` at the start of each container, so the protection is always active and nothing has to be remembered:

````
sudo dev/build/docker-vibe/smtpblock.sh                        Install the block (also done automatically at each container start)
sudo dev/build/docker-vibe/smtpblock.sh --status               Show the state
sudo dev/build/docker-vibe/smtpblock.sh --remove               Remove the block
````

The script rejects the connections to the ports 25, 465 and 587 (IPv4 and IPv6), inserted at the top of the OUTPUT chain so they take precedence over any existing ACCEPT rule. The connections fail immediately (REJECT) instead of hanging.

On a machine with the unified cgroup v2 hierarchy (the default on the current distributions, Ubuntu 21.10+), the block installed at the container start is **scoped to the only container** (`--cgroup`, with the cgroup path seen from the host thanks to `--cgroupns=host`): the other processes of the machine can still connect to these ports. Without the unified hierarchy (cgroup v1 on the VM), the block used at the start is the one of the whole machine, and the same is then true when the script is run by hand without `--cgroup`.

Requirements and notes:
- The container must be run with the capability `--cap-add=NET_ADMIN` (done by `vibes.sh`), otherwise the block can not be installed and the container refuses to start. To start a container that is allowed to send emails (for example to test the SMTP features of Dolibarr), run it with `DOCKER_ALLOW_SMTP=1 vibes` (the variable is passed to the container by `vibes.sh`).
- The container must be run with `--cgroupns=host` (done by `vibes.sh`) so the scoped block can identify its cgroup, otherwise it refuses to start (there is no safe way to scope the block when the cgroup of the container is not seen from inside as the kernel sees it).
- The rules are not persistent: they are lost at the next reboot of the VM (and the scoped one reinstalled at the next container start). A scoped rule left behind by a stopped container does not match anything anymore (its cgroup no longer exists), it can be cleaned with `--remove`. To have a block of the whole machine permanent, save it with `iptables-persistent` (`sudo apt-get install iptables-persistent` then `sudo netfilter-persistent save`).
- On cgroup v1, the block applies to all the processes of the machine, not only to the containers (this is one of the paths to close).

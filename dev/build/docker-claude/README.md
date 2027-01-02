# How to run Claude Code into a container.

This is the equivalent of `dev/build/docker-vibe` (Mistral Vibe) for Claude Code.
The image provides the same tools (PHP, phpunit, phpstan, phan, phpcs, hurl, gh, tx, pre-commit, rtk, mariadb client, ...),
including Playwright for Python and Chromium (browsers into `/opt/pw-browsers`, headless shell also at `/usr/local/bin/chromium`)
to test pages in a browser and take screenshots, and the same protections (no email can be sent from the container). See `dev/build/docker-vibe/README.md` for the details
of the common parts. The files `open-on-host`, `xdg-open-shim`, `smtpblock.sh`, `sendmail-stub` and `bashrc-prompt` are shared with docker-vibe: they are
taken from the directory `dev/build/docker-vibe` when the image is built.

## Windows users

Use `claudes.ps1`, the Windows equivalent of `claudes.sh`. Otherwise skip this section.

1. Install **Docker Desktop** (Linux containers) from https://www.docker.com/products/docker-desktop/ if not already installed. The script starts it when it is not running.
2. From PowerShell, at the root of your project:
````
powershell -ExecutionPolicy Bypass -File dev\build\docker-claude\claudes.ps1
````

The first launch builds the image and takes some time. At the first launch, log in to Claude (copy the login URL into
your browser if it does not open). The login is then kept into `%USERPROFILE%\.claude-docker`.

The options `--yolo`, `--no-exit`, `--rc`, `--no-cache`, `--clean-images` and `--help` are available (`--yolo`, `--no-exit` and `--rc`
are passed through to the same `docker-entrypoint.sh` as on Linux; the others are handled by `claudes.ps1` itself).

Differences with Linux:
- To reach a service of Windows (MySQL or Apache of WAMP) from the container, use the host `host.docker.internal`
  instead of `localhost`. The service must accept this connection (MySQL user rights, Apache access rules, firewall).
- The settings, memory and MCP servers of the Claude Code of Windows are not shared with the container.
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
function claudes { & '.\dev\build\docker-claude\claudes.ps1' @args }
````
Once saved into `$PROFILE`, the function persists across restarts: it is loaded automatically by every new PowerShell
session. It is lost only if it was typed directly into a console instead of being saved into the profile file.
Open a new PowerShell window: running `claudes` from the root of the project now launches `claudes.ps1`, with the
arguments passed through (`claudes --continue`, `claudes --no-cache`, ...), the same way the alias `alias
claudes='dev/build/docker-claude/claudes.sh'` works on Linux (see below).

## Prepare AI api key

The configuration directory `~/.claude` of the host is mounted at the same path into the container, so the container uses
the same credentials (`~/.claude/.credentials.json`, created by a `claude` login on the host), settings, plugins, memory and
sessions as the host.

If you never logged in on the host, run `claude` once on the host to log in, or log in from inside the container (the login
URL is opened in the browser of the host, see "Clipboard and links" into `dev/build/docker-vibe/README.md`).

You can also use an API key or a long lived token: when the environment variable `ANTHROPIC_API_KEY` or `CLAUDE_CODE_OAUTH_TOKEN`
(created with `claude setup-token`) is set on the host, it is passed to the container.

The state file of Claude Code (onboarding, trusted directories, MCP servers, ...) is a single file `~/.claude.json` that is replaced
at each write, so it can not be bind mounted. Into the container, `~/.claude.json` is a link to `~/.claude/.claude.json` (into the
mounted directory), and `claudes.sh` copies the `~/.claude.json` of the host into `~/.claude/.claude.json` at each launch: the
container gets the MCP servers, the trusted directories and the theme of the host, but the changes made into the container
(for example a MCP server added with `claude mcp add`) are lost at the next launch. Add them on the host instead.

## You can add an alias into your /etc/bash.bashrc or ~/.bashrc the line
````
alias claudes='dev/build/docker-claude/claudes.sh'
````

## Prepare GitHub token key

````
gh auth login -h github.com -p https -w 
(or for a branch maintener: gh auth login -h github.com -p https -w -s workflow)
gh auth status
````

When claudes.sh is launched by another unix user than the one logged in to gh (root for example,
which has no gh token), add `--unix-user <unix_user>` to share the gh token of this user instead.
By default, when claudes.sh is launched by root and root has no gh token, the token of the user who
ran sudo (SUDO_USER) is used.


## Run Claude Code into a container
Run from the root of your repository:
````
dev/build/docker-claude/claudes.sh
````

This script will build the docker image, and then run it with the current directory mounted into the container and launch `claude`.

### Running from a module repository (not the Dolibarr core)

When the current directory is not the Dolibarr core sources (the first line of its `README.md` file is not
`# DOLIBARR ERP & CRM`), the Dolibarr core sources are also mounted into the container, at the same path as on
the host, so they are available for development and tests. By default, `claudes.sh` looks for a sibling
directory named `dolibarr_dev` or `dolibarr` (in this order of preference) next to the current directory.

If your Dolibarr core sources are not named `dolibarr_dev` or `dolibarr`, or are not next to the current
directory, set `DOLIBARR_SOURCES_DIR` to their full path instead:
````
DOLIBARR_SOURCES_DIR=/path/to/your/dolibarr/sources claudes.sh
````
On Windows (PowerShell), with `claudes.ps1`:
````
$env:DOLIBARR_SOURCES_DIR = 'C:\wamp64\www\erp\develop'
dev\build\docker-claude\claudes.ps1
````

Claude is launched by default without the option `--dangerously-skip-permissions` (mode `--no-yolo`), so permissions are asked.
If you want to run claude with this option (the container being the sandbox), you can run
````
claudes --yolo
````

When you exit claude, the container is stopped too, so you return immediately to your host.
If you want to stay into the container with a bash shell after claude has ended, you can run
````
claudes --no-exit
````

If you want to run claude in Remote Control mode (`claude remote-control`, to drive the session from claude.ai/code
or the Claude mobile app), you can run
````
claudes --rc
````
The sessions are then started with `--permission-mode auto`: the safe actions are approved automatically, the risky or
outward-facing ones (push, pull request, ...) are still asked. Add `--yolo` to have all the permissions automatically
accepted with `--permission-mode bypassPermissions`.
The confirmation `Enable Remote Control? (y/n)` is answered at launch: `--rc` sets `remoteDialogSeen` into the state
file of the container (`~/.claude/.claude.json`, copied from the host at each launch, so the answer was lost before).
The spawn mode is always `same-dir` (`--spawn same-dir` is added), so the choice between same-dir and worktree is not
asked either. Use `claudes --rc --spawn worktree` to get a git worktree per session instead.

The other arguments are passed to claude, for example to resume the last conversation:
````
claudes --continue
````

Each time the image is rebuilt with changes, the previous image is kept untagged and fills the disk. To list the images generated by `claudes.sh` and remove the obsolete ones (without building nor running the container), you can run
````
claudes --clean-images
````
To only list these images (the current one, with its status against the build context, and the obsolete ones) and the containers using them, without removing anything, run `claudes --list-images`.
A container still running with an obsolete image prevents its removal (even with `docker rmi -f`), so the containers still using an obsolete image are stopped and removed first (the containers started by `claudes.sh` use `--rm`: stopping them removes them). Their Claude Code sessions are not lost, they are stored in `~/.claude` of the host and can be resumed with `claudes --continue`.

Into the container, the directory `.claude` (with the links `skills`, `agents` and `hooks` to the same entries of `.agents`) and
the link `CLAUDE.md` (to `.agents/AGENTS.md`) are created at the root of the repository when they do not exist, so Claude Code
uses the instructions, skills and agents shared by all the AI agents.
`.claude` is a real directory and not a link to `.agents`: Claude Code refuses to create its worktrees (`.claude/worktrees/`)
when `.claude` is a link. An old link `.claude` -> `.agents` is replaced automatically.

### Build (or rebuild) image of the container.
Claude Code is installed into the image when it is built, and its auto-updater is disabled. To get a new version of Claude Code, rebuild the image with:
````
claudes --no-cache
````
Without `--no-cache`, `claudes.sh` builds the image only when its build context has changed since the last build (the directory `dev/build/docker-claude` without `claudes.sh` and `README.md`, and the files shared with `docker-vibe`; a hash of it is stored as a label of the image). Otherwise the last image built is used as is, whatever the directory `claudes.sh` is launched from: after a rebuild with `claudes --no-cache` from one repository, the containers launched later from the other repositories use this new image.
The build context does not contain any file of the repository: the pre-commit hooks are not preloaded into the image, they are kept into the directory `~/.cache/docker-claude/pre-commit` of the host, mounted into the container (see the pre-commit section of `dev/build/docker-vibe/README.md`).

### Send emails
The outbound SMTP ports are blocked like for docker-vibe: on a machine with the unified cgroup v2 hierarchy (Ubuntu 21.10+), the block is scoped to the only container (`--cgroup` into `smtpblock.sh`, with the cgroup path seen from the host thanks to `--cgroupns=host`, done by `claudes.sh`), so the other processes of the machine can still connect to these ports; without it, the block applies to the whole machine. To start a container that is allowed to send emails, run it with:
````
DOCKER_ALLOW_SMTP=1 claudes
````

### Mail logs of the host
Like for docker-vibe, the files `/var/log/mail.log`, `/var/log/phpmail.log` and `/var/log/phpsendmail.log` are each mounted
read-only at the same path into the container when they exist on the host, and the user of the container is added to the groups
owning them (except `root`). After a rotation of the log on the host, the container keeps showing the old file until it is restarted.

### JDK, Android SDK and Gradle cache
Like for docker-vibe, `claudes.sh` shares the JDK and the Android SDK of the host with the container (read-only, at the same path) when they are found, with the variables
`JAVA_HOME`, `ANDROID_SDK_ROOT` and `ANDROID_HOME` (see the section "JDK, Android SDK and Gradle cache" of `dev/build/docker-vibe/README.md`). The Gradle cache is kept
into the directory `~/.cache/docker-claude/gradle` of the host. No image rebuild is required. This is not provided by `claudes.ps1`.

## Documents produced by the agent
Like for docker-vibe, `claudes.sh` creates the directory `/tmp/agents_documents` on the host and mounts it at the same path into the container,
so the documents produced by the agent for the user (reports, slides, graphs, exports, test artifacts, ...) are shared with the host
without touching the git working directory of the project. The directory is shared between the host and all the AI agent containers
running on it: each agent should write into a subdirectory named after itself (for example `/tmp/agents_documents/claude/`).
Beware: `/tmp` is purged at reboot: the documents must be taken out of the host directory before a reboot of the host.

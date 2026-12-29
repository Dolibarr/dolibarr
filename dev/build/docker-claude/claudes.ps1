# Launch a Claude Code container (Docker Desktop for Windows) with the current directory mounted into it.
# This is the Windows equivalent of claudes.sh.
#
# Syntax:  claudes.ps1 [--no-cache] [--yolo|--no-yolo] [--no-exit] [--rc] [claude options...]
#          claudes.ps1 --clean-images
#          claudes.ps1 --help
#
# - The container uses the default bridge network: the services of Windows (WAMP...) are reached
#   with the host name host.docker.internal. The MySQL socket is not mounted.
# - The configuration of Claude Code is kept into %USERPROFILE%\.claude-docker. It is not shared
#   with the Claude Code of Windows, whose settings may contain Windows paths and commands.
# - The files copied into the image are converted to LF into a temporary directory, so a checkout
#   with CRLF can be used without modifying it.
# - The pre-commit cache is a docker volume.

# No param() block: all the arguments, including the ones starting with --, must reach $args.
# $ErrorActionPreference is not set to Stop: with Windows PowerShell 5.1, a redirected stderr of a
# native command would then stop the script. The exit codes are checked instead.

$ImageName = 'docker-claude-win'
$ImageLabel = 'org.dolibarr.docker-claude-win'
$HashLabel = 'org.dolibarr.docker-claude-win.context-hash'
# The user "ubuntu" (UID 1000) already exists into the image: using it avoids a rename by the entrypoint.
$ContainerUser = 'ubuntu'
$ContainerHome = "/home/$ContainerUser"

$NoCache = $false
$CleanImages = $false
$ContainerArgs = @()
foreach ($arg in $args) {
    switch -CaseSensitive ($arg) {
        '--no-cache' { $NoCache = $true }
        '--clean-images' { $CleanImages = $true }
        { $_ -ceq '--help' -or $_ -ceq '-h' } {
            Write-Host 'Usage: claudes.ps1 [--no-cache] [--yolo|--no-yolo] [--no-exit] [--rc] [claude options...]'
            Write-Host '       claudes.ps1 --clean-images'
            Write-Host ''
            Write-Host '  --no-cache      Rebuild the image without cache (to get a new version of Claude Code).'
            Write-Host '  --yolo          Run claude with --dangerously-skip-permissions.'
            Write-Host '  --no-yolo       Run claude without it (default).'
            Write-Host '  --no-exit       Stay into the container with a shell after claude has ended.'
            Write-Host '  --rc            Run claude in Remote Control mode.'
            Write-Host '  --clean-images  Remove the obsolete images built by this script.'
            Write-Host 'The other arguments are passed to claude (for example: --continue).'
            Write-Host 'Set the environment variable DOCKER_ALLOW_SMTP=1 to not block the SMTP ports.'
            Write-Host 'Set DOLIBARR_SOURCES_DIR to the full path of the Dolibarr core sources when not next to the current directory.'
            exit 0
        }
        default { $ContainerArgs += $arg }
    }
}

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    Write-Host 'ERROR: docker not found. Install Docker Desktop.'
    exit 1
}
# "docker version" fails when the engine does not answer
function Test-DockerEngine {
    docker version --format '{{.Server.Version}}' 2>$null | Out-Null
    return ($LASTEXITCODE -eq 0)
}

if (-not (Test-DockerEngine)) {
    Write-Host 'Docker does not answer, starting Docker Desktop...'
    $DockerDesktop = Join-Path $env:ProgramFiles 'Docker\Docker\Docker Desktop.exe'
    if (Test-Path -LiteralPath $DockerDesktop) {
        Start-Process -FilePath $DockerDesktop
    } else {
        # Other installation directory: use the command of the recent versions of Docker Desktop
        docker desktop start --detach
        if ($LASTEXITCODE -ne 0) {
            Write-Host 'ERROR: Can not start Docker Desktop. Start it, then launch this script again.'
            exit 1
        }
    }

    # Wait for the engine, 3 minutes at most
    $Timer = [Diagnostics.Stopwatch]::StartNew()
    while (-not (Test-DockerEngine)) {
        if ($Timer.Elapsed.TotalSeconds -ge 180) {
            Write-Host 'ERROR: Docker still does not answer. Check the window of Docker Desktop.'
            exit 1
        }
        Start-Sleep -Seconds 3
    }
    Write-Host 'Docker is ready.'
}

if ($CleanImages) {
    # Only the untagged images with the label of this script are removed.
    docker image prune --force --filter "label=$ImageLabel=1"
    exit $LASTEXITCODE
}

# ---- Build context: copy of the files used by the Dockerfile, converted to LF ----
$VibeDir = Join-Path $PSScriptRoot '..\docker-vibe'
$SourceFiles = @(
    (Join-Path $PSScriptRoot 'Dockerfile'),
    (Join-Path $PSScriptRoot 'docker-entrypoint.sh'),
    (Join-Path $VibeDir 'open-on-host'),
    (Join-Path $VibeDir 'xdg-open-shim'),
    (Join-Path $VibeDir 'smtpblock.sh'),
    (Join-Path $VibeDir 'sendmail-stub'),
    (Join-Path $VibeDir 'bashrc-prompt')
)

$ContextDir = Join-Path ([IO.Path]::GetTempPath()) ("docker-claude-" + [Guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $ContextDir | Out-Null
try {
    # Latin1 maps each byte to one character, so only the ends of line are changed.
    $Latin1 = [Text.Encoding]::GetEncoding(28591)
    $AllContent = New-Object Text.StringBuilder
    foreach ($file in $SourceFiles) {
        if (-not (Test-Path -LiteralPath $file)) {
            Write-Host "ERROR: File not found: $file"
            exit 1
        }
        $name = Split-Path $file -Leaf
        $content = $Latin1.GetString([IO.File]::ReadAllBytes($file)).Replace("`r`n", "`n")
        [IO.File]::WriteAllBytes((Join-Path $ContextDir $name), $Latin1.GetBytes($content))
        [void]$AllContent.Append("$name`n$content`n")
    }

    $sha = [Security.Cryptography.SHA256]::Create()
    $ContextHash = [BitConverter]::ToString($sha.ComputeHash($Latin1.GetBytes($AllContent.ToString()))).Replace('-', '').ToLower()

    $UpToDate = docker images --quiet --filter "reference=$ImageName" --filter "label=$HashLabel=$ContextHash"
    if ($NoCache -or -not $UpToDate) {
        $BuildArgs = @('build', '-t', $ImageName, '--label', "$ImageLabel=1", '--label', "$HashLabel=$ContextHash")
        if ($NoCache) { $BuildArgs += '--no-cache' }
        $BuildArgs += $ContextDir
        docker @BuildArgs
        if ($LASTEXITCODE -ne 0) {
            Write-Host 'ERROR: Build of the image failed. The container is not started.'
            exit 1
        }
    }
} finally {
    Remove-Item -LiteralPath $ContextDir -Recurse -Force
}

# ---- Mounts ----
$ProjectDir = (Get-Location).ProviderPath.TrimEnd('\')
$ProjectName = Split-Path $ProjectDir -Leaf
$WorkDir = "/workspace/$ProjectName"

$ConfigDir = Join-Path $env:USERPROFILE '.claude-docker'
$DocumentsDir = Join-Path $env:USERPROFILE 'agents_documents'
New-Item -ItemType Directory -Force -Path $ConfigDir, $DocumentsDir | Out-Null

$RunArgs = @(
    'run', '--rm', '-it',
    # Required by docker-entrypoint.sh to block the SMTP ports of this container only
    '--cap-add=NET_ADMIN', '--cgroupns=host',
    '--add-host=host.docker.internal:host-gateway',
    '--mount', "type=bind,src=$ProjectDir,dst=$WorkDir",
    '--mount', "type=bind,src=$ConfigDir,dst=$ContainerHome/.claude",
    '--mount', "type=bind,src=$DocumentsDir,dst=/tmp/agents_documents",
    '--mount', 'type=volume,src=docker-claude-win-precommit,dst=/var/cache/pre-commit',
    '-w', $WorkDir,
    '-e', 'HOST_UID=1000', '-e', 'HOST_GID=1000',
    '-e', "HOST_USER=$ContainerUser", '-e', "HOST_GROUP=$ContainerUser",
    '-e', 'TERM=xterm-256color', '-e', 'COLORTERM=truecolor'
)

# Detect if the current directory is the Dolibarr core sources (the first line of its README.md
# file is "# DOLIBARR ERP & CRM"): in that case it is already mounted as the working directory and
# no other dolibarr directory must be mounted.
$IsCore = (Test-Path 'README.md') -and ((Get-Content 'README.md' -TotalCount 1) -eq '# DOLIBARR ERP & CRM')
if (-not $IsCore) {
    # When working on something else than the Dolibarr core (a module for example), also mount the
    # Dolibarr core sources into the container. DOLIBARR_SOURCES_DIR gives their full path directly.
    # Without it, the sibling directory dolibarr_dev or dolibarr (in this order of
    # preference) is used when it exists next to the current directory.
    if ($env:DOLIBARR_SOURCES_DIR) {
        if (-not (Test-Path -LiteralPath $env:DOLIBARR_SOURCES_DIR -PathType Container)) {
            Write-Host "ERROR: DOLIBARR_SOURCES_DIR=$($env:DOLIBARR_SOURCES_DIR) does not exist or is not a directory."
            exit 1
        }
        $RunArgs += '--mount', "type=bind,src=$($env:DOLIBARR_SOURCES_DIR),dst=/workspace/dolibarr"
    } else {
        foreach ($sibling in 'dolibarr_dev', 'dolibarr') {
            $path = Join-Path (Split-Path $ProjectDir -Parent) $sibling
            if ($sibling -ne $ProjectName -and (Test-Path -LiteralPath $path -PathType Container)) {
                $RunArgs += '--mount', "type=bind,src=$path,dst=/workspace/dolibarr"
                break
            }
        }
    }
}

# ---- Environment variables ----
# "-e NAME" without value: docker reads the value from the environment, so the secrets do not
# appear into the command line.
$PassedVars = 'ANTHROPIC_API_KEY', 'CLAUDE_CODE_OAUTH_TOKEN', 'DOCKER_ALLOW_SMTP',
    'DOL_CTI_ADMIN_LOGIN', 'DOL_CTI_ADMIN_PASSWORD', 'DOLISTORE_API_KEY', 'DOLISTORE_API_URL', 'SKIP'
foreach ($var in $PassedVars) {
    if ([Environment]::GetEnvironmentVariable($var)) { $RunArgs += '-e', $var }
}

$PreviousGhToken = $env:GH_TOKEN
if (-not $env:GH_TOKEN -and (Get-Command gh -ErrorAction SilentlyContinue)) {
    $token = gh auth token
    if ($LASTEXITCODE -eq 0 -and $token) { $env:GH_TOKEN = $token }
}
if ($env:GH_TOKEN) { $RunArgs += '-e', 'GH_TOKEN' }

# Git settings of the container, given by environment so no git configuration file is modified.
$GitSettings = @(
    @('safe.directory', '*'),
    # The execute bit does not exist on the Windows file system
    @('core.filemode', 'false')
)
if (Get-Command git -ErrorAction SilentlyContinue) {
    foreach ($key in 'core.autocrlf', 'user.name', 'user.email') {
        $value = git config --get $key
        if ($value) { $GitSettings += , @($key, $value) }
    }
}
$RunArgs += '-e', "GIT_CONFIG_COUNT=$($GitSettings.Count)"
for ($i = 0; $i -lt $GitSettings.Count; $i++) {
    $RunArgs += '-e', "GIT_CONFIG_KEY_$i=$($GitSettings[$i][0])"
    $RunArgs += '-e', "GIT_CONFIG_VALUE_$i=$($GitSettings[$i][1])"
}

$RunArgs += $ImageName
$RunArgs += $ContainerArgs

try {
    docker @RunArgs
    $ExitCode = $LASTEXITCODE
} finally {
    $env:GH_TOKEN = $PreviousGhToken
}
exit $ExitCode

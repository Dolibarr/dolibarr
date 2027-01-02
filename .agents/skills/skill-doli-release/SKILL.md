---
name: skill-doli-release
description: Use when the user wants to prepare a Dolibarr release (BETA, FREEZE or stable RELEASE x.y.z). Guides through the complete release process: changelog generation, version bump, commit, tag, package building with makepack-dolibarr.php and publication. Based on dev/build/makepack-howto.md.
---

# Dolibarr Release Skill

This skill guides you through the complete Dolibarr release process, from preparation to publication. It is based on `dev/build/makepack-howto.md`.

## Available Connectors

| Connector | Description | Used for |
|-----------|-------------|----------|
| `connector_dolibarr_asso_69e6` | Dolibarr Asso (www.dolibarr.org) | Create news articles, update pages |
| `connector_nltechno_web_e8c5` | Dolicloud web CMS production | Alternative CMS access |
| `connector_github_app` | GitHub | Issues, PRs, commits |
| `connector_gmail` | Gmail | Email notifications |

### Website IDs (connector_dolibarr_asso_69e6)

| ID | Ref | URL |
|----|-----|-----|
| 5 | www.dolibarr.org | https://www.dolibarr.org |
| 3 | goodies.dolibarr.org | https://goodies.dolibarr.org |
| 36 | takepos.com | https://www.takepos.com |

### Key Page IDs (website 5)

| Page ID | pageurl | Description |
|---------|---------|-------------|
| 147 | last-stable-version | Shows current stable version |
| 8783 | dolibarr-erp-crm-v24-has-been-released | Reference release article |

---

## When to use this skill

- User wants to prepare a **BETA** or **FREEZE** version
- User wants to prepare a **stable RELEASE** (x.y.z)
- User wants to generate the ChangeLog for a release
- User wants to build and publish packages

## Release Types

| Type | Description | Branch |
|------|-------------|--------|
| **BETA/FREEZE** | Pre-release for testing | develop or x.y |
| **MAJOR** | New major version x.y.0 | develop |
| **INTERMEDIATE** | New minor version x.y.0 | x.y |
| **MAINTENANCE** | Bugfix release x.y.z (z > 0) | x.y |

---

## Step 0: Identify the Release Type

Before starting, determine with the user:
1. **Current branch** (e.g., `24.0`, `develop`)
2. **Target version** (e.g., `24.0.5`, `25.0.0-beta`)
3. **Release type** (BETA, MAJOR, INTERMEDIATE, MAINTENANCE)

Get the current version:
```bash
grep -E "DOL_MAJOR_VERSION|DOL_MINOR_VERSION" htdocs/version.inc.php
```

Get the last tag:
```bash
git describe --tags --abbrev=0
```

---

## Step 1: Pre-Release Checks (RELEASE only)

For a **stable RELEASE**, verify there are no blocking issues:

```bash
# Check for high/blocking priority issues
# URL: https://github.com/Dolibarr/dolibarr/issues?q=is%3Aissue%20state%3Aopen%20label%3A%22Priority%20-%20High%20%2F%20Blocking%22

# Check for security issues
# URL: https://github.com/Dolibarr/dolibarr/issues?q=is%3Aissue%20state%3Aopen%20label%3A%22Priority%20-%20Critical%20or%20Security%22
```

Verify all local changes are committed:
```bash
git status
```

---

## Step 2: Generate the ChangeLog

### For a MAINTENANCE release (x.y.z, z > 0)

```bash
cd /path/to/dolibarr_x.y
PREV_TAG=$(git describe --tags --abbrev=0)
git log ${PREV_TAG}.. --no-merges --pretty=short --oneline \
  | sed -e "s/^[0-9a-z]* //" \
  | grep -e '^FIX\|NEW' \
  | sort -u \
  | sed 's/FIXED:/FIX:/g' \
  | sed 's/FIXED :/FIX:/g' \
  | sed 's/FIX :/FIX:/g' \
  | sed 's/FIX /FIX: /g' \
  | sed 's/NEW :/NEW:/g' \
  | sed 's/NEW /NEW: /g' \
  > /tmp/changelogtocopy
```

### For an INTERMEDIATE release (x.y.0 from branch x.y)

```bash
cd /path/to/dolibarr_x.y
git log `diff -u <(git rev-list --first-parent x.(y-1).0) <(git rev-list --first-parent x.y.0) | sed -ne 's/^ //p' | head -1`.. \
  --no-merges --pretty=short --oneline \
  | sed -e "s/^[0-9a-z]* //" \
  | grep -e '^FIX\|NEW' \
  | sort -u \
  | sed 's/FIXED:/FIX:/g' \
  | sed 's/FIXED :/FIX:/g' \
  | sed 's/FIX :/FIX:/g' \
  | sed 's/FIX /FIX: /g' \
  | sed 's/NEW :/NEW:/g' \
  | sed 's/NEW /NEW: /g' \
  > /tmp/changelogtocopy
```

### For a MAJOR release (x.0.0 from develop)

```bash
cd /path/to/dolibarr
git log `diff -u <(git rev-list --first-parent x.(y-1).0) <(git rev-list --first-parent develop) | sed -ne 's/^ //p' | head -1`.. \
  --no-merges --pretty=short --oneline \
  | sed -e "s/^[0-9a-z]* //" \
  | grep -e '^FIX\|NEW' \
  | sort -u \
  | sed 's/FIXED:/FIX:/g' \
  | sed 's/FIXED :/FIX:/g' \
  | sed 's/FIX :/FIX:/g' \
  | sed 's/FIX /FIX: /g' \
  | sed 's/NEW :/NEW:/g' \
  | sed 's/NEW /NEW: /g' \
  > /tmp/changelogtocopy
```

Then **copy the content** of `/tmp/changelogtocopy` into the `ChangeLog` file at the top of the appropriate section.

> **Note**: To count changed lines between two versions: `git diff --shortstat vA vB`

---

## Step 3: Update Version Number

Edit `htdocs/version.inc.php`:

```php
// For a stable release x.y.z:
define('DOL_MAJOR_VERSION', 'x');
define('DOL_MINOR_VERSION', 'y.z');

// For a beta release x.y.z-beta:
define('DOL_MAJOR_VERSION', 'x');
define('DOL_MINOR_VERSION', 'y.z-beta');

// For a release candidate x.y.z-rcN:
define('DOL_MAJOR_VERSION', 'x');
define('DOL_MINOR_VERSION', 'y.z-rcN');
```

> **Note**: For versions >= 23, the version is in `htdocs/version.inc.php`. For older versions, check `htdocs/filefunc.inc.php`.

---

## Step 4: Commit Changes

```bash
git add ChangeLog htdocs/version.inc.php
git commit -m "Version bump to x.y.z"
```

> **IMPORTANT**: Per AGENTS.md, **never commit unless the user explicitly asks**. Always confirm with the user before committing.

---

## Step 5: Build Packages (makepack-dolibarr.php)

The script `dev/build/makepack-dolibarr.php` handles package generation.

### Required environment variables

```bash
export DESTIBETARC='/path/to/lastbuild'   # For beta/rc builds
export DESTISTABLE='/path/to/stable'      # For stable releases
export GITREMOTENAME='origin'             # Git remote used by the script
```

### Batch mode (recommended)

```bash
GITREMOTENAME=origin php dev/build/makepack-dolibarr.php target=TGZ
GITREMOTENAME=origin php dev/build/makepack-dolibarr.php target=DEB
GITREMOTENAME=origin php dev/build/makepack-dolibarr.php target=RPM_GENERIC
GITREMOTENAME=origin php dev/build/makepack-dolibarr.php target=EXEDOLIWAMP
GITREMOTENAME=origin php dev/build/makepack-dolibarr.php target=ALL
```

Available targets: `TGZ`, `ZIP`, `RPM_GENERIC`, `RPM_FEDORA`, `RPM_MANDRIVA`, `RPM_OPENSUSE`, `DEB`, `EXEDOLIWAMP`, `SNAPSHOT`, `ALL`.

> **Signatures are automatic in batch mode**: since the `-CHKSUM` auto-enable patch,
> every batch package build (except `SF`, `ASSO`, `SNAPSHOT`) also regenerates
> `signatures/filelist-x.y.z.xml` on the cleaned buildroot. The file is also
> included inside the packages (`htdocs/install/filelist-x.y.z.xml`).
> Note: the build aborts if untracked/non-ignored files exist in SOURCE
> (`git ls-files . --exclude-standard --others` must return nothing).

### Interactive mode (legacy)

```bash
php dev/build/makepack-dolibarr.php        # Menu: 0 = check file + ALL, 1 = check file only, 2+ = targets, 98/99 = publish
```

### Verify built packages (mandatory)

```bash
# 1. Signature file exists and is recent:
ls -la "$DESTISTABLE/signatures/filelist-x.y.z.xml"

# 2. Files have relative dir dolibarr-x.y.z/... and filelist is inside the package:
tar -tzf "$DESTISTABLE/standard/dolibarr-x.y.z.tgz" | grep filelist

# 3. Check the script exit code and summary: since the checkTargetOutput patch,
#    a failed build reports "Package X FAILED" and exits with code 1.
#    Always confirm the output files actually exist:
ls -la "$DESTISTABLE/standard/" "$DESTISTABLE/package_debian-ubuntu/" "$DESTISTABLE/package_rpm_generic/" "$DESTISTABLE/package_windows/"
```

---

## Step 6: Publish (RELEASE only)

> **WARNING**: These steps publish to production servers. Always confirm with the user first.

### Publish on dolibarr.org
```bash
php dev/build/makepack-dolibarr.php 98           # interactive
# or batch: GITREMOTENAME=origin php dev/build/makepack-dolibarr.php target=ASSO
```
This publishes to `/home/dolibarr/wwwroot/files/stable` on www.dolibarr.org.

### Publish on SourceForge + create git tag
```bash
php dev/build/makepack-dolibarr.php 99           # interactive
# or batch: GITREMOTENAME=origin php dev/build/makepack-dolibarr.php target=SF
```
This publishes on SourceForge and creates the official git tag `x.y.z`.

---

## Step 7: Post-Release

### 7a. Create News Article on www.dolibarr.org

If the `connector_dolibarr_asso_69e6` connector is available, create the release announcement article directly on www.dolibarr.org (website id: **5**).

#### Reference Article Structure

Based on `dolibarr-erp-crm-v24-has-been-released` (pageid: 8783), a release article has this structure:

```
<?php includeContainer('blogpost-header'); ?>
<h1>Dolibarr ERP CRM <span class="notranslate">vXX</span> has been released.</h1>

<section id="mysectionnewsintro" contenteditable="true">
<div class="center"><img class="imgdoc" style="border: none; margin-right: 10px;" src="image/www.dolibarr.org/images/Dolibarr_Update.webp" alt="dolibarr" width="200" height="200"/></div>

<p>The dolibarr association is pleased to announce the release of Version branch <strong class="notranslate">XX.0</strong> of <strong>Dolibarr</strong> <strong>ERP &amp; CRM</strong> !</p>
<p> </p>
<p style="text-align: justify;">Version <strong class="notranslate">XX</strong> is a <strong>major release</strong> with a lot of new features for both users and developers. You can find it on our download mirror on <a href="https://sourceforge.net/projects/dolibarr/files/?source=navbar" target="_blank">sourceforge</a>.</p>
<br>
<p>For a detailed list of changes, you can take a look at the <a title="Change Log on GitHub" href="https://github.com/Dolibarr/dolibarr/blob/XX.0/ChangeLog" target="_blank">ChangeLog</a>...</p>
<br>
<p>Have a good day & good upgrade !</p>
<br>
</section>

<?php includeContainer('blogpost-footer'); ?>
```

#### Create the Article via API

```typescript
// For a MAJOR release (e.g., v25.0.0):
const article = await tools.connector_dolibarr_asso_69e6.api_websites_pages_create({
  id: "5",  // www.dolibarr.org
  pageurl: "dolibarr-erp-crm-v25-has-been-released",
  title: "Dolibarr ERP & CRM V25 has been released",
  description: "Dolibarr ERP & CRM V25 has been released",
  keywords: "25.0, V25, dolibarr release",
  type_container: "blogpost",
  lang: "en",
  status: "0",  // Create offline first for review
  content: `<?php includeContainer('blogpost-header'); ?>
<h1>Dolibarr ERP CRM <span class="notranslate">v25</span> has been released.</h1>

<section id="mysectionnewsintro" contenteditable="true">
<div class="center"><img class="imgdoc" style="border: none; margin-right: 10px;" src="image/www.dolibarr.org/images/Dolibarr_Update.webp" alt="dolibarr" width="200" height="200"/></div>

<p>The dolibarr association is pleased to announce the release of Version branch <strong class="notranslate">25.0</strong> of <strong>Dolibarr</strong> <strong>ERP &amp; CRM</strong> !</p>
<p> </p>
<p style="text-align: justify;">Version <strong class="notranslate">25</strong> is a <strong>major release</strong> with a lot of new features for both users and developers. You can find it on our download mirror on <a href="https://sourceforge.net/projects/dolibarr/files/?source=navbar" target="_blank">sourceforge</a>.</p>
<br>
<p>For a detailed list of changes, you can take a look at the <a title="Change Log on GitHub" href="https://github.com/Dolibarr/dolibarr/blob/25.0/ChangeLog" target="_blank">ChangeLog</a>...</p>
<br>
<p>Have a good day & good upgrade !</p>
<br>
</section>

<?php includeContainer('blogpost-footer'); ?>`
});

// For a MAINTENANCE release (e.g., 24.0.5), use a different title/structure:
// title: "Dolibarr ERP & CRM 24.0.5 has been released"
// pageurl: "dolibarr-erp-crm-24-0-5-has-been-released"
// Content mentions it's a maintenance/bugfix release
```

#### Find Existing Articles (for reference)

```typescript
// List blog posts to find past release announcements:
const posts = await tools.connector_dolibarr_asso_69e6.api_websites_pages_list({
  sqlfilters: "(t.fk_website:=:5) AND (t.type_container:=:'blogpost') AND (t.pageurl:like:'%released%')",
  sortfield: "t.date_creation",
  sortorder: "DESC",
  limit: 10
});

// Read a specific article:
const article = await tools.connector_dolibarr_asso_69e6.api_websites_pages_get({ pageid: 8783 });
```

### 7b. Update Last Stable Version Page

If this is the **latest stable release**, update the `last-stable-version` page (pageid: **147** on website 5).

The page contains PHP code with the version variable:
```php
<?php
$version = '24.0.4';  // <- Update this value

if (GETPOST('download') == "zip") {
    header("Location: https://sourceforge.net/projects/dolibarr/files/Dolibarr%20ERP-CRM/".$version."/dolibarr-".$version.".zip/download");
} else {
    print $version;
}
?>
```

Update via API:
```typescript
// Read current page first:
const page = await tools.connector_dolibarr_asso_69e6.api_websites_pages_get({ pageid: 147 });

// Update the version string using content_replacements:
await tools.connector_dolibarr_asso_69e6.api_websites_pages_update({
  pageid: "147",
  content_replacements: [
    { old: "$version = '24.0.4';", new: "$version = '24.0.5';" }
  ]
});
```

> **IMPORTANT**: The `content_replacements` approach preserves the PHP blocks. Never rewrite the entire content as it would break the PHP code.

### 7c. Relay on Social Networks

Share the news article URL on social networks (Twitter/X, LinkedIn, Facebook, etc.)

### 7d. For BETA: Create Branch

When the version seems stable enough, create the branch `x.y`:
```bash
git checkout -b x.y
git push origin x.y
```

---

## Quick Reference Card

| Action | Command |
|--------|---------|
| Get current version | `grep DOL_MINOR_VERSION htdocs/version.inc.php` |
| Get last tag | `git describe --tags --abbrev=0` |
| Count commits since tag | `git log TAG..HEAD --oneline \| wc -l` |
| Generate changelog (maintenance) | `git log TAG.. --no-merges --pretty=short --oneline \| sed -e "s/^[0-9a-z]* //" \| grep -e '^FIX\|NEW' \| sort -u > /tmp/changelogtocopy` |
| Test build packages | `GITREMOTENAME=origin php dev/build/makepack-dolibarr.php target=TGZ` |
| Full build + signature | `GITREMOTENAME=origin php dev/build/makepack-dolibarr.php target=ALL` (signature auto) |
| Verify signature file | `ls -la "$DESTISTABLE/signatures/filelist-x.y.z.xml"` |
| Publish dolibarr.org | `php dev/build/makepack-dolibarr.php 98` |
| Publish sourceforge + tag | `php dev/build/makepack-dolibarr.php 99` |
| List web sites | `tools.connector_dolibarr_asso_69e6.api_websites_list({})` |
| Find release articles | `api_websites_pages_list({sqlfilters: "(t.type_container:=:'blogpost') AND (t.pageurl:like:'%released%')"})` |
| Create news article | `api_websites_pages_create({id: "5", pageurl: "...", title: "...", type_container: "blogpost", ...})` |
| Update last-stable-version | `api_websites_pages_update({pageid: "147", content_replacements: [{old: "$version = 'X.Y.Z';", new: "$version = 'X.Y.Z+1';"}]})` |

---

## Prerequisites (for package building)

### Linux
```bash
apt-get install perl tar dpkg dpatch p7zip-full rpm zip php-cli
```

For DoliWamp (Windows exe) build from Linux:
```bash
apt-get install wine
# Plus Inno Setup 5.6.1 ANSI and WampServer (see makepack-howto.md)
```

### Windows
- Inno Setup 5.6.1 ANSI
- Microsoft Visual C++ Redistributable 2017
- WampServer (version matching doliwamp.iss)
- GIT for Windows
- PHP and InnoSetup in %PATH%

---

## Important Rules (from AGENTS.md)

- **Never commit** unless explicitly requested by the user
- **Never push** unless explicitly requested by the user
- **Never modify ChangeLog manually** for regular fixes (it's generated by maintainer before release)
- For **security fixes**, PR title must start with `SEC`
- One PR = one fix/feature/refactoring (never mix)
- On stable branches: **1 PR = 1 bug fix only**

---

## Example: Preparing 24.0.5 (maintenance release)

```bash
# 1. Check current state
cd /home/ldestailleur/git/dolibarr_24.0
git describe --tags --abbrev=0    # Returns: 24.0.4
git log 24.0.4..HEAD --oneline | wc -l    # Count new commits

# 2. Generate changelog
git log 24.0.4.. --no-merges --pretty=short --oneline \
  | sed -e "s/^[0-9a-z]* //" \
  | grep -e '^FIX\|NEW' \
  | sort -u \
  | sed 's/FIX:/FIX:/g' \
  > /tmp/changelogtocopy

# 3. Review /tmp/changelogtocopy and copy to ChangeLog

# 4. Update version in htdocs/version.inc.php
# Change: define('DOL_MINOR_VERSION', '0.4');
# To:     define('DOL_MINOR_VERSION', '0.5');

# 5. Commit (only if user asks)
git add ChangeLog htdocs/version.inc.php
git commit -m "Version bump to 24.0.5"

# 6. Build packages (signatures filelist-24.0.5.xml is auto-generated)
GITREMOTENAME=origin php dev/build/makepack-dolibarr.php target=TGZ

# 7. Verify signature file was generated
ls -la "$DESTISTABLE/signatures/filelist-24.0.5.xml"
```

### Post-Release Actions (via connector on official dolibarr web site www.dolibarr.org)

```typescript
// 7a. Create news article on www.dolibarr.org (website id: 5)
const article = await tools.connector_dolibarr_asso_69e6.api_websites_pages_create({
  id: "5",
  pageurl: "dolibarr-erp-crm-24-0-5-has-been-released",
  title: "Dolibarr ERP & CRM 24.0.5 has been released",
  description: "Dolibarr ERP & CRM 24.0.5 maintenance release has been released",
  keywords: "24.0.5, V24, dolibarr release, maintenance",
  type_container: "blogpost",
  lang: "en",
  status: "0",  // Offline first for review
  content: `<?php includeContainer('blogpost-header'); ?>
<h1>Dolibarr ERP CRM <span class="notranslate">24.0.5</span> has been released.</h1>

<section id="mysectionnewsintro" contenteditable="true">
<div class="center"><img class="imgdoc" style="border: none; margin-right: 10px;" src="image/www.dolibarr.org/images/Dolibarr_Update.webp" alt="dolibarr" width="200" height="200"/></div>

<p>The dolibarr association is pleased to announce the release of Version <strong class="notranslate">24.0.5</strong> of <strong>Dolibarr</strong> <strong>ERP &amp; CRM</strong> !</p>
<p> </p>
<p style="text-align: justify;">This is a <strong>maintenance release</strong> with bug fixes and security patches. You can find it on our download mirror on <a href="https://sourceforge.net/projects/dolibarr/files/?source=navbar" target="_blank">sourceforge</a>.</p>
<br>
<p>For a detailed list of changes, you can take a look at the <a title="Change Log on GitHub" href="https://github.com/Dolibarr/dolibarr/blob/24.0/ChangeLog" target="_blank">ChangeLog</a>...</p>
<br>
<p>Have a good day & good upgrade !</p>
<br>
</section>

<?php includeContainer('blogpost-footer'); ?>`
});

// 7b. Update last-stable-version page (pageid: 147)
await tools.connector_dolibarr_asso_69e6.api_websites_pages_update({
  pageid: "147",
  content_replacements: [
    { old: "$version = '24.0.4';", new: "$version = '24.0.5';" }
  ]
});
```

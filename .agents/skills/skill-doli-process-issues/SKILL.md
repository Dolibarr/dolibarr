---
name: skill-doli-process-issues
description: Process the open bug reports (issues labeled "Bug") of the repository one by one with an AI agent - list, triage, analyze, comment, close (duplicate, not a bug, can't reproduce) or fix them with a Pull Request. Use when the user asks to process, handle, triage or go through the issues ("traiter les issues").
---

# Skill: Process Dolibarr issues one by one (AI agent loop)

Repository: the GitHub repository of the remote `origin` (`Dolibarr/dolibarr`).
This skill completes `skill-doli-github` (read it for the conventions, the triage principles
and the useful `gh` commands) and uses `skill-doli-code-review` when a fix is coded.


## Rules

- Text published on GitHub (comments, PR title and description) is **in English**, short and friendly.
  Answers to the user stay in the user's language.
- **Before each write action, ask for confirmation** (show the exact comment text, or the exact diff
  and commit message and PR description). Read-only actions (list, view, search the code) need no
  confirmation. The only exception is the checkout of a fix branch in the action **Fix**.
- Never publish the details of an unfixed security vulnerability in a public comment: if an issue
  turns out to be a security report, warn the user and suggest the private channel (GitHub Security
  Advisory, security@dolibarr.org) instead of a public discussion.
- Never comment on, close or label an issue, and never push a fix or create a PR, unless the user
  explicitly asks for it by choosing **c) Close**, **d) Comment** or **f) Fix**.
- Do not claim a feature exists, a bug is fixed or a bug can not be reproduced without checking
  the code (see `skill-doli-github`).
- Remember the issues already proposed during the session (processed or skipped) so they are never
  proposed twice.
- To filter JSON output, write the Python filter into a temporary script file in the scratchpad
  directory and run it with `python3 -I script.py`, rather than a one-liner full of escaped quotes.


## Main loop

1. Get the current branch: `git branch --show-current` (e.g. `develop` or `22.0`). Remember it
   to come back to it after each action that changes the branch (action **Fix**).
2. List the open issues of type **Bug** only (label `Bug`), oldest first. By default, the issues
   with one of these labels are excluded too (include them only if the user asks):
   `Won't be fixed/implemented`, `Issue Stale (automatic label)`,
   `Issue requiring large analysis/discussion`.

   The search qualifier `label:Bug` keeps only the issues labeled `Bug` (a bug report without the
   label is out of this loop), and the label `Won't be fixed/implemented` contains an apostrophe,
   so the `--jq` filter is double-quoted:

   ```bash
   gh issue list -R Dolibarr/dolibarr --state open --limit 200 --search "sort:created-asc label:Bug" \
     --json number,title,author,url,createdAt,updatedAt,labels,comments \
     --jq "[.[] | select([.labels[].name] | index(\"Won't be fixed/implemented\") | not) | select([.labels[].name] | index(\"Issue Stale (automatic label)\") | not) | select([.labels[].name] | index(\"Issue requiring large analysis/discussion\") | not)] | sort_by(.createdAt) | .[] | \"#\(.number) \(.createdAt[:10]) \(.author.login) - \(.title) (\(.comments | length) comments) \(.url)\""
   ```

3. Take the oldest issue not yet proposed in this session. Display its number, title, author,
   **link**, in a normal text message (this loop is mostly run from a **smartphone**: do NOT use
   the AskUserQuestion tool, its links are neither clickable nor copyable, and do not open a
   browser with `xdg-open`). Start the message with the issue number and title
   (e.g. `**#N - Title**`), then give the link as a Markdown link so it is clickable:
   - `- Issue : [https://github.com/Dolibarr/dolibarr/issues/N](https://github.com/Dolibarr/dolibarr/issues/N)`
   - then one line with the creation date and the author, e.g. `- Création : 2026-11-10 - login`
   - then one line with the labels (comma-separated), e.g. `- Tags : Bug, Priority 2 - Medium`
     (use `- Tags : -` when the issue has no label)
   - then one line with the number of comments and the date of the last activity
     (`updatedAt`), e.g. `- Commentaires : 3 (dernière activité : 2026-11-12)`

   End the message with the choices below and wait for the user to reply with a letter:
   - **a) Analyze if corrected in develop / sort** → run the "Process an issue" procedure below,
     whose first goal is to check whether the bug is already fixed in `develop`. At its end, do
     not move to the next issue on your own: display the same issue again with the choices,
     oriented by the diagnosis (e.g. propose **c) Close as duplicate** when the issue is a
     duplicate), and wait for the user's answer.
   - **c) Close** → only proposed after an analysis (a reason to close is needed): run the
     action **Close**, then go back to step 3 with the next issue.
   - **d) Comment** → run the action **Comment**. It can be run without a full analysis
     (e.g. to ask for the missing version and steps to reproduce), but run the analysis first
     when the answer needs one. Then display the same issue again with its choices.
   - **f) Fix** → run the action **Fix** (code the fix and open a PR). When the diagnosis
     is not established yet, run the "Process an issue" procedure first.
   - **n) Next** → go back to step 3 with the next issue.

   Keep the same letters even when a choice is not proposed, so that a letter always means the
   same choice. Whatever the other choices proposed are (even after an analysis oriented by the
   diagnosis), always display **n) Next** as the **last** choice of the list.
   There is no Stop choice: when the user asks to stop, go back to the initial branch
   if needed and give a short summary of the session (issues processed and actions done).
4. When the list is empty, say so and stop.


## Process an issue (analysis / triage)

1. Read the issue with its comments: `gh issue view N -R Dolibarr/dolibarr --comments`.
   Identify: the Dolibarr version used, the module, the steps to reproduce, the expected and
   actual behaviour, screenshots or logs. A report not written in English still has to be
   understood, but the public answer is in English.
2. Check the report is actionable: an issue must be in English, with the version used and the
   steps to reproduce. GitHub is not a support forum (questions are redirected to
   https://www.dolibarr.org/forum.php). When information is missing, the natural outcome is the
   action **Comment** asking for it.
3. Search for duplicates, in issues and in PRs, with keywords of the title, `--state all`:

   ```bash
   gh issue list -R Dolibarr/dolibarr --state all --limit 50 --search "KEYWORDS"
   gh pr list -R Dolibarr/dolibarr --state all --limit 50 --search "KEYWORDS"
   ```

   Also search the issue number itself: a PR whose title or description contains `Fix #N`
   already fixes it.
4. Find the related code in the local repository (`htdocs/<module>/...`) and check whether the
   bug still exists on `develop` and on the stable branch matching the reported version
   (`git fetch origin`, then `git show origin/BRANCH:FILE`).
   Check whether the bug is **already fixed in `develop`**: search the issue number and the
   involved code in the history of the involved files (`git log origin/develop -S'...' -- FILE`,
   `git log origin/develop --grep='#N' -- FILE`), and search a fixing PR
   (`gh pr list -R Dolibarr/dolibarr --state all --search "#N"`):
   - **not fixed in `develop`**: go on, and determine the target branch for a fix: oldest
     affected stable branch for a bug fix, `develop` for a new feature.
   - **already fixed in `develop`, including in the version reported by the author**: the
     natural outcome is to close the issue, giving the fixing version or the fixing PR.
   - **already fixed in `develop` but not in the affected stable branches**: the stable fix
     must be a backport of the develop fix (same code, so the branches stay consistent — see
     `skill-doli-process-pr`); a comment can give the develop fix and ask for such a backport.
5. Classify the issue (this drives the choice proposed at step 3 of the main loop):
   - **already fixed**: fixed in `develop` and in the versions newer than the one reported →
     close, with the fixing version or the fixing PR in the comment.
   - **bug confirmed**: still present in the core code → the fix and its target branch, or
     a comment describing the diagnosis.
   - **duplicate** → close, linking the original issue or the fixing PR.
   - **not a bug** (misuse, wrong configuration, external module or external tool) → close
     with the label `Bug invalid or external`.
   - **can not reproduce / works for me** → close with the label `Works for me / Can't reproduce`.
   - **information missing** → comment asking for the missing pieces.
   - **support question** → comment with the forum link, then close.
   - **feature request** → report it to the user: accepted features go to `develop`, refused
     ones are closed with the label `Won't be fixed/implemented`.
   - **security report** → never detail it publicly: warn the user and suggest the private
     channel (GitHub Security Advisory, security@dolibarr.org).
6. Report to the user: diagnosis, files and lines involved (`file:line`), whether the bug is
   already fixed on a more recent branch, the target branch for a fix, the classification and,
   when useful, a draft comment in English. Then propose again the choices for the same issue.


## Actions

### Comment (confirmation required)

1. Write a short comment in English: what was checked, what is missing or the answer to the
   question, and a suggested fix when there is one. For a security report, do not give the
   exploitation details in public.
2. Show the exact text to the user and wait for approval (the user can amend it).
3. Publish: `gh issue comment N -R Dolibarr/dolibarr --body-file FILE` (file in the scratchpad
   directory).
4. Display the same issue again with its choices.

### Close (the choice d) is the confirmation of the case, the exact comment text is approved before)

The comment of each case is written in English and shown to the user before being published.

```bash
gh issue comment N -R Dolibarr/dolibarr --body-file FILE
gh api -X POST repos/Dolibarr/dolibarr/issues/N/labels -f "labels[]=LABEL"
gh issue close N -R Dolibarr/dolibarr
```

- **Already fixed**: give the fixing version or the fixing PR/commit in the comment, so the
   author can check on a recent version. No label.
- **Duplicate**: link the original issue (or the fixing PR) and say the discussion continues
   there. No label.
- **Not a bug / invalid / external**: label `Bug invalid or external`; explain why (misuse,
   wrong configuration, external module or tool); when it is in fact a usage question, link the
   forum.
- **Works for me / can not reproduce**: label `Works for me / Can't reproduce`; say what was
   tested (version, steps) and invite the author to reopen with the missing information if the
   problem persists.
- **Won't be fixed / implemented**: label `Won't be fixed/implemented`; short reason (out of
   scope, no plan to implement).
- **Support question**: link https://www.dolibarr.org/forum.php and close, without label.

Report the result to the user, then go back to step 3 of the main loop with the next issue.

### Fix (confirmations required)

Follow the "Fix an issue yourself" workflow of `skill-doli-github`, respecting the rules of
`AGENTS.md` (minimal fix, no refactoring, Dolibarr wrappers, translations in `en_US` only...):

1. Make sure the working tree is clean (`git status`), then create a branch from the right base
   (no confirmation needed for the checkout): `git fetch origin` then
   `git checkout -b fix-issue-N origin/BRANCH` (oldest affected stable branch for a bug fix,
   `develop` for a new feature).
2. Code the fix, review it with `skill-doli-code-review`, and check it locally on the modified
   files:
   - `php -l FILE`
   - phpstan: `phpstan analyse --no-progress -a dev/build/phpstan/bootstrap_action.php FILES`
   - the `skill-doli-test-*` skills when tests apply.
3. Show the diff (`git diff`) and the commit message to the user and wait for approval.
   Commit message format: `FIX #N Short description`, with the AI agent line at the end of the
   description (e.g. `Co-Authored-By: ...`).
4. After approval only: push the branch and create the PR, following
   `.github/PULL_REQUEST_TEMPLATE.md`:
   - title: `FIX #N Short description` (short, max 70 chars),
   - description kept short (max 80 lines), containing `Fix #N` so the issue is closed
     automatically when the PR is merged, and the line
     `Submitted with <AI agent name> using AGENTS.md version <version>` (see `AGENTS.md`).
   - If the push over SSH is refused (`Permission denied (publickey)`), push over HTTPS with
     the credentials of `gh`:

     ```bash
     git -c credential.helper= -c credential.helper='!gh auth git-credential' push https://github.com/Dolibarr/dolibarr.git BRANCH:BRANCH
     ```
5. Go back to the initial branch: `git checkout BRANCH`.
6. Report the PR link to the user, then go back to step 3 of the main loop with the next issue.

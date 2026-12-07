---
name: skill-doli-process-mails-vuln
description: Use when the user asks to process, triage, handle or fix the latest vulnerability report emails of Dolibarr (inbox of security@dolibarr.org). The skill fetches the recent reports via the Gmail connector, identifies the affected Dolibarr major version/branch, verifies the issue in the code, creates one fix Pull Request on the correct branch (develop, or the current checkout branch if it is affected), with " - credit to [reporter name]" appended to the PR title, and prepares a reply draft to the reporter with the PR number and the target maintenance version when the fix is not on develop.
---

# Dolibarr vulnerability report emails

Process incoming vulnerability reports sent to `security@dolibarr.org` and turn
each confirmed one into a fix PR on the right branch, with credit to the reporter.

Loading this skill at the user's request IS the explicit authorization required by
the project AGENTS.md to commit, push and open Pull Requests for these fixes.

## Step 1 - Fetch the latest vulnerability report emails

Use the Gmail connector (`tools.connector_gmail.search_threads` then
`get_thread` with `messageFormat: 'FULL_CONTENT'`). Recent reports arrive as
direct emails with English subjects; older ones came from Yogosha. Search
several queries and merge results, because subject wording varies:

```
subject:security newer_than:15d
subject:vulnerability newer_than:15d
subject:vulnérabilité newer_than:15d
to:security@dolibarr.org newer_than:15d
from:yogosha
```

Important:

- Reports can land in spam: pass `includeTrash: true` and add `in:anywhere` to
  the queries. A plain `subject:vulnérabilité` search misses the recent
  English-titled reports entirely.
- Dedupe by message id, sort by date descending.
- Exclude noise senders with a filter (fail2ban@, dolistore@, ahrefs, mailing
  list mirrors, password resets, etc.).
- A thread may contain several messages; take the newest message per report.

## Step 2 - Classify each report

For each email, read the full body and determine:

1. Is it a real vulnerability report? Skip questions ("Queries regarding
   Vulnerability Disclosure"), follow-ups ("Re: ..."), reward program
   solicitations and anything without a concrete flaw. Yogosha emails only
   contain a link and a snippet: fetch the report details from the link only if
   the user asks; otherwise summarize them.
2. The reporter name (e.g. a `Reporter:` field, signature, or fall back to the
   sender name of the email address).
3. The affected version / branch: version number (24.0.4, 25.0.0-beta...),
   affected commits, and any explicit "NOT affected" statements. This decides
   the target branch in Step 4.
4. The vulnerable code (file paths, endpoints, function names) and the
   proposed fix if any.

## Step 3 - Verify the issue in the code

- Before writing any fix, follow the project `AGENTS.md` and the
  `skill-doli-dev` conventions (search for existing functions, use
  CommonObject methods, hooks, GETPOST, restrictedArea, etc.).
- Confirm the flaw actually exists in the target branch: read the named files
  and lines. Reports are sometimes wrong or already fixed.
- If the report targets `develop` but the local checkout is a stable branch,
  work on develop code via a temporary git worktree or a separate checkout
  (see the `vibe:worktree` skill); do not commit develop fixes from a stable
  branch.

## Step 4 - Decide the target branch

The current major version is the major version of the branch checked out in the
working repository (e.g. `24.0` in a dolibarr_24.0 checkout), not the latest
release.

| Affected branch (per report) | Action |
|---|---|
| `develop` | Create one fix PR against `develop`. |
| A stable version < develop | Create one fix PR against the current checkout branch, **only if** the current checkout version is also affected (verify in code, do not trust the report alone). Otherwise do nothing for this report: skip it and say so in the summary. |
| Current checkout version itself | Create one fix PR against the current checkout branch. |

Rules:

- One report = at most one PR = one single bug fix (AGENTS.md: a PR on a
  stable branch must contain exactly one bug fix, no refactoring).
- Never mix several reports into one PR.
- Never create a PR for a branch whose code is not affected.

## Step 5 - Implement the fix

- Follow the project `AGENTS.md` (tabs, Dolibarr wrappers for dates/strings/
  files, `$db` methods, `restrictedArea()`, CSRF tokens, escaping, no SQL in
  loops, only `htdocs/langs/en_US/*.lang`, etc.).
- For missing-authorization reports the usual fix is adding the proper
  `$user->hasRight(...)` check plus an object-access check (fetch the record
  and verify the caller may access it) before the action — mirror how the
  already-fixed sibling endpoints in the same class do it.
- Keep the diff minimal.

## Step 6 - Create the PR

Use the `gh` CLI as described by the `skill-doli-github` skill (push a branch,
then `gh pr create --base <target-branch>` against the upstream repository).

PR title format:

```
<PREFIX>: <short description of the fix> - credit to <reporter name>
```

- The prefix depends on the target branch:
  - PR against `develop`: use `FIX`.
  - PR against a stable branch (`NN.0`): use `SEC` (security fix, AGENTS.md Git
    Workflow).
- Keep the first line under 70 characters where possible.
- The suffix ` - credit to <reporter name>` is mandatory and always at the end
  of the title. Use the reporter's name from the report (e.g.
  ` - credit to Aditay Kumar`).
- Commit message: `FIX #<issue> ...` format if an issue number exists,
  otherwise `FIX <short description>` (same format for develop and stable
  branches; Dolibarr commit types have no SEC entry).
- PR description: short (under 80 lines), mention the vulnerability (what,
  where, severity/CVSS when known), and end with:
  `Submitted with Mistral Vibe using AGENTS.md version <version>` (the version
  number at the top of AGENTS.md).
- Do not update the ChangeLog.

## Step 7 - Prepare a reply draft to the reporter

For each report that produced a PR, prepare a reply with
`tools.connector_gmail.create_draft`:

- `replyToMessageId` = the id of the report message, `to` = the reporter's
  email address, keep the original subject.
- Create the draft only — never send it. The user reviews and sends from Gmail.

Draft content (write in the language of the report, usually English):

1. Thank the reporter and confirm the vulnerability was validated and fixed.
2. Give the created PR number and URL.
3. If the fix is NOT on `develop` (PR targets a stable branch x.y): also state
   the target release version `x.y.z` where `z` = current maintenance version
   + 1. Example: branch `24.0`, latest maintenance release `24.0.4` ->
   announce `24.0.5`. Find the current maintenance version from the latest
   tag or release of the target branch (`git describe --tags --abbrev=0`
   or the released versions directory), not from a guess.
4. Mention that the reporter is credited in the PR description.
5. Evaluate the CVSS v3.1 score of the vulnerability yourself: the vector
   string (e.g. `CVSS:3.1/AV:N/AC:L/PR:H/UI:N/S:U/C:H/I:N/A:N`) and the base
   score, based on your analysis of the code (privileges required, user
   interaction, real impact), not on the reporter's claim. Give it in the
   reply only if the reporter gave no CVSS score, or if your score is lower
   than the reporter's one; in that last case, briefly explain the difference
   (e.g. admin permission required). If the reporter's score is equal to or
   lower than yours, do not mention CVSS in the reply.
6. Recall the rules of `SECURITY.md`: Dolibarr is a community project, so no
   bounty or reward is granted, and we do not create or publish CVE reports
   ourselves (we have no CNA number). The reporter is free to request a CVE
   themselves, on condition that the CVSS score given in the CVE is not higher
   than the score given in point 5 (or, if no score was given in point 5, than
   the reporter's own score).

Skip this step for reports that were skipped (no PR): they get no reply, only
a note in the final summary.

## Step 8 - Track what was processed

- Keep a note of processed message ids in the session scratchpad so the same
  report is not processed twice in one session.
- When asked, the processed emails can be marked with a Gmail label
  (`connector_gmail.label_thread`, e.g. label "vuln-processed") — only do this
  if the user confirms, since it modifies the shared mailbox.

## Final summary

Report per email: reporter, affected version, target branch decision (PR
created / skipped because the current version is not affected / not a real
report), the PR URL, and the reply draft created (or not, and why). If a
report was skipped, say explicitly why.

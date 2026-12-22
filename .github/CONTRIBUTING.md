How to contribute to Dolibarr
=============================

# Submit a Bug report or a Feature request

<a name="not-a-support-forum"></a>*Note*: **GitHub Issues is not a support forum.**  
If you have questions about Dolibarr or need help on using the software, please use [the forums](https://www.dolibarr.org/forum.php). Forums exist in different languages.

Issues to inform about a bug in a release (stable branch) or to requests for a new feature, are managed on [GitHub](https://github.com/Dolibarr/dolibarr/issues).
Default **language here is English**. So please prepare your contributions in English (we recommend using an online translation service if you don't speak English).

1. Please [use the search engine](https://help.github.com/articles/searching-issues) to check if anyone else has already reported your issue.
2. [Create an issue](https://help.github.com/articles/creating-an-issue). Choose an appropriate title. Prepend appropriately with Bug or Feature Request.
3. Follow the report templates defined into .github/ISSUE_TEMPLATE (look at  /htdocs/admin/system/dolibarr.php  and check if you are using the latest version). An issue that does not follow one of these templates (Bug report, Feature request, or Discussion sheet for a subject that needs a large discussion before any development) is closed automatically.
4. Write a report with as much detail as possible (Use [screenshots](https://help.github.com/articles/issue-attachments) and provide logging and debugging information whenever possible).
5. One report per issue. If you have several issues, please create several reports.
6. IMPORTANT: Report the process to reproduce the bug.
7. **Check your Message at Preview before submitting.**

Note also that, to fight against excessive AI reports, there is a quota of bug reports per user (defined into the CI):
- 5 bug reports created during the last 24 hours (rolling window; all bug reports are counted, whatever their state, security reports excluded).

This quota is checked for the author of the issue only (bot accounts and maintainers are excluded). A bug report that exceeds the quota is closed automatically with the label "Bug quota exceeded".
Any violation of this quota is a breach of the rules of the project, and may lead to the blocking of your account.

Submitting bug reports in bursts (many of them submitted within a short time, typically by a script or an AI agent) is also forbidden, even below this quota, and may lead to the blocking of your account too.
If you use AI to find bugs, please concentrate your usage on submitting FIX pull requests for bugs already reported, rather than submitting additional automated reports not confirmed by a real user.



<a name="code"></a>

# Submit code

This process describes how a Developer can submit code to the project so it can be analyzed and validated by the PR Maintainer (we call this a Pull Request).

Definition:
- The Developer: is the human knowing the development language of the application that wants to change some part of the code by modifying the sources of the project.
- The PR Maintainer: is the human knowing the development language and code who checks that the code submitted for approbation is correct to validate it, in other words, the PR Maintainer is the approbator of commits. 
- The Release Maintainer: is the human that validates that a freeze/beta version is ok to be released officially as a stable version.


## Basic workflow

As the Developer:

1. Check you agree with the terms of the [DCO - Developer's Certificate of Origin](https://github.com/Dolibarr/dolibarr/blob/develop/DCO)
2. [Fork](https://help.github.com/articles/fork-a-repo) the [GitHub repository](https://github.com/Dolibarr/dolibarr).
3. Clone your fork.
4. Choose a branch(See the [Branches](#branches) section below).
5. Read our developer documentation on the [Dolibarr Wiki](https://wiki.dolibarr.org/index.php?title=Developer_documentation).
6. Prepare your environment if you are using IA: Create a symlink AGENTS.md to the .agents/AGENTS.md file in root repository directory. Create a symlink with name of your IA setup dir (.claude, .vibe, ...) to the directory .agents. Create also a symlink with the name of the ignore file of your IA (.claudeignore, .vibeignore, ...) to the file .agentsignore. These symlinks are mandatory: without them, your IA does not read the Dolibarr rules for IA and your contribution will not comply with them.
7. Commit your changes - follow rules of [Commits](#commits).
8. Make your pull requests - follow rules of [Pull Requests](#pull-requests). See also [Make a pull request](https://help.github.com/articles/creating-a-pull-request).

As a consequence of point 6, Pull Requests submitted by a web AI agent (an AI chat or an online AI service that generates code or PRs from a browser) are not accepted, when this agent is not a harness able to load and follow the file `.agents/AGENTS.md` and the skills of the directory `.agents/skills` of your local clone. Such tools do not read the Dolibarr rules for AI, so the code they produce does not comply with them.

If you are using AI, the following IA models are recommended:
- Mistral 5 Flash (the best efficiency / price) -- Recommendation #1
- GLM 5.3+ (good efficiency / price),
- Claude Opus 5.5+ (good efficiency / bad price),
- Lumo 2.0 Max+

The following IA models are forbidden due to too bad results (PR may be closed automatically):
- Codex GPT-5.6

Do not use the "flash" models or other cheap models: the code they produce does not reach the quality expected by the project.

When AI is used, commit messages and pull request descriptions must identify the AI agent name and the exact AI model name. For commits, add this information to the "Generated by" or "Co-authored-by:" line. For pull requests, use a line like `Submitted with <AI agent name> (<AI model name>) using AGENTS.md version <version>`. If the model name is unknown, ask the user "Which AI model was used?" before committing or submitting; do not guess.

If a CI error is thrown, the developer must fix it (The maintainer will not process it). This is true even if the CI error is reported an another line of code than the one you modified. This is the principle of solidarity of Dolibarr project.

If a conflict is reported (so PR is not mergeable, status "Mergeable" appear on the PR itself), the developer must fix it too, also if the conflict is not the fault of yourself. Again the principle of solidarity rules.

Note also that, to fight against excessive AI reports, there are quotas of PR per user (defined into the CI):
- 10 PR created during the last 24 hours (rolling window; all PR are counted, whatever their state, drafts included),
- 10 other open PR with a CI error (fix or close your PR in error before submitting a new one),
- 10 open draft PR.

These quotas are checked for the author of the PR only, whoever the authors of its commits are. A PR that exceeds a quota is closed automatically with the label "PR quota exceeded".
Any violation of these quotas is a breach of the rules of the project, and may lead to the blocking of your account.

Sending pull requests or commits in bursts (many of them submitted or pushed within a short time, typically by a script or an AI agent) is also forbidden, even below these quotas, and may lead to the blocking of your account too.


As the PR Maintainer:

8. The PR Maintainer will check and decide if he approves or not the commits. During this step, the PR Maintainer can modify your own code to make it valid for approbation or ask you to make the change yourself. For this the PR Maintainer may add commits to a PR. Depending on the tools used (can be done from github directly or from an IDE), such commits may be done directly after validating your PR (for example to complete it).

As the Release Maintainer:

9. A tag will be added to take a snapshot of the code with all the changes approved by PR Maintainers, when ready to do a release.


Note: Maintainers of a branch can directly commit to the project (in their branch) without a PR. Of course anyone can check commit history and comment!


<span id="branches" name="branches"></span>

## Branches

Unless you're fixing a bug, all pull requests should be made against the *develop* branch.

If you're fixing a simple bug, it is preferred that you make a Pull Request against the stable or develop version.

If you're fixing a critical bug, it is preferred that you make a Pull request against the oldest version affected or detected (but only for critical bugs).
First check that the bug is not already fixed in a more recent version and if yes, backport it by doing a cherry-pick instead of rewriting it. A bug fix PR that is not a backport of a commit already merged in a
more recent version will be refused.

Pull Requests on old branches are still going to be merged and propagated into newer versions (so please make a Pull Request on an old version only for very critical bugs of official features, like security or data integrity). 
If it is not a visible bug, if it is not enough critical, of it is related to a hidden feature, PR not on develop branch may be refused.


## General rules

- As the Developer, please don't edit the ChangeLog file. This file is generated from all commit messages during the release process by the Project releaser.

- As the Developer: Do not submit changes into files xx_XX/afile.lang. They are language files and are updated/synced automatically from Transifex. If you need to add a new language file, just add it for the en_US language.

- As the Developer: For code contribution on stable branches (non develop), PR must contains 1 and only 1 bug fix at once.

- As the Release Maintainer: The Release Maintainer will decide to make a new release as soon as the planning of the release is reached and the code in the branch to release reach the status of "No more known serious bugs". 


<a name="commits"></a>

## Commits messages

Use clear commit messages with the following structure:

```plaintext
[KEYWORD] [ISSUENUM] TITLE

LONGDESC
```

We provide a [gitmessage](/dev/setup/git/gitmessage) file to help you fit the template.

You can add it to your git configuration using:
```
git config --local commit.template dev/setup/git/gitmessage
```

with

### KEYWORD

In uppercase if you want to have the log comment appears into the generated ChangeLog file.

The keyword can be omitted only if your commit does not fit in any of the following categories:

- Fix/FIX:     for a bug fix
- Close/CLOSE: for closing a referenced feature request
- New/NEW:     for an unreferenced new feature (Opening a feature request and using close is preferred)
- Perf/PERF:   for a performance enhancement
- Doc/DOC:     for documentation
- Qual/QUAL:   for quality code enhancement or re-engineering
- Uxui/UXUI:   for a user interface or user experience enhancement
- Sec/SEC:     for a security vulnerability fix

### ISSUENUM

This is a number in the form of a # followed by the GitHub issue number, if your commit fixes a referenced bug or feature request.


### TITLE

Desc is a short description of the commit content (ideally less than 80 characters).
If fix a bug in an old version already fixed in a more recent version, please mention `backport of` followed by the commit ID you backport.

### LONGDESC

- A long description of the commit content.
- You can really go to town here and explain in depth what you've been doing. This section can span multiple lines.
- Feel free to express technical details, use cases or anything relevant to the current commit.
- If your PR is a change on interface, you MUST also paste a screenshot showing the new screen.

### Examples
<pre>
FIX|Fix #456 Short description (where #456 is number of bug fix, if an issue ID exists, or #xxx456 with xxx as the name of the VDP platform in lower case for security issues. The "Fix" must be in upper case to appear into ChangeLog)
or
CLOSE|Close #456 Short description (where #456 is number of feature request, if it exists. The "Close" must be in upper case to appear into ChangeLog)
or
NEW|New|QUAL|Qual|PERF|Perf|UXUI|Uxui Short description (In upper case to appear into ChangeLog, use this if you add a feature not tracked, otherwise use CLOSE #xxx)
or
Short description (only when the commit is not introducing a feature nor closing a bug)

Long description (Can span across multiple lines).
</pre>


## Pull Requests (PR)

Pull Request (PR) process is the process to submit a change (enhancement, bug fix, ...) into the code of the project. There is some rules to know and
a process to follow to optimize the chance to have PRs merged efficiently...

### Atomic PR

A PR must be atomic. 

It means it must contains the lower possible changes for 1 need (1 bug fix or 1 new feature) without breaking usability of code. If a PR can be split into several PRs, it often means your PR is NOT atomic. For PR on maintenance versions, the modified code must be as low as possible and only the absolutely necessary changes are allowed (You must have the number of lines modified as low as possible to have the visible bug fixed (no refactoring, no perf, no quality, no renaming must be joined). 
This allow to reduce to the maximum the number of future conflicts (so the number of regressions) when merging fixes into higher version to reduce the time of any future impact analysis.
WARNING: AI IS OFTEN DOING NON ATOMIC PR AND NON ATOMIC PR WILL BE REJECTED, SO BE CAREFULL IF USING AI.
If your PR contains more than 10 files, it is not an atomic PR. 

### Submit a sample first

When submitting code changes with similar patterns in different files in a PR, first try to submit a first one for one file. 
If first PR is accepted, you could reproduce it for more files but do not try to send all PR before the first one is accepted.

### Description of PR
 
When submitting a pull request, use same rule as [Commits](#commits) for the message. 
If your pull request only contains 1 commit, GitHub will be smart enough to fill it for you. Otherwise, please be a bit verbose about what you're providing.

When creating your Pull Request, make sure the option **"Allow edits from maintainers"** is checked (this is the default on GitHub, but check it manually if your tool does not set it). This allows the PR Maintainer to push fixes directly into your PR branch, so it can be integrated faster instead of being closed.

A screenshot is mandatory for any PR of change/addition related to the User Interface. The CI detects the PRs that change the User Interface (title starting with UXUI or modification of UI files like .tpl, .css, .js, ...) and refuses the PR if no screenshot is found into the description or the comments. If your PR modifies UI files but has no visual effect, add "No visual change" into the title of the PR to skip this check.

### CI checks

Your Pull Request (PR) must pass the Continuous Integration checks and code quality checks.

### Change on translation files

Never include changes on non en_US files:Translation are managed by transifex and files for local languages are erased during synchronization with Transifex.
Only maintainers car push change on non en_US files (for the transifex synchronization process).

### PR that need pre-approbation

Some code changes need a prior approbation:

If you want to include a new external library (into htdocs/includes directory), please contact the core project manager first (mention @dolibarr-jedi in your issue) to see if such a library can be accepted.

### Database structure changes

Never mix changes database structure with code on PHP/JS code:
If you add new tables or fields, you MUST first submit a standalone PR with the data structure changes you plan to add/modify (and only data structure changes). 
Start development only once this data structure has been accepted.

### PR status

Once a PR has been submitted, you may need to wait for its integration. It is common that the project leader let the PR open for a long delay to allow every developer discuss about the PR (A label is added in such a case).

If the label of PR start with "Draft" or "WIP" (Work In Progress), it will not be analyzed for merging until you change the label of the PR (but it can be analyzed for discussion).

If your PR has errors reported by the Continuous Integration Platform, it means your PR is not valid and nothing will be done with it. It will be kept open to allow developers to fix this, or it may be closed several months later. Don't expect anything on your PR if you have such errors, you MUST first fix the Continuous Integration error to have it taken into consideration.

If the PR is valid, and is kept open for a long time, a tag will also be added on the PR to describe the status of your PR and why the PR is kept open. By putting your mouse on the tag, you will get a full explanation of the tag/status that explains why your PR has not been integrated yet.
In most cases, it gives you information of things you have to do to have the PR taken into consideration (for example a change is requested, a conflict is expected to be solved, some questions were asked). If you have a yellow, red flag of purple flag, don't expect to have your PR validated. You must first provide the answer the tag asks you. The majority of open PRs are waiting an action of the author of the PR.

Statistics on Dolibarr project shows that 95% of submitted PRs are reviewed and tagged. Average answer delay is also one of the best among Open source projects (just few days before having the Answer Tag set). This is one of the most important ratio of answered PRs in Open Source world for a major project. Don't expect the core team to reach 100%. 
A so high ratio is very rare on a so popular project and with the increasing popularity of Dolibarr, this ratio will probably decrease in future to a more common level.


# Resources

Global documentation
--------------------

The project's documentation is maintained on the [Wiki](https://wiki.dolibarr.org/index.php).

*Note*: to help prevent spam, you need to create an account before being able to edit. Everybody is welcome to contribute to its content.


Developer documentation
-----------------------

[Developer documentation](https://wiki.dolibarr.org/index.php/Developer_documentation)


Translations
------------

The source language (en_US) is maintained in the repository.

All other translations are managed online at [Transifex](https://explore.transifex.com/dolibarr-association/).

Translations done on transifex are available in the next major release.

Note: Sometimes, the source text (English) is modified. In such a case, the translation is reset. Transifex assumes that if the original source
has changed, the translation is surely no more correct so must be done again. But old translation is not lost and you can use the tab "History"
to retrieve all old translations of a source text and restore the translation in one click with no need to retranslate it if there is no need to.

[Translator documentation](https://wiki.dolibarr.org/index.php/Translator_documentation)



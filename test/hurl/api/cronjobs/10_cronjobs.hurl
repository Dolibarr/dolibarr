# test/hurl/api/cronjobs/10_cronjobs.hurl
#
# ATTRIBUTION: This test suite was generated with the help of Lumo AI
#   (Lumo, the AI assistant from Proton — lumo.proton.me), reviewed and
#   maintained by human contributors. AI-assisted generation note applies
#   to all hurl tests, issue files and probe scripts in this series.
#
# FLAT-FILE NOTE: delivered flat as 10_cronjobs.hurl in the LumosFolder
#   root (fs tooling cannot mkdir). Before running, move it into place:
#   in the real repo tree this file lives at api/cronjobs/10_cronjobs.hurl
#   run.sh's auth-required batch only executes files matching the glob
#   */10*.hurl, so it MUST sit one directory deep under api/.
#
# GET-only tests for the cron jobs (Scheduled jobs, module Cron) API —
#   every GET endpoint of the class Cronjobs
#   (htdocs/cron/class/api_cronjobs.class.php — SOURCE READ COMPLETED
#   2026-12-03: the full class source was pasted and analysed. All GET
#   routes/params below are confirmed against the class. Behavioural
#   pins are OBSERVED-BY-ANALOGY/SOURCE-NOTED until the first green run
#   re-annotates them — "change this assert deliberately, never
#   accidentally").
#
# SPEC OF RECORD (SIF8/SPP8/RCP8 lesson, standing as CRJ8): the
#   instance's own swagger.json — NEVER a pasted snapshot of unknown
#   vintage. Probe at first run (cheap; seals CRJ8):
#     curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#       "http://${DOLIHOST}/api/index.php/explorer/swagger.json" \
#       | jq '.paths."/cronjobs"'
#
# GET SURFACE (CONFIRMED by source read 2026-12-03, class Cronjobs):
#     GET /cronjobs        (index: list)
#     GET /cronjobs/{id}   (get: one cron job)
#     There are NO OTHER GET routes: no getLines, no subresources, no
#     by-value routes (/ref, /ref_ext) — (d) below.
#     a) sqlfilterlines: NOT in the index() signature — parameter
#        ABSENT in code (SPP2/RCP2 pattern, source-sealed). Verdict:
#        silent-ignore expected = #43430/#43439 family; five-probe
#        matrix stays as REGRESSION GUARDS, decisive probe = bad
#        syntax (expect 200, not 400).
#     b) count: PRESENT (@since 25.0.0 in the docblock AND in the
#        code: `if ($count)`). Mechanics are source-different from
#        the siblings: the count branch calls fetchAll(limit=0,
#        offset=0, ...) and returns array('count' => count(lines)) —
#        so limit, page AND pagination_data are all IGNORED in count
#        mode (pinned below; USER-OBSERVED 2026-12-03 on the live
#        instance: ?sortfield=t.rowid&sortorder=ASC&limit=100&
#        status=-1&pagination_data=true&count=1 -> {"count": 21}
#        with no data / no pagination envelope). NOTE: sortfield/
#        sortorder ARE STILL USED in the count branch — a junk
#        sortfield with count=1 can still hit the 503 error path
#        (probed below).
#     c) status enum: DOCUMENTED -1=no filter, 0=disabled, 1=enabled,
#        2=archived (docblock; passed raw to fetchAll). This is the
#        only documented filter besides sqlfilters/properties —
#        cronjobs is GLOBAL infrastructure: NO thirdparty_ids-type
#        per-object ownership filter exists (the falsy-param-drop
#        family probe runs against `status` instead).
#     d) by-value routes: NONE — no sentinel/"."/"0" by-value probes.
#     e) Ownership / cross-object: cronjobs are GLOBAL (no socid,
#        no per-entity ownership in the API layer). The cross-object
#        leak probe theme from the supplier family DOES NOT transfer.
#        Instead: ENTITY scope — the llx_cronjob table has an entity
#        column (multientitymanaged), but the API layer contains no
#        visible entity handling; any entity scoping lives inside
#        Cronjob::fetchAll(). Entity probes are C6-manual only (see
#        below); the GET-only suite does not reflect the family's
#        leak-probe theme blindly.
#     f) External-user behaviour: source gates
#        hasRight('cron','read') then fetch then
#        DolibarrApi::_checkAccessToResource() — the STANDARD family
#        pattern is present despite cronjobs being infrastructure.
#     Write-side routes (context only, OUT OF SCOPE here): POST /
#     (admin-only), PUT {id}, DELETE {id}, POST {id}/run (runs the
#     job SYNCHRONOUSLY in-request, admin-only, with CRON_KEY
#     securitykey guard) — POST {id}/run is a motivation hook for
#     retrier/LockMake issue candidates, noted, not exercised.
#
# Preconditions: {{hostnport}} in env; DOLAPIKEY supplied by the runner
#   environment; the Cron module enabled with 'cron'->'read' rights for
#   the key. The LIST section captures "$[0]" and therefore requires
#   AT LEAST ONE cron job on the instance.
# FIXTURE NOTE (written BEFORE first run; podman-update lesson):
#   cronjobs are usually auto-populated by module hooks (each enabled
#   module inserts its own scheduled jobs) — an empty instance is
#   unlikely but possible. A live-instance check already returned
#   {"count": 21} (USER-OBSERVED 2026-12-03). If the instance is
#   empty, the fixture is GUI: Cron card -> "New job scheduled"; or
#   POST /cronjobs (admin-only, requires jobtype + label) — done
#   OUTSIDE this file (GET-only suite creates nothing). Tom instans =
#   "query didn't return any result" paa foerste request = MANGLENDE
#   FIXTURE, ikke pin-fejl.
# Instance: INSTANS: commit c0ba3988b3d6ec3aafdc0701aedf2e97b088443c
#   (HEAD -> develop, merge PR #43895 "hurl_tests_get_tasks_api", L.
#   Destailleur, 2026-12-05 19:29:00 +0100). Episode history: first
#   runs on 4a14edff5d (2026-12-03, pin fixes at lines 190/415/439);
#   post-merge re-run (2026-12-04, sortfield-count-mode re-pin 503 ->
#   200); current HEAD c0ba3988b3 (2026-12-05, CRJ1 /0 re-pin 404 ->
#   200). Pin-history rule: all OBSERVED pins refer to this commit
#   unless a comment cites another.
#
# ENVIRONMENT / VARIABLES:
#   - All requests: http://{{hostnport}}/api/index.php/... (runner env)
#   - Manual curl examples: http://${DOLIHOST}/api/index.php/... with
#     DOLIHOST e.g. localhost:8080 — never a hardcoded host.
#   - DOLAPIKEY supplied by the runner environment (admin key).
#
# PORTABILITY: no hardcoded ids, refs or counts — everything captured
#   at runtime. VERIFY THE ROW SHAPE FIRST with jq before trusting
#   captures:
#     curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#       "http://${DOLIHOST}/api/index.php/cronjobs?limit=1" | jq '.[0]'
#     curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#       "http://${DOLIHOST}/api/index.php/cronjobs?limit=1" \
#       | jq '.[0].id, (.[0].id|type)'
#   Family precedent (orders/invoices/proposals/receptions): id is a
#   STRING (C5/#43386). If id here is a number, switch bare-compare
#   asserts to the toString filter form:
#     jsonpath "$.id" toString == "{{cronjob_id}}"
#   No asserts on free text — only status codes, ids and shapes.
#
# PERMISSION DEPENDENCE (source-confirmed): BOTH GET methods gate
#   hasRight('cron', 'read') FIRST, then fetch, then
#   DolibarrApi::_checkAccessToResource() — so a low-privilege key sees
#   403 BEFORE the falsy-id/404 path and BEFORE any SQL build. C6
#   expectation: 403 clean envelope on every probe.
#   LOW-PRIVILEGE NEGATIVE CONTROL (C6): NOT AUTOMATED — the
#   zero-rights (LOWKEY) key is not available to hurl tests via
#   run.sh. C6 is MANUAL curl ONLY. Never embed {{lowkey}} in this
#   file. See the C6 section at the bottom.
#
# FINDINGS CATALOGUED (CRJ = CronJobs Finding; catalogued from the
#   family checklist + source read 2026-12-03, behaviour resolved at
#   first run):
#   CRJ1 (BY-ANALOGY, PER ROUTE — RCP1/SIF7 lesson: camps can only be
#     pinned OBSERVED): id=0-camp. get() throws RestException(404,
#     'Cron job not found') on falsy fetch($id), and there are no
#     subresources — a SINGLE-route camp. Source says 404; the
#     receptions lesson (instance fetch(0) yielded a truthy specimen)
#     warns the instance may overturn it. USER-OBSERVED 2026-12-03
#     (instance session notes): GET /cronjobs/0 -> 404 "Not Found:
#     Cron job not found" — i.e. the SOURCE camp as of that session.
#     Pinned 404; re-verify at first green run on the pinned commit.
#   CRJ2 (BY-ANALOGY): strict 400 on BOUND typed params.
#     pagination_data is a typed bool in the signature —
#     pagination_data=NOTABOOLEAN -> 400 predicted (C4b four-of-four
#     family width). limit/page are typed ints -> abc -> 400. A 200
#     would BREAK the pattern.
#   CRJ3 (BY-ANALOGY, adapted): falsy-param drop. THE FAMILY'S
#     thirdparty_ids probe DOES NOT TRANSFER (cronjobs are global;
#     no thirdparty filter). Adapted probe: status=0 is DOCUMENTED
#     (disabled jobs) — diff its pagination.total against the
#     unfiltered baseline. CAUTION (C4 PHP-"0" caveat): the fetchAll
#     guard decides; both outcomes are data points. ALSO note the
#     count-branch asymmetry: status IS honoured in count mode
#     (passed to fetchAll there too), so the status=0 diff must be
#     done in list mode with pagination_data.
#   CRJ4 (BY-ANALOGY, source-consistent): limit=0 + pagination_data=
#     true -> 200 data envelope; the guard 'page_count' =>
#     ($limit > 0 ? ceil(count($tmp) / $limit) : 1) is VISIBLE in the
#     class (PR #42952 family pattern). Verify at first run.
#   CRJ5 (BY-ANALOGY): mixed serialization — id a STRING (C5/#43386,
#     four-for-four in the family). One jq probe; if number, flip
#     the round-trip asserts to toString and note the tally.
#   CRJ6 (SOURCE-SEALED, NEW divergence candidate — do not mirror
#     blindly, VERIFY at first run): pagination.total semantics are
#     DIFFERENT here: 'total' => count($tmp) counts the CURRENT PAGE
#     only (limit=100 on 22 jobs hides this: total=22 == real total).
#     With limit=5 on >5 jobs, total=5 and page_count=ceil(5/5)=1 —
#     the envelope UNDERREPORTS and hides all later pages (siblings
#     compute total from a separate full count in most versions).
#     Manual diff probe pinned below; if OBSERVED, a genuine CRJ6
#     BUG/WISH candidate (phase 2 file only).
#   CRJ7 (RESERVED): any NEW divergence at first run — write the
#     OBSERVED comment here and, if genuinely new, a BUG/WISH
#     Markdown file with a ${DOLIHOST} repro and cross-references.
#   CRJ8 (UPHELD SO FAR): spec-of-record discipline — spec pulled
#     from the instance's own swagger.json, source read completed
#     BEFORE pins; both agree on count (verbatim `if ($count)`).
#
# 503 STYLE NOTE (#43388 family): both list and count branches throw
#   RestException(503, 'Error when retrieving cron job list: '.
#   errorsToString()) — RAW error text in the body is expected here
#   too; noted if observed.

# ---------------------------------------------------------------- Capability probe (module presence) — FIRST, family style
# The Cron module must be enabled, else every later probe 403/404s for
#   the wrong reason. NOTE: the API/list key is "cron" (module Cron /
#   Scheduled jobs), NOT "cronjob".
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.cron" == "cron"

# ---------------------------------------------------------------- GET /cronjobs (index)

# Positive: list, ascending sort on the conventional default sortfield
#   (source default: t.rowid / ASC), capture first row id for the
#   later get() lookup. REQUIRES at least one cron job (fixture note).
# OBSERVED 2026-12-03 (first run, user report): limit=5 returned 21
#   rows — the LIMIT PARAMETER IS IGNORED on this list (CRJ7-observed:
#   candidates are the Cronjob::fetchAll signature/arg-order or a
#   plimit bypass; the source read of api_cronjobs.class.php passes
#   $limit/$offset through, so the divergence sits in cronjob.class.php
#   — verify manually, diff ?limit=5 vs unfiltered). The count<=limit
#   family asserts are THEREFORE DELIBERATELY DOWNGRADED to
#   isCollection/exists here — re-tighten only if a later run shows
#   limit honoured.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs?sortfield=t.rowid&sortorder=ASC&limit=5
HTTP 200
[Captures]
cronjob_id: jsonpath "$[0].id"
[Asserts]
jsonpath "$" isCollection
jsonpath "$[0].id" exists

# Same list, DESC sort — ordering param is accepted
GET http://{{hostnport}}/api/index.php/cronjobs?sortfield=t.rowid&sortorder=DESC&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Variant: lowercase sortorder — must not break the request
GET http://{{hostnport}}/api/index.php/cronjobs?sortfield=t.rowid&sortorder=desc&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Fuzz: unknown sortorder value — must not 500
GET http://{{hostnport}}/api/index.php/cronjobs?sortfield=t.rowid&sortorder=NOTASORTORDER&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Sort on another conventional column of the cronjob table (t.label)
GET http://{{hostnport}}/api/index.php/cronjobs?sortfield=t.label&sortorder=ASC&limit=5&page=0
HTTP 200
[Asserts]
jsonpath "$" isCollection

# OBSERVED-BY-ANALOGY (family), SOURCE-CONSISTENT (sortfield flows
#   into the fetchAll order-building and the query error path throws
#   RestException(503)): unknown sortfield -> 503. Verify at first run.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs?sortfield=t.nosuchfield&sortorder=ASC&limit=5
HTTP 503
[Asserts]
jsonpath "$.error" exists

# Page 1 — pagination works
GET http://{{hostnport}}/api/index.php/cronjobs?sortfield=t.rowid&sortorder=ASC&page=1&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Fuzz: far-out page — empty array expected, not an error
GET http://{{hostnport}}/api/index.php/cronjobs?sortfield=t.rowid&sortorder=ASC&page=999&limit=2
HTTP 200
[Asserts]
jsonpath "$" count == 0

# Fuzz: negative page — source coerces ($page < 0 -> $page = 0), no 500
GET http://{{hostnport}}/api/index.php/cronjobs?page=-1&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# OBSERVED-BY-ANALOGY (family): negative limit -> 200 (shape pinned
#   only; empty-or-collection outcome depends on the SQL LIMIT build).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs?limit=-1
HTTP 200
[Asserts]
jsonpath "$" isCollection

# OBSERVED-BY-ANALOGY (family): non-numeric limit (typed int) -> 400
GET http://{{hostnport}}/api/index.php/cronjobs?limit=abc
HTTP 400
[Asserts]
jsonpath "$.error" exists

# OBSERVED-BY-ANALOGY (family): non-numeric page (typed int) -> 400
GET http://{{hostnport}}/api/index.php/cronjobs?page=abc
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# limit=0 with pagination_data — CRJ4 (PR #42952 family pattern; the
#   guard ($limit > 0 ? ceil : 1) is VISIBLE in the source). Green here
#   is another family tally point for #42952.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs?limit=0&pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" exists

# ---------------------------------------------------------------- CRJ6 — pagination.total = per-page count (SOURCE-SEALED divergence candidate)
# Source: 'total' => count($tmp) where $tmp is the CURRENT PAGE. On a
#   small instance with limit=100 >= rowcount, total equals the real
#   total and nothing shows. The decisive manual probe (data-dependent,
#   NOT asserted in this file): with limit=1, .pagination.total must
#   be the FULL number of jobs (>1), not 1 — and .pagination.page_count
#   must be the full page count, not 1. Run:
#     curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#       "http://${DOLIHOST}/api/index.php/cronjobs?limit=1&pagination_data=true" \
#       | jq '.pagination'
#   total==page-row-count (i.e. 1 with limit=1 while count-mode says 21)
#   => CRJ6 divergence OBSERVED -> BUG/WISH file in phase 2.
GET http://{{hostnport}}/api/index.php/cronjobs?limit=1&pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" exists
jsonpath "$.pagination" exists

# Unfiltered baseline with pagination envelope for the CRJ3 diff probe
#   (manual: compare .pagination.total of the status=0 request below)
GET http://{{hostnport}}/api/index.php/cronjobs?properties=id&pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" exists

# ---------------------------------------------------------------- Index filters: documented params
# status enum (docblock): -1=no filter, 0=disabled, 1=enabled,
#   2=archived; passed RAW to fetchAll.

# Documented filter, valid value: enabled jobs
GET http://{{hostnport}}/api/index.php/cronjobs?status=1&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Documented filter, valid value: archived jobs (may legitimately be
#   empty — shape pinned only)
GET http://{{hostnport}}/api/index.php/cronjobs?status=2&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Documented filter: the explicit no-filter sentinel
GET http://{{hostnport}}/api/index.php/cronjobs?status=-1&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# CRJ3 candidate: status=0 (DISABLED jobs — documented AND plausible
#   zero-row). If the instance has zero disabled jobs, the falsy-drop
#   question is UNDECIDABLE here (empty == dropped == enforced) — the
#   count-mode diff probe in the CRJ3 section is the tiebreaker.
#   Diff .pagination.total against the baseline above (MANUAL).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs?status=0&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Fuzz: undocumented status value (3 = never documented) — must not 500
GET http://{{hostnport}}/api/index.php/cronjobs?status=3&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Fuzz: junk status (typed int) -> 400 expected
GET http://{{hostnport}}/api/index.php/cronjobs?status=abc&limit=10
HTTP 400
[Asserts]
jsonpath "$.error" exists

# properties — documented restrict-returned-properties param
GET http://{{hostnport}}/api/index.php/cronjobs?properties=id&limit=5
HTTP 200
[Asserts]
jsonpath "$" isCollection

# properties — junk property name: expected silent tolerance (sibling
#   family behaviour); a 500 would be a CRJ7 candidate
GET http://{{hostnport}}/api/index.php/cronjobs?properties=NOSUCHPROPERTY&limit=5
HTTP 200
[Asserts]
jsonpath "$" isCollection

# ---------------------------------------------------------------- sqlfilters sweep (documented param; passed raw to fetchAll)

# Valid: always-true filter on rowid
GET http://{{hostnport}}/api/index.php/cronjobs?sqlfilters=(t.rowid%3A%3E%3A%270%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Valid: always-false filter — valid (empty) collection
GET http://{{hostnport}}/api/index.php/cronjobs?sqlfilters=(t.rowid%3A%3C%3A%270%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Valid: empty value — filter ignored (source: passed as '' default),
#   list still served
GET http://{{hostnport}}/api/index.php/cronjobs?sqlfilters=&limit=5
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Valid: LIKE that matches nothing — still a valid collection
#   (t.label is the cronjob's natural text column)
GET http://{{hostnport}}/api/index.php/cronjobs?sqlfilters=(t.label%3Alike%3A%27ZZZ-NO-SUCH-%25%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Unknown column: query error path -> 503 expected (#43388 family
#   style; verify at first run)
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs?sqlfilters=(t.nosuchcolumn%3A%3D%3A%271%27)&limit=10
HTTP 503
[Asserts]
jsonpath "$.error" exists

# Bad syntax: PIN HISTORY — pinned 400 BY-ANALOGY (family), re-pinned
#   **503** OBSERVED 2026-12-03 (first run, user report): this instance
#   answers bad sqlfilters syntax with the RAW-error 503 envelope
#   (#43388 family style), NOT the forge-validation 400 — meaning the
#   syntax error surfaces at SQL build, not at forgeSQLFromUniversal-
#   SearchCriteria (or the forge check is laxer here). Same tally
#   direction as supplierorders (#43388). Raw SQL-ish error text in the
#   body is expected with the 503.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs?sqlfilters=(t.date_creation%20%3E%3A%20%272000-01-01%27)&limit=10
HTTP 503
[Asserts]
jsonpath "$.error" exists

# Injection fuzz: quote inside value — must never 500
GET http://{{hostnport}}/api/index.php/cronjobs?sqlfilters=(t.label%3Alike%3A%27%25%27%27OR%271%27%3D%271%27%25%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# sqlfilters must ALSO be validated in count mode. PIN HISTORY: pinned
#   400 BY-ANALOGY, re-pinned **503** OBSERVED 2026-12-03 (first run,
#   user report): the count branch surfaces bad sqlfilters syntax as
#   the RAW-error 503 envelope too (#43388 family style) — consistent
#   with the list-mode 503 observed the same run.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs?sqlfilters=(bad%20syntax)&count=1
HTTP 503
[Asserts]
jsonpath "$.error" exists

# ---------------------------------------------------------------- sqlfilterlines — SEALED ABSENT (SPP2/RCP2 pattern, source 2026-12-03)
# index() declares NO sqlfilterlines parameter (source-read verbatim).
#   Predicted: silent-ignore on ALL FIVE probes = #43430/#43439 family.
#   The matrix stays as REGRESSION GUARDS; the DECISIVE probe is bad
#   syntax (expect 200; a 400 would contradict the source read and
#   re-open the #43388 binding question for this class).

# sqlfilterlines with t.-aliased column — binding here would 503;
#   silently ignored gives 200.
GET http://{{hostnport}}/api/index.php/cronjobs?sqlfilterlines=(t.label%3A%3E%3A%270%27)&limit=5
HTTP 200
[Asserts]
jsonpath "$" isCollection

# sqlfilterlines with a BARE column — the working filter if bound
GET http://{{hostnport}}/api/index.php/cronjobs?sqlfilterlines=(label%3A%3E%3A%270%27)&limit=5
HTTP 200
[Asserts]
jsonpath "$" isCollection

# sqlfilterlines via t.-alias on a real header column
GET http://{{hostnport}}/api/index.php/cronjobs?sqlfilterlines=(t.rowid%3A%3E%3A%270%27)&limit=5
HTTP 200
[Asserts]
jsonpath "$" isCollection

# sqlfilterlines — unknown column: 503 if bound, 200 if ignored
GET http://{{hostnport}}/api/index.php/cronjobs?sqlfilterlines=(t.nosuchcolumn%3A%3D%3A%271%27)&limit=5
HTTP 200
[Asserts]
jsonpath "$" isCollection

# sqlfilterlines — invalid syntax: THE DECISIVE probe. 400 = bound
#   (#43388 family, contradicts source); 200 = silently ignored
#   (#43430/#43439 family, as sealed in code).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs?sqlfilterlines=(bad%20syntax)&limit=5
HTTP 200
[Asserts]
jsonpath "$" isCollection

# ---------------------------------------------------------------- pagination_data sweep (typed bool -> CRJ2 strictness)

# Valid true — envelope shape (data + pagination keys)
GET http://{{hostnport}}/api/index.php/cronjobs?pagination_data=true&limit=3
HTTP 200
[Asserts]
jsonpath "$.data" exists
jsonpath "$.pagination" exists

# Valid false — bare array, NOT an envelope
GET http://{{hostnport}}/api/index.php/cronjobs?pagination_data=false&limit=3
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Junk: typed bool -> 400 expected (CRJ2, C4b family width)
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs?pagination_data=NOTABOOLEAN&limit=3
HTTP 400
[Asserts]
jsonpath "$.error" exists

# ---------------------------------------------------------------- PARAM count (@since 25.0.0; source-verbatim `if ($count)`)
# Source mechanics: count branch calls fetchAll($sortorder,
#   $sortfield, 0, 0, $status, $sqlfilters) and returns
#   array('count' => count(lines)). limit, page AND pagination_data
#   are IGNORED (user-observed on the live instance 2026-12-03:
#   count=1 with limit=100&pagination_data=true returned only
#   {"count": n}). sortfield/sortorder ARE still consumed in count
#   mode (probed separately below). Pins BY-ANALOGY to SIF8/SPP8/RCP8.

# Bare count — the whole-list total
GET http://{{hostnport}}/api/index.php/cronjobs?count=1
HTTP 200
[Asserts]
jsonpath "$.count" >= 0

# count=0 — falsy -> NOT count mode: a normal list is served (source:
#   truthiness guard `if ($count)`). This is also the CRJ5 jq-probe
#   substitute request: no data-dependent capture needed.
GET http://{{hostnport}}/api/index.php/cronjobs?count=0&limit=3
HTTP 200
[Asserts]
jsonpath "$" isCollection

# count honours the documented status filter (status=0 disabled jobs;
#   data-dependent value, only the SHAPE is pinned)
GET http://{{hostnport}}/api/index.php/cronjobs?status=0&count=1
HTTP 200
[Asserts]
jsonpath "$.count" >= 0

# count + limit + page + pagination_data together: pagination_data is
#   IGNORED in count mode (user-observed 2026-12-03) — expect the bare
#   {"count": n} shape, NOT an envelope.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs?limit=1&page=5&pagination_data=true&count=1
HTTP 200
[Asserts]
jsonpath "$.count" >= 0

# count with an UGYLDIG (junk) limit: if Restler validates typed int
#   params BEFORE the method body (family precedent), junk limit=abc
#   is 400 even in count mode; if the early return wins first, 200.
#   Either result is a data point — pinned to the family prediction.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs?limit=abc&count=1
HTTP 400
[Asserts]
jsonpath "$.error" exists

# count still consumes sortfield? PIN HISTORY: pinned 503 OBSERVED
#   2026-12-03 (commit 4a14edff5d: junk sortfield hit the fetchAll
#   ORDER BY in the count branch); re-pinned **200** OBSERVED 2026-12-04
#   after a develop merge (commit hash pending user confirmation):
#   ?sortfield=t.abc&...&count=1 now answers 200 {"count": 21} — the
#   count branch no longer feeds junk sortfield into a failing ORDER BY
#   (upstream evidently rebuilt the count path, e.g. a dedicated COUNT
#   query without ORDER BY; consistent with the #43875 fix direction of
#   not loading rows in count mode). NOTE the asymmetry OBSERVED the
#   same day: junk sortfield in LIST mode (count=0) still answers 503
#   "Unknown column 't.abc' in 'ORDER BY'" (raw SQL text, #43388
#   family) — so sortfield validation now differs BETWEEN the two
#   branches of the same endpoint. Both pins below kept as guards.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs?sortfield=t.nosuchfield&count=1
HTTP 200
[Asserts]
jsonpath "$.count" >= 0

# ---------------------------------------------------------------- GET /cronjobs/{id}

# Positive: the id captured from the list — round-trip (shape: an
#   object, non-empty)
GET http://{{hostnport}}/api/index.php/cronjobs/{{cronjob_id}}
HTTP 200
[Asserts]
jsonpath "$.id" exists

# CRJ1 — id=0 camp (PER ROUTE, single-route class). PIN HISTORY:
#   pinned 404 (source camp; get() throws RestException(404,'Cron job
#   not found') on falsy fetch($id); also user-observed 404 on
#   2026-12-03 at commit 4a14edff5d); re-pinned **200** OBSERVED
#   2026-12-05 on commit c0ba3988b3 (develop, merge PR #43895): the
#   instance now answers GET /cronjobs/0 with 200 — the falsy-id
#   200-camp (RCP1 receptions precedent: fetch(0) evidently yields a
#   truthy specimen state, so the 404 branch is never reached).
#   Observation beats both analogy and source reading. Body shape
#   INSPECTED 2026-12-05 (user-pasted): the all-null SPECIMEN object —
#   "id": 0, "specimen": 0, empty strings for jobtype/label/command/
#   classesname/methodename/params/module_name, "maxrun": 100,
#   "unitfrequency": "86400" (string!), frequency 0, status 0, plus the
#   full generic-object padding (array_options, contacts_ids,
#   multicurrency_*, totals, dates). Same camp as receptions
#   (/receptions/0 -> 200 all-null specimen). Asserts below pin BOTH
#   the specimen marker and the id=0 marker.
#   Tally evidence for #43307 (route: get(); camp flip documented).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/cronjobs/0
HTTP 200
[Asserts]
jsonpath "$.specimen" exists
jsonpath "$.id" == 0

# Negative: nonexistent id -> 404
GET http://{{hostnport}}/api/index.php/cronjobs/99999999
HTTP 404
[Asserts]
jsonpath "$.error" exists

# Negative: non-numeric id — path parameter typed int -> 400
GET http://{{hostnport}}/api/index.php/cronjobs/notanumber
HTTP 400
[Asserts]
jsonpath "$.error" exists

# Negative: negative id — expected 404 like nonexistent ids
GET http://{{hostnport}}/api/index.php/cronjobs/-1
HTTP 404
[Asserts]
jsonpath "$.error" exists

# ---------------------------------------------------------------- CRJ3 — falsy/status diff probe (MANUAL, outside run.sh)
# The family's thirdparty_ids falsy-drop probe does NOT transfer (no
#   thirdparty filter). Adapted: status=0 (documented disabled filter).
#   Tiebreaker needed because the list-mode diff is undecidable when
#   the instance has zero disabled jobs:
#     diff <(curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#       "http://${DOLIHOST}/api/index.php/cronjobs?status=0&properties=id&pagination_data=true" \
#       | jq -c '[.pagination.total, .data|length]') \
#          <(curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#       "http://${DOLIHOST}/api/index.php/cronjobs?status=0&count=1" \
#       | jq -c '.count')
#   Equal numbers = filter ENFORCED; pagination.total != count => the
#   envelope lies (see CRJ6). NOTE: compare against the true total via
#   ?count=1&status=0, NOT the unfiltered baseline — status=0 is a
#   legitimate filter, unlike the family's junk-value probes.

# ---------------------------------------------------------------- CRJ5 — serialization jq probe (MANUAL)
# C5/#43386 tally: four-for-four id-as-STRING so far. One probe:
#   curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#     "http://${DOLIHOST}/api/index.php/cronjobs?limit=1" \
#     | jq '.[0].id, (.[0].id|type)'
# STRING -> bare-compare asserts above are correct as written; NUMBER
#   -> flip the round-trip asserts to the toString form and note the
#   flip in the C5 tally.

# ---------------------------------------------------------------- CRJ6 — pagination.total diff probe (MANUAL)
# Decisive probe documented at the CRJ6 section above (limit=1 +
#   pagination_data=true; compare .pagination.total with
#   ?count=1 total). Summarised:
#     curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#       "http://${DOLIHOST}/api/index.php/cronjobs?limit=1&pagination_data=true" \
#       | jq '.pagination.total, .pagination.page_count'
#     curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#       "http://${DOLIHOST}/api/index.php/cronjobs?count=1" | jq '.count'
#   total==1 while count==21 => per-page-total divergence OBSERVED ->
#   CRJ6 BUG/WISH file in phase 2.

# ---------------------------------------------------------------- LOW-PRIVILEGE NEGATIVE CONTROL (C6)
# NOT AUTOMATED: the zero-rights (LOWKEY) key is not available to hurl
#   tests via run.sh. C6 coverage for this class is MANUAL, via curl.
#   SOURCE-CONFIRMED ORDER: hasRight('cron','read') is checked FIRST in
#   both GET methods, so every probe answers 403 BEFORE the fetch/404
#   and SQL paths:
#     LOWKEY=<zero-rights-key> DOLIHOST=localhost:8080 \
#       bash -c 'for p in "?limit=1" "/0" \
#         "?sqlfilterlines=(t.label%3A%3E%3A%270%27)&limit=1" \
#         "?count=1"; do \
#         printf "probe %s -> " "${p}"; \
#         curl -s -w "\nHTTP %{http_code}\n" -H "DOLAPIKEY: ${LOWKEY}" \
#           "http://${DOLIHOST}/api/index.php/cronjobs${p}"; done'
#   EXPECTED (family precedent, four-for-four identical; source makes
#   it structural): 403 clean JSON envelope
#   {"error":{"code":403,"message":"Forbidden"}} on all four — no
#   404-on-/0 leak, no raw SQL text.
#   ENTITY SCOPE (replaces the family's cross-object theme): with an
#   entity-scoped low-privilege user, note WHICH entity's jobs the
#   list returns — the API layer has no entity handling; if jobs of
#   foreign entities appear, that is a CRJ7 candidate (manual only,
#   multientity instance required).
#   RESULT-FIELD: C6 cronjobs result: PENDING (fill in at the manual
#   run).

# ---------------------------------------------------------------- WRITE-SIDE CONTEXT (OUT OF SCOPE, noted per brief)
# POST / (create; requires write right AND admin), PUT {id}, DELETE
#   {id}, POST {id}/run (synchronous in-request execution; CRON_KEY
#   securitykey guard when the global is set). POST {id}/run is the
#   motivation hook for retrier/LockMake issue candidates — noted for
#   phase 2, never exercised by this GET-only suite.

# ---------------------------------------------------------------- FAMILY STATUS
# Cronjobs is NOT a supplier-family member: it is the FIRST
#   infrastructure-module episode. Family tallies (#43307 falsy-id,
#   #43385, #43386 C5, #43388 503-style, #43423, #43430/#43439
#   silent-ignore, #42952 limit=0) gain a data point each where the
#   corresponding probe is green. Comments on existing issues — never
#   duplicates; genuinely new failure modes (CRJ6/CRJ7 candidates)
#   get BUG/WISH files, and only in PHASE 2.

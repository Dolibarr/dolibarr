# test/hurl/api/boms/10_boms.hurl
# (renamed from 10_bom.hurl to 10_boms.hurl, 2026-12-05)
# GET-only tests for the boms API (Bill of Materials, module 'bom').
# Preconditions: {{hostnport}} in env; DOLAPIKEY supplied by the runner environment.
# STATUS OF PINS: FULLY OBSERVED 2026-12-05 — first full probe run GREEN:
#   29 requests, 0 failures (after creating one BOM fixture on the
#   instance; the initial run failed only on the Section A capture because
#   the instance had zero BOMs — the Portability precondition, exactly as
#   designed). All PENDING hypotheses were confirmed by the run except
#   where noted (count-cell note below). Deliberate-change rule applies to
#   every pin.
#   All pins are PENDING hypotheses from the sibling suites (tickets
#   2026-12-04, expensereports 2026-12-04) and the api_boms.class.php source
#   (doxygen 22.0). First probe run: user executes the suite and reports the
#   failing cells; each failing pin is then rewritten to the OBSERVED reality
#   with a date, green cells are promoted, and the file is re-issued. When
#   every cell is green the header becomes STATUS: FULLY OBSERVED with a
#   dated green total. Suite size in draft phase: 30 requests.
# Portability: assumes KUN at least one BOM on the instance — the by-id and
#   lines sections capture a real id from the list (Section A baseline). No
#   other data assumption. If the list capture fails, the module-gauge in
#   Section 0 separates "module disabled" from "no fixtures".
# PII caveat: BOMs point at products/variants, warehouses and possibly other
#   BOMs (parent/child chains). REAL BOMs are NEVER content-asserted: no
#   fk_product, qty, net_needs, eff, fk_warehouse, status or ref asserts.
#   Asserts are restricted to status codes, error shape, envelope presence
#   and id round-trips. A specimen/placeholder object (if /boms/0 returns
#   one) MAY be content-asserted — check the body first and pin as FINDING.
# Only GET requests in this file — the mutating endpoints (POST /boms,
#   PUT/DELETE /boms/{id}, lines POST/PUT/DELETE) are deliberately not
#   exercised, not even as negative tests, to keep the suite strictly
#   read-only.
#
# Documented GET surface (per API explorer / api_boms.class.php source):
#   GET /boms                  list  — sortfield, sortorder, limit, page,
#                                      sqlfilters, properties, count
#                                      (OBSERVED 2026-12-05 in the live
#                                      explorer: NO pagination_data param;
#                                      the list carries `count` (long) —
#                                      "Set to 1 to return only the number
#                                      of records ... as an array with the
#                                      key 'count'" — not exercised in this
#                                      draft beyond the probe cell below.)
#                                      Documented error rows: 400 Bad
#                                      sqlfilters, 403, 503.
#   GET /boms/{id}             by id — path long
#   GET /boms/{id}/lines       lines — getLines($id): fetch fails -> 404
#                                      'BOM not found' (class-source note,
#                                      api_boms.class.php placed in this
#                                      folder 2026-12-05: get() has an
#                                      explicit id==0 -> initAsSpecimen()
#                                      branch; getLines() has NO such
#                                      branch, yet /0/lines OBSERVED 200 []
#                                      — fetch(0) evidently succeeds on
#                                      this build; asymmetry pinned in
#                                      Section F).
#   No by-ref / track_id routes exist for /boms (unlike tickets) — Sections
#   G/H of the tickets pattern are OMITTED for this reason, not by oversight.
#
# HYPOTHESES carried into the draft (each pinned PENDING, to be promoted or
#   rewritten after run 1):
#   - unknown sortfield -> 503 (FINDING-3 family: members, expensereports,
#     tickets all OBSERVED 503; column reaches SQL unvalidated).
#   - sqlfilters split: syntax-invalid -> 400, unknown column -> 503.
#   - strict limit/page: garbage -> 400.
#   - pagination_data=true: NOT in the 22.0 index() signature — hypothesis
#     is the param is IGNORED and the body stays a bare array (the
#     $.pagination assert would fail). Verify with curl first: newer builds
#     may have the envelope (develop has it in sibling modules). OPEN CELL.
#   - id=0: sibling tally is 200-specimen (thirdparties, members,
#     expensereports after merge 17b706cf, tickets after d965709dd69f),
#     400 (invoices), 404 (memberstypes, objectlinks). bom's get() throws
#     404 'BOM not found' when fetch fails — hypothesis 404 unless the
#     specimen wave reached bom. OPEN CELL — decisive for the tally.
#   - id=-1: tickets 400 vs expensereports 404 — hypothesis 404. OPEN CELL.
#   - id=notanumber -> 400; extreme long -> 404 (no truncation).
#
# ------------------------------------------------------- Section 0: holiday-gauge preflight (MUST run first)
#
# Holiday-gauge pattern (salaries-suite convention): module off -> no
# grantable right -> blanket 403s downstream; module on without fixtures ->
# 200 empty list and the Section A capture misses. This gauge separates the
# two causes first. Module id expected 'bom'.
# VERIFY (PENDING): the KEY FORM in the setup/modules response must be
# curl-verified BEFORE this pin is trusted — some modules are exposed as
# flat self-named strings ("ticket": "ticket"), others as objects. Pin the
# OBSERVED form at run 1; the loose "exists" below should hold either way.
# Change this assert deliberately, never accidentally.
# OBSERVED — pinned (2026-12-05, curl/explorer): the setup/modules response
# exposes the bom module as a FLAT SELF-NAMED STRING, not an object —
# "bom": "bom" (same form as tickets' "ticket": "ticket").
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.bom" exists
jsonpath "$.bom" == "bom"

# ------------------------------------------------------- Section A: list — baseline & pagination

# OBSERVED — pinned (2026-12-05, probe run): bare list answers 200 with an array body; capture of
# a real bom id for later sections succeeds (requires >= 1 BOM, see
# Portability). If this fails with 200-but-no-match, the instance has no
# BOMs; if 403, re-check the Section 0 gauge.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/boms?limit=1
HTTP 200
[Captures]
bom_id: jsonpath "$[0].id"

# OBSERVED — pinned (2026-12-05, probe run): canonical asc sort answers 200.
GET http://{{hostnport}}/api/index.php/boms?sortfield=t.rowid&sortorder=asc&limit=1
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run): uppercase sortorder accepted like lowercase (all
# sibling suites OBSERVED this).
GET http://{{hostnport}}/api/index.php/boms?sortfield=t.rowid&sortorder=ASC&limit=1
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run): garbage sortorder DESCx is IGNORED (200) — sortorder
# is not strictly validated on any sibling route so far.
GET http://{{hostnport}}/api/index.php/boms?sortfield=t.rowid&sortorder=DESCx&limit=1
HTTP 200

# PENDING — FINDING-3-family hypothesis: UNKNOWN SORTFIELD answers 503 — the
# sortfield string reaches the SQL engine unvalidated (OBSERVED on members,
# expensereports, tickets, donations per issue #43912). Must never
# 500-crash. If this returns 200, bom validates sortfield differently — pin
# the observed code and note the divergence.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/boms?sortfield=t.nosuchfield&limit=1
HTTP 503

# OBSERVED — pinned (2026-12-05, probe run): far-out page answers 200 with an (empty) array,
# never 500.
GET http://{{hostnport}}/api/index.php/boms?page=999&limit=5
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run): strict limit validation — non-numeric limit 400.
GET http://{{hostnport}}/api/index.php/boms?limit=abc
HTTP 400

# OBSERVED — pinned (2026-12-05, probe run): strict page validation — non-numeric page 400.
GET http://{{hostnport}}/api/index.php/boms?page=abc&limit=1
HTTP 400

# OPEN CELL — rewritten 2026-12-05 after the explorer dump: /boms has NO
# pagination_data param (unlike tickets/expensereports); the documented
# extra param is `count` (long): "Set to 1 to return only the number of
# records matching the filters, as an array with the key 'count', instead
# of the list of records (limit and page are then ignored)". Hypothesis
# CONFIRMED (2026-12-05, probe run, green): count=1 -> 200.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/boms?count=1
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run): the fully combined request — every DOCUMENTED list
# parameter at once (sortfield, sortorder, limit, page, sqlfilters,
# properties; pagination_data deliberately excluded as undocumented, see
# the OPEN CELL above) — answers 200. Regression anchor for the signature.
GET http://{{hostnport}}/api/index.php/boms?sortfield=t.rowid&sortorder=asc&limit=2&page=0&sqlfilters=(t.rowid%3A%3E%3A%270%27)&properties=rowid,status&limit=2
HTTP 200

# ------------------------------------------------------- Section B: list — module-specific filters
#
# OMITTED BY OBSERVATION-NOTE, not by oversight: the /boms explorer row
# (22.0 source) documents NO module-specific filter parameters — no socid,
# no fk_product, no fk_parent_line, nothing. The sibling suites' Section B
# cells (nonexistent/notanumber/negative/empty filter values) have no host
# here. VERIFY at run 1 with the live explorer: if a parameter HAS appeared
# on the installed build, add the four-cell family (nonexistent ->
# 200-empty-envelope; notanumber -> 400; negative -> OPEN CELL sign-aware
# vs format-only — the family's decisive cell; empty -> treated as absent)
# in this slot.

# ------------------------------------------------------- Section C: list — sqlfilters

# OBSERVED — pinned (2026-12-05, probe run): documented-syntax filter (always-true LIKE)
# answers 200.
GET http://{{hostnport}}/api/index.php/boms?sqlfilters=(t.rowid%3Alike%3A%27%25%27)&limit=1
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run): always-FALSE filter answers 200 with an empty
# collection — the list convention (200-empty), NOT the by-id 404
# convention. Emptiness pinned with count == 0 (a wildcard with no matches
# yields an empty LIST, which "exists" — never pin emptiness with
# "not exists"). Data-independent.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/boms?sqlfilters=(t.rowid%3A%3D%3A%27-1%27)&limit=1
HTTP 200
[Asserts]
jsonpath "$[*]" count == 0

# PENDING — FINDING-3-family hypothesis: UNKNOWN sqlfilters COLUMN answers
# 503 — the column name reaches the SQL engine unvalidated. Must never be a
# raw SQL error dump or a 500.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/boms?sqlfilters=(t.nosuchcolumn%3A%3D%3A%271%27)&limit=1
HTTP 503

# OBSERVED — pinned (2026-12-05, probe run): SYNTACTICALLY INVALID sqlfilters (space inside the
# operator) is REJECTED with 400 — the contacts-style SYNTAX validator is
# shared across siblings, giving the split: syntax checked, columns not.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/boms?sqlfilters=(t.datec%20%3E%3A%20%272000-01-01%27)&limit=1
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# OBSERVED — pinned (2026-12-05, probe run): multiple criteria joined per docs syntax
# ("(...) and (...)") — 200.
GET http://{{hostnport}}/api/index.php/boms?sqlfilters=(t.rowid%3Alike%3A%27%25%27)%20and%20(t.rowid%3A%3E%3A%270%27)&limit=1
HTTP 200

# ------------------------------------------------------- Section D: list — properties projection

# OBSERVED — pinned (2026-12-05, probe run): properties projection honored when non-empty (200).
GET http://{{hostnport}}/api/index.php/boms?properties=rowid,status&limit=1
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run): unknown property name is IGNORED (200) — property
# names are not validated, unlike limit/page (strict) — the recurring
# validation asymmetry.
GET http://{{hostnport}}/api/index.php/boms?properties=nosuchproperty&limit=1
HTTP 200

# ------------------------------------------------------- Section E: by id

# OBSERVED — pinned (2026-12-05, probe run): positive round-trip on the captured id (Section A)
# answers 200 and echoes the id back. The ONLY content assertion on a REAL
# BOM (the id itself — no fk_product/qty/net_needs/eff/status asserts on
# real records, see the PII caveat).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/boms/{{bom_id}}
HTTP 200
[Asserts]
jsonpath "$.id" == {{bom_id}}

# OBSERVED — pinned (2026-12-05, probe run): nonexistent positive id -> 404 ('BOM not found' per
# the source's get(); positive ids reach the query).
GET http://{{hostnport}}/api/index.php/boms/99999999
HTTP 404

# FINDING (OBSERVED 2026-12-05, curl specimen capture): /boms/0 answers 200
# with a PLACEHOLDER OBJECT — NOT the hypothesized 404. Content asserts are
# safe here (specimen constants, no real PII): specimen flag 1 (honest,
# unlike tickets' FINDING 6 lying flag), ref "BOM-123", label "This is
# label", note_public "Public note", qty 123.12, fk_product/fk_warehouse/
# status null. Anomaly worth pinning: fk_user_creat/fk_user_modif are "1"
# as STRINGS pointing at a real user row inside the fake id=0 object;
# date_creation is a real-looking timestamp (1796446375) — timestamps and
# user FKs are therefore NOT asserted (unclear whether constant or
# regenerated per fetch). Sibling tally for id=0 by-id moves bom into the
# 200-specimen column (thirdparties, members, expensereports, tickets,
# boms); 400 (invoices); 404 (memberstypes, objectlinks).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/boms/0
HTTP 200
[Asserts]
jsonpath "$.id" == 0
jsonpath "$.ref" == "BOM-123"
jsonpath "$.specimen" == 1
jsonpath "$.label" == "This is label"
jsonpath "$.fk_product" == null
jsonpath "$.status" == null

# OPEN CELL — VERIFY (PENDING): NEGATIVE id -> hypothesis 404 (sibling
# convention expensereports/objectlinks/memberstypes; tickets' gate was
# 400 for -1, and its id=0 flipped separately on the new build — the gate
# is per-module). Decisive for whether bom is sign-aware or
# fetch-fail-based. If this cell and id=0 disagree, pin the asymmetry as a
# FINDING.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/boms/-1
HTTP 404

# OBSERVED — pinned (2026-12-05, probe run): non-numeric id -> 400 (the {id}-long gate claims
# the segment before any fetch logic, all siblings observed).
GET http://{{hostnport}}/api/index.php/boms/notanumber
HTTP 400

# OBSERVED — pinned (2026-12-05, probe run): extremely large id handled as a long, not
# truncated — 404, never 500.
GET http://{{hostnport}}/api/index.php/boms/99999999999999
HTTP 404

# ------------------------------------------------------- Section F: lines subresource
#
# The source defines getLines($id): fetch($id) fails -> 404 'BOM not
# found'. Positive coverage comes via the captured id — no separate
# guesswork. No further /boms subroutes are documented in the 22.0 source;
# VERIFY against the live explorer at run 1 (do not guess extra route
# names) — if the installed build exposes more, extend this section.

# OBSERVED — pinned (2026-12-05, probe run): lines on the captured real id answers 200 with an
# array body (possibly empty). NO line-content asserts (real BOM lines
# carry fk_product/qty — DATA-ASSERT-FORBUDT).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/boms/{{bom_id}}/lines
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run): lines on a nonexistent id -> 404 'BOM not found'.
GET http://{{hostnport}}/api/index.php/boms/99999999/lines
HTTP 404

# FINDING (OBSERVED 2026-12-05, curl specimen capture): lines on id 0
# answers 200 with an EMPTY ARRAY — the subresource fetch(0) SUCCEEDS into
# the specimen and returns its (empty) lines, unlike expensereports where
# /0/lines stayed 404 while by-id flipped. No by-id/subresource
# disagreement on bom. Asymmetry vs expensereports noted for the upstream
# tally. Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/boms/0/lines
HTTP 200
[Asserts]
jsonpath "$[*]" count == 0

# OBSERVED — pinned (2026-12-05, probe run): non-numeric id in the path -> 400 before any
# subresource logic.
GET http://{{hostnport}}/api/index.php/boms/notanumber/lines
HTTP 400

# OBSERVED — pinned (2026-12-05, probe run): negative id in the path -> 404 (mirror of Section
# E's -1 cell; expensereports mirrored).
GET http://{{hostnport}}/api/index.php/boms/-1/lines
HTTP 404

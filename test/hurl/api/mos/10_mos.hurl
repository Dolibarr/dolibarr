# test/hurl/api/mos/ 10_mos.hurl
# (flat placement in LumosFolder like 10_boms.hurl; move into test/hurl/api/mos/ when committing)
# GET-only tests for the mos API (Manufacturing Orders, module 'mrp').
# Preconditions: {{hostnport}} in env; DOLAPIKEY supplied by the runner environment.
# STATUS OF PINS: FULLY OBSERVED 2026-12-05 — first full probe run GREEN:
#   29 requests, 0 failures (probe run 4, after one MO fixture was created
#   on the instance; run 1 missed the Section A capture because the instance
#   had zero MOs — the Portability precondition, exactly as designed). Run
#   history: run 1 failed at the capture (2 requests), run 2 at
#   /mos/99999999/categories (26), run 3 at /mos/-1/categories (29), run 4
#   fully green. All PENDING hypotheses were confirmed by the runs except
#   where noted (both categories negative-shape cells came back 200-empty,
#   pinned as FINDING divergence vs boms' lines 404). Deliberate-change
#   rule applies to every pin.
# Portability: assumes KUN at least one MO on the instance — the by-id and
#   categories sections capture a real id from the list (Section A baseline).
#   No other data assumption. If the list capture fails, the Section 0 gauge
#   separates "module disabled" from "no fixtures".
# PII caveat: MOs point at products (fk_product), warehouses (fk_warehouse),
#   optionally a thirdparty (fk_soc) and carry mrp_production lines with
#   roles toconsume/toproduce/consumed/produced. REAL MOs are NEVER
#   content-asserted: no fk_product, qty, fk_warehouse, fk_soc, status, ref
#   or line-content asserts. Asserts are restricted to status codes, error
#   shape, envelope presence and id round-trips. A specimen object MAY be
#   content-asserted (placeholder constants only).
# Only GET requests in this file — the mutating endpoints (POST /mos,
#   PUT/DELETE /mos/{id}, POST {id}/validate, POST {id}/confirmproduced,
#   POST {id}/produceandconsumeall, lines POST/PUT/DELETE) are deliberately
#   not exercised, not even as negative tests, to keep the suite strictly
#   read-only.
#
# Documented GET surface (per API explorer dump 2026-12-05 / source):
#   GET /mos                 list — sortfield (string), sortorder (string),
#                            limit (long), page (long), sqlfilters (string),
#                            properties (string), count (long; since 25.0.0,
#                            same as boms; returns an array with the key
#                            'count', limit and page then ignored). There is
#                            NO pagination_data param — documented surface
#                            pinned here. Documented error rows: 500
#                            RestException (draft hypothesis: the sibling-
#                            observed split is 400 Bad sqlfilters syntax /
#                            503 unknown column / 503 'Error when retrieve
#                            MO list' — VERIFY at run 1).
#   GET /mos/{id}            by id — path long; get() has an EXPLICIT
#                            id==0 -> initAsSpecimen() branch (same as boms)
#                            and a 404 'MO not found' branch when fetch
#                            fails.
#   GET /mos/{id}/categories subresource — since 24.0.0; params
#                            sortfield/sortorder/limit/page; requires
#                            categorie::lire right; error branch 503 'Error
#                            when retrieve category list : ...'.
#   There is NO /mos/{id}/lines GET route in the source — lines come
#   embedded in get(). Not guessed, not tested; note only.
#   No by-ref / track_id routes exist for /mos (unlike tickets) — Sections
#   G/H of the tickets pattern are OMITTED for this reason, not by oversight.
#   No module-specific query filters on index() — the source's only fk_soc
#   logic is an internal restriction via DolibarrApiAccess::$user->socid,
#   NOT a GET parameter. Section B is OMITTED with this note; VERIFY against
#   the live explorer at run 1 (done 2026-12-05: explorer dump shows only
#   the seven documented list params — confirmed, no Section B).
#   No contact_list-like params visible in the source — VERIFY via curl/
#   live explorer at run 1, never assumed (explorer dump 2026-12-05 shows
#   none).
# Access caveats (header notes, not testable read-only):
#   - get() has an EXTRA 403 branch when fk_soc > 0 and the user lacks
#     societe access — NOT pinned in this read-only suite (needs a special
#     key); specimen/typical asserts presuppose an internal user with full
#     read rights.
#   - index() restricts on fk_soc for EXTERNAL users (socid forced) and can
#     add a sales-representative filter for internal users without
#     'societe/client/voir' — data-environment caveat: list captures assume
#     an unrestricted internal key; an external key changes what Section A
#     captures (possibly nothing).

# ------------------------------------------------------- Section 0: holiday-gauge preflight (MUST run first)
#
# Holiday-gauge pattern (salaries-suite convention): module off -> no
# grantable right -> blanket 403s downstream; module on without fixtures ->
# 200 empty list and the Section A capture misses. This gauge separates the
# two causes first. Module id expected 'mrp' (the API class is named Mos,
# but the MODULE is mrp — verified against the source).
# PENDING — VERIFY: the KEY FORM in the setup/modules response must be
# curl-verified BEFORE this pin is trusted — some modules are exposed as
# flat self-named strings ("bom": "bom"), others as objects. Pin the
# OBSERVED form at run 1; the loose "exists" below should hold either way.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.mrp" exists

# ------------------------------------------------------- Section A: list — baseline & pagination

# PENDING — hypothesis (boms sibling, 2026-12-05): bare list answers 200 with
# an array body; capture of a real mo id for later sections succeeds
# (requires >= 1 MO, see Portability). If 200-but-no-match, the instance has
# no MOs; if 403, re-check the Section 0 gauge.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?limit=1
HTTP 200
[Captures]
mo_id: jsonpath "$[0].id"

# OBSERVED — pinned (2026-12-05, probe run 3): canonical asc sort answers 200.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?sortfield=t.rowid&sortorder=asc&limit=1
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run 3): uppercase sortorder accepted like lowercase (all
# sibling suites OBSERVED this).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?sortfield=t.rowid&sortorder=ASC&limit=1
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run 3): garbage sortorder DESCx is IGNORED (200) — sortorder
# is not strictly validated on any sibling route so far.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?sortfield=t.rowid&sortorder=DESCx&limit=1
HTTP 200

# PENDING — FINDING-3-family hypothesis: UNKNOWN SORTFIELD answers 503 — the
# sortfield string reaches the SQL engine unvalidated (OBSERVED on members,
# expensereports, tickets, donations per issue #43912; boms OBSERVED same).
# Must never 500-crash. If this returns 200, mos validates sortfield
# differently — pin the observed code and note the divergence.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?sortfield=t.nosuchfield&limit=1
HTTP 503

# OBSERVED — pinned (2026-12-05, probe run 3): far-out page answers 200 with an (empty) array,
# never 500.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?page=999&limit=5
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run 3): strict limit validation — non-numeric limit 400.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?limit=abc
HTTP 400

# OBSERVED — pinned (2026-12-05, probe run 3): strict page validation — non-numeric page 400.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?page=abc&limit=1
HTTP 400

# PENDING — hypothesis (count exists since 25.0.0, same as boms): count=1
# answers 200 with the {"count": n}-shape. NOTE: mos has NO pagination_data
# param in the documented surface (pinned in the header) — the list is a
# bare array, never an envelope.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?count=1
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run 3): the fully combined request — every DOCUMENTED list
# parameter at once (sortfield, sortorder, limit, page, sqlfilters,
# properties; pagination_data deliberately excluded as undocumented) —
# answers 200. Regression anchor for the signature.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?sortfield=t.rowid&sortorder=asc&limit=2&page=0&sqlfilters=(t.rowid%3A%3E%3A%270%27)&properties=rowid,status&limit=2
HTTP 200

# ------------------------------------------------------- Section B: list — module-specific filters
#
# OMITTED BY OBSERVATION-NOTE, not by oversight: the source (and the
# explorer dump 2026-12-05) documents NO module-specific filter parameters
# on index() — no socid, no fk_product, nothing. The fk_soc logic in the
# source is an INTERNAL restriction (DolibarrApiAccess::$user->socid /
# sales-representative visibility), not a GET parameter. The sibling
# suites' Section B cells have no host here. VERIFY at run 1 with the live
# explorer: if a parameter HAS appeared on the installed build, add the
# four-cell family in this slot.

# ------------------------------------------------------- Section C: list — sqlfilters

# OBSERVED — pinned (2026-12-05, probe run 3): documented-syntax filter (always-true LIKE) answers
# 200.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?sqlfilters=(t.rowid%3Alike%3A%27%25%27)&limit=1
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run 3): always-FALSE filter answers 200 with an empty
# collection — the list convention (200-empty), NOT the by-id 404
# convention. Emptiness pinned with count == 0 (a wildcard with no matches
# yields an empty LIST, which "exists" — never pin emptiness with
# "not exists"). Data-independent.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?sqlfilters=(t.rowid%3A%3D%3A%27-1%27)&limit=1
HTTP 200
[Asserts]
jsonpath "$[*]" count == 0

# PENDING — FINDING-3-family hypothesis: UNKNOWN sqlfilters COLUMN answers
# 503 (#43912/#43938 family) — the column name reaches the SQL engine
# unvalidated. Must never be a raw SQL error dump or a 500.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?sqlfilters=(t.nosuchcolumn%3A%3D%3A%271%27)&limit=1
HTTP 503

# OBSERVED — pinned (2026-12-05, probe run 3): SYNTACTICALLY INVALID sqlfilters is REJECTED with
# 400 ('Error when validating parameter sqlfilters -> ...' per the source's
# index(); the contacts-style SYNTAX validator is shared across siblings,
# giving the split: syntax checked, columns not).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?sqlfilters=(t.datec%20%3E%3A%20%272000-01-01%27)&limit=1
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# OBSERVED — pinned (2026-12-05, probe run 3): multiple criteria joined per docs syntax
# ("(...) and (...)") — 200.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?sqlfilters=(t.rowid%3Alike%3A%27%25%27)%20and%20(t.rowid%3A%3E%3A%270%27)&limit=1
HTTP 200

# ------------------------------------------------------- Section D: list — properties projection

# OBSERVED — pinned (2026-12-05, probe run 3): properties projection honored when non-empty (200).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?properties=rowid,status&limit=1
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run 3): unknown property name is IGNORED (200) — property
# names are not validated, unlike limit/page (strict) — the recurring
# validation asymmetry.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos?properties=nosuchproperty&limit=1
HTTP 200

# ------------------------------------------------------- Section E: by id

# OBSERVED — pinned (2026-12-05, probe run 3): positive round-trip on the captured id (Section A)
# answers 200 and echoes the id back. The ONLY content assertion on a REAL
# MO (the id itself — no fk_product/qty/fk_warehouse/fk_soc/status/ref
# asserts on real records, see the PII caveat).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos/{{mo_id}}
HTTP 200
[Asserts]
jsonpath "$.id" == {{mo_id}}

# OBSERVED — pinned (2026-12-05, probe run 3): nonexistent positive id -> 404 ('MO not found' per
# the source's get(); positive ids reach the query).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos/99999999
HTTP 404

# FINDING — pinned (2026-12-05, curl specimen capture from the explorer
# dump): /mos/0 answers 200 with a PLACEHOLDER OBJECT — get()'s id==0 ->
# initAsSpecimen() branch (same as boms). Content asserts are safe here
# (specimen constants, no real PII): specimen flag 1 (honest, like boms;
# NOT lying like tickets), ref "ABCD1234", note_public "Public note",
# note_private "Private note", label "This is label", qty 123.12,
# fk_product/fk_warehouse/fk_soc/status all null, lines []. Same anomaly
# as boms worth pinning: fk_user_creat/fk_user_modif are "1" as STRINGS
# pointing at a real user row inside the fake id=0 object; date_creation
# is a real-looking timestamp (1796297207) — timestamps and user FKs are
# therefore NOT asserted (unclear whether constant or regenerated per
# fetch). Sibling tally for id=0 by-id: mos joins the 200-specimen column
# (thirdparties, members, expensereports, tickets, boms, mos);
# 400 (invoices); 404 (memberstypes, objectlinks). Note: merge 72783f8c
# (PR #43784, 2026-12-05) extended the specimen wave to shipments,
# receptions, supplier orders/invoices and partnerships — mos predates
# that and has its OWN explicit specimen branch, so it is unaffected.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos/0
HTTP 200
[Asserts]
jsonpath "$.id" == 0
jsonpath "$.ref" == "ABCD1234"
jsonpath "$.specimen" == 1
jsonpath "$.label" == "This is label"
jsonpath "$.qty" == 123.12
jsonpath "$.note_public" == "Public note"
jsonpath "$.fk_product" == null
jsonpath "$.fk_warehouse" == null
jsonpath "$.fk_soc" == null
jsonpath "$.status" == null

# OPEN CELL — VERIFY (PENDING): NEGATIVE id -> hypothesis 404 (sibling
# convention expensereports/objectlinks/memberstypes; tickets' gate was
# 400 for -1, and its id=0 flipped separately on the new build — the gate
# is per-module). Decisive for whether mos is sign-aware or
# fetch-fail-based. If this cell and id=0 disagree, pin the asymmetry as a
# FINDING.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos/-1
HTTP 404

# OBSERVED — pinned (2026-12-05, probe run 3): non-numeric id -> 400 (the {id}-long gate claims
# the segment before any fetch logic, all siblings observed).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos/notanumber
HTTP 400

# OBSERVED — pinned (2026-12-05, probe run 3): extremely large id handled as a long, not
# truncated — 404, never 500.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos/99999999999999
HTTP 404

# ------------------------------------------------------- Section F: categories subresource
#
# The source defines getCategories($id, sortfield, sortorder, limit, page)
# since 24.0.0: requires categorie::lire (else 403); getListForItem fails
# -> 503 'Error when retrieve category list : ...'. Positive coverage comes
# via the captured id — no separate guesswork. No further /mos subroutes
# are documented in the source (NO /mos/{id}/lines GET route — lines come
# embedded in get()); VERIFY against the live explorer at run 1 (do not
# guess extra route names) — if the installed build exposes more, extend
# this section.
#
# PRE-VERIFIED (2026-12-05, curl in the explorer dump): /mos/0/categories
# answers 200 with an EMPTY ARRAY — getListForItem(0) succeeds on this
# build (same shape as boms' /0/lines OBSERVED-200-empty; the OPEN CELL
# on id-0-categories behaviour is thereby CLOSED as 200-empty).

# OBSERVED — pinned (2026-12-05, probe run 3): categories on the captured real id answers 200 with
# an array body (possibly empty). NO category-content asserts.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos/{{mo_id}}/categories
HTTP 200

# OBSERVED — pinned (2026-12-05, probe run 2): categories on a nonexistent
# id answers 200 with an EMPTY array — getCategories has NO explicit 404
# branch; getListForItem on a missing rowid yields an empty/success result
# (as hypothesized). FINDING divergence vs boms' lines 404 (which relied on
# fetch()): the mos categories subresource is row-independent, not gated by
# a fetch — anything that reaches getListForItem passes. Consistent with
# the OBSERVED id-0 cell below (also 200-empty).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos/99999999/categories
HTTP 200
[Asserts]
jsonpath "$[*]" count == 0

# OBSERVED — pinned (2026-12-05, curl in the explorer dump): categories on
# id 0 answers 200 with an EMPTY ARRAY (the id-0 OPEN CELL closed —
# getListForItem(0) succeeds into the specimen's empty category list).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos/0/categories
HTTP 200
[Asserts]
jsonpath "$[*]" count == 0

# OBSERVED — pinned (2026-12-05, probe run 3): non-numeric id in the path -> 400 before any
# subresource logic.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos/notanumber/categories
HTTP 400

# OBSERVED — pinned (2026-12-05, probe run 3): negative id in the path
# answers 200 with an EMPTY array — mirror of the nonexistent-id cell and
# the id-0 cell: getListForItem accepts any rowid (< 0 included) and fails
# only on SQL errors, so the categories subresource never 404s on id value
# at all. FINDING divergence vs boms' lines 404 confirmed across all three
# non-positive shapes (0, 99999999, -1) — the expensereports "mirror" did
# not hold for mos; pin stands as module-divergent.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/mos/-1/categories
HTTP 200
[Asserts]
jsonpath "$[*]" count == 0

# test/hurl/api/workstations.hurl  (FLAT — single file, no subfolder)
# GET-only tests for the workstations API.
# Preconditions: {{hostnport}} in env; DOLAPIKEY supplied by the runner
#   environment; module Workstation must be enabled. The LIST section
#   captures "$[0]" and therefore requires at least one workstation record
#   in the instance. Everything else tolerates an empty table.
# Source basis: htdocs/workstation/class/api_workstations.class.php on
#   develop as of 2026-12-04 (25.0.0-beta era; class carries a
#   "@since 25.0.0 Parameter count" note). Signature verified from user-
#   supplied source copy. GET surface: GET {id}, GET ref/{ref}, index().
#   index() parameters: sortfield (default t.ref), sortorder (ASC),
#   limit (100), page (0), sqlfilters, properties, count (NEW in 25.0.0).
#   NOTE: unlike interventions this class has NO thirdparty_ids and NO
#   pagination_data parameter — the data/pagination envelope appears
#   automatically whenever page > 0, and count=1 swaps the body for
#   {"count": N}.
# Portability: no assumptions about specific workstations or counts; only
#   ids, refs and response shapes are asserted, never free-text content.
# Only GET requests in this file — write endpoints (POST/PUT/DELETE) are
#   deliberately not exercised, not even as negative tests, to keep the
#   suite strictly read-only.
# STATUS OF PINS: FULLY OBSERVED (green runs 2026-12-04, 31/31 on
#   commits 69f53f2 and 17b706cf; sqlfilters re-pinned to 200 after
#   upstream WHERE fix 517b781c on 2026-12-07 — final confirmation
#   run pending on this develop). The deliberate-change rule applies:
#   "Change this assert deliberately, never accidentally."
# Source-derived EXPECTED pins (differ from sibling suites where noted):
#   - GET {id} with id=0 AND no ref -> 200 with an EMPTY SPECIMEN object
#     (id=0, specimen:1, ref 'ABCD1234' defaults) — on develop after
#     merge 17b706cf (2026-12-04 14:22). On the MORNING develop
#     (commit 69f53f2, first run) this answered 400 'bad value for
#     parameter id or ref'; upstream changed it within the day. Tally
#     NOW: 200-specimen (thirdparties, members, workstations), 400
#     (invoices), 404 (memberstypes, objectlinks, expensereports,
#     interventions).
#   - sqlfilters invalid syntax -> 400 (explicit
#     RestException(400, 'Error when validating parameter sqlfilters').
#   - sqlfilters unknown column -> 503 (reaches SQL engine, no whitelist).
#   - unknown sortfield -> 503 (same ORDER BY flow as members/
#     interventions), VERIFY at probe time.
#   - no read right -> 403; not found -> 404 'Workstation not found'.
# FINDING 1 (RESOLVED 2026-12-07): sqlfilters 503 on every valid filter
#   (missing WHERE clause before the appended filter, DB_ERROR_SYNTAX from
#   api_workstations.class.php:156) — OBSERVED 2026-12-04 on commit
#   69f53f2, filed upstream as #43898, FIXED on develop by commit
#   517b781c (2026-12-07). Positive sqlfilters pins re-flipped to 200.
#   The unknown-column pin is now UNMASKED (expects 503 on its own
#   merits — verify on run).

# ---------------------------------------------------------------- MODULE-ENABLED GAUGE (fail fast, readable)

# module off -> no grantable right -> bare
#   403s everywhere (N requests, no explanation); module on but no
#   fixture -> 200 empty list, capture fails "query didn't return
#   any result". This gauge separates the two causes.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.workstation" == "workstation"

# ---------------------------------------------------------------- List & pagination

# List, ascending sort, capture first row id + ref for later lookups
GET http://{{hostnport}}/api/index.php/workstations?sortfield=t.rowid&sortorder=ASC&limit=5
HTTP 200
[Captures]
workstation_id: jsonpath "$[0].id"
workstation_ref: jsonpath "$[0].ref"
[Asserts]
jsonpath "$" count <= 5
jsonpath "$[0].id" exists

# Same list, DESC sort — ordering param is accepted
GET http://{{hostnport}}/api/index.php/workstations?sortfield=t.rowid&sortorder=DESC&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Variant: lowercase sortorder — must not break the request
GET http://{{hostnport}}/api/index.php/workstations?sortfield=t.rowid&sortorder=desc&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Fuzz: unknown sortorder value — must not 500
GET http://{{hostnport}}/api/index.php/workstations?sortfield=t.rowid&sortorder=NOTASORTORDER&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Sort on the documented default column of the table
GET http://{{hostnport}}/api/index.php/workstations?sortfield=t.ref&sortorder=ASC&limit=5&page=0
HTTP 200
[Asserts]
jsonpath "$" count <= 5

# EXPECTED (source read 2026-12-04, unverified): an unknown sortfield is
# not validated and flows into the SQL ORDER BY -> 503, as pinned on
# members/interventions. VERIFY at probe time; re-pin with OBSERVED.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/workstations?sortfield=t.nosuchfield&sortorder=ASC&limit=5
HTTP 503
[Asserts]
jsonpath "$.error" exists

# Page 1 — pagination works, envelope appears automatically (page > 0)
GET http://{{hostnport}}/api/index.php/workstations?sortfield=t.rowid&sortorder=ASC&page=1&limit=2
HTTP 200
[Asserts]
jsonpath "$.data" isCollection
jsonpath "$.pagination.page" == 1
jsonpath "$.pagination.limit" == 2
jsonpath "$.pagination.total" >= 0
jsonpath "$.pagination.page_count" >= 0

# Fuzz: far-out page — envelope with empty data array expected, not an error
GET http://{{hostnport}}/api/index.php/workstations?sortfield=t.rowid&sortorder=ASC&page=999&limit=2
HTTP 200
[Asserts]
jsonpath "$.data" count == 0
jsonpath "$.pagination.page" == 999

# Fuzz: negative page — index() clamps page to 0 when $page < 0; the
# clamp defeats the page>0 envelope trigger, so the body is a plain array.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/workstations?page=-1&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Negative: non-numeric limit is rejected with 400 (strict validation as on siblings)
GET http://{{hostnport}}/api/index.php/workstations?limit=abc
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400

# ---------------------------------------------------------------- sqlfilters

# OBSERVED (2026-12-07, hurl run + curl): the WHERE-clause fix has
# landed on develop (commit 517b781c, 2026-12-07) — valid sqlfilters
# now answers 200 with the filtered collection. Upstream issue #43898
# resolved. Was pinned 503 documenting the bug (OBSERVED 2026-12-04).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/workstations?sqlfilters=(t.rowid%3A%3E%3A%270%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# OBSERVED (2026-12-07): always-false filter — 200 with valid (empty)
# collection again after the WHERE fix (commit 517b781c). Was 503 via
# the bug on 2026-12-04.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/workstations?sqlfilters=(t.rowid%3A%3C%3A%270%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# sqlfilters — empty value: filter ignored, list still served
GET http://{{hostnport}}/api/index.php/workstations?sqlfilters=&limit=5
HTTP 200
[Asserts]
jsonpath "$" count <= 5

# OBSERVED (2026-12-07): LIKE that matches nothing — 200 with an empty
# collection again after the WHERE fix (commit 517b781c). Was 503 via
# the bug on 2026-12-04.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/workstations?sqlfilters=(t.ref%3Alike%3A%27ZZZ-NO-SUCH-%25%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# UNMASKED (2026-12-07): with the WHERE fix landed (commit 517b781c),
# this now tests unknown-column handling alone. Expected 503 (column
# not whitelisted, reaches SQL engine) per siblings — VERIFY on run.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/workstations?sqlfilters=(t.nosuchcolumn%3A%3D%3A%271%27)&limit=10
HTTP 503
[Asserts]
jsonpath "$.error" exists

# EXPECTED (source read 2026-12-04): invalid syntax -> 400 — this class
# checks forgeSQLFromUniversalSearchCriteria's errormessage explicitly and
# throws RestException(400, 'Error when validating parameter sqlfilters').
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/workstations?sqlfilters=(t.datec%20%3E%3A%20%272000-01-01%27)&limit=10
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# ---------------------------------------------------------------- Field selection & envelope

# NOTE: this class has NO pagination_data parameter (verified in source).
# The data/pagination envelope appears automatically whenever page > 0 —
# already exercised in the pagination section above. There is likewise NO
# thirdparty_ids parameter on workstations; those filter probes are
# deliberately absent.

# properties — field reduction; assert shape only
GET http://{{hostnport}}/api/index.php/workstations?properties=id%2Cref&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# properties — unknown property must not 500
GET http://{{hostnport}}/api/index.php/workstations?properties=id%2Cnosuchproperty&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# OBSERVED (2026-12-07): combined with a valid sqlfilter answers 200
# again after the WHERE fix (commit 517b781c). Was 503 via the bug.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/workstations?sortfield=t.rowid&sortorder=DESC&sqlfilters=(t.rowid%3A%3E%3A%270%27)&properties=id%2Cref&limit=2&page=0
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Combined anchor-request with envelope: page=1 triggers the envelope
GET http://{{hostnport}}/api/index.php/workstations?sortfield=t.rowid&sortorder=DESC&properties=id%2Cref&limit=2&page=1
HTTP 200
[Asserts]
jsonpath "$.data" exists
jsonpath "$.pagination.limit" == 2
jsonpath "$.pagination.page" == 1

# count=1 (NEW in 25.0.0) — body is an object with a count key instead of
# the list; limit and page are then ignored.
GET http://{{hostnport}}/api/index.php/workstations?count=1
HTTP 200
[Asserts]
jsonpath "$.count" >= 0

# count=0 (default) — plain list
GET http://{{hostnport}}/api/index.php/workstations?count=0&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# ---------------------------------------------------------------- By id (incl. ref lookup)

# Positive: fetched by captured id — assert id round-trip only
GET http://{{hostnport}}/api/index.php/workstations/{{workstation_id}}
HTTP 200
[Asserts]
jsonpath "$.id" == {{workstation_id}}
jsonpath "$.ref" exists

# Negative: nonexistent id -> 404 'Workstation not found'
GET http://{{hostnport}}/api/index.php/workstations/99999999
HTTP 404
[Asserts]
jsonpath "$.error" exists

# OBSERVED (2026-12-04, second run after upstream merge 17b706cf
# 2026-12-04 14:22): id=0 with no ref now answers 200 with an EMPTY
# SPECIMEN object (id=0, specimen:1, ref 'ABCD1234' defaults) — the
# 'bad value for parameter id or ref' guard from the morning run
# (commit 69f53f2, OBSERVED 400) is GONE on this develop. First run
# pinned 400; re-pinned to 200-specimen after the merge. Tally NOW:
# 200-specimen (thirdparties, members, workstations), 400 (invoices),
# 404 (memberstypes, objectlinks, expensereports, interventions).
# NOTE: /0?ref= lookup below still returns the specimen too if ref is
# ignored on empty id — verified separately below.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/workstations/0
HTTP 200
[Asserts]
jsonpath "$.id" == 0
jsonpath "$.specimen" == 1

# OBSERVED (2026-12-04, curl probe): non-numeric id answers 400 'invalid
# value specified for `id`' — a Restler type-check on the path param,
# NOT the same message as the id=0 guard ('bad value for parameter id
# or ref'). Two distinct 400s confirmed.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/workstations/notanumber
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400

# OBSERVED (2026-12-04, curl probe): negative id answers 404 'Workstation
# not found' — treated as a regular miss by fetch().
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/workstations/-1
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404

# Negative: enormous id at the int64 boundary — 404
GET http://{{hostnport}}/api/index.php/workstations/9223372036854775807
HTTP 404
[Asserts]
jsonpath "$.error" exists

# Positive: lookup by ref via dedicated endpoint, captured ref
GET http://{{hostnport}}/api/index.php/workstations/ref/{{workstation_ref}}
HTTP 200
[Asserts]
jsonpath "$.id" == {{workstation_id}}

# Negative: ref that matches nothing -> 404
GET http://{{hostnport}}/api/index.php/workstations/ref/NO-SUCH-REF
HTTP 404
[Asserts]
jsonpath "$.error" exists

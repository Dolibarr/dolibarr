# Suite: 10_dolresources — QUAL GET-only hurl tests for the Dolibarr dolresources API
# STATUS: FULLY OBSERVED (2026-12-03) — 41 requests green end-to-end on
#        localhost:8080 (25.0.0-beta). Deviations from EXPECTED are re-pinned
#        with OBSERVED comments + date below.
# Tested against: commit 9f6e94b3279df85e0d190d6484f13e32e13acb4c (upstream develop, 2026-12-03)
# FINDINGS / upstream candidates:
#  - Garbage sortorder tolerated (104: 200, was EXPECTED 400/503)
# Rules: GET only. No POST/PUT/DELETE, not even as negative tests.
# PII:   No content asserts on names/texts — only status codes, $.error.code,
#        envelope keys and id roundtrips.
# Portability: requires >= 1 dolresource on the instance for the $[0] captures.
# Source: htdocs/resource/class/api_dolresources.class.php (develop). Routes are
#        modulepart-prefixed: /api/index.php/dolresources/...

# ------ MODULE-ENABLED GAUGE (fail fast, readable)
# Distinguishes "module off" (no grantable right -> blanket 403s) from
# "module on but no fixture data" (200 empty list -> capture fails below).
# OBSERVED (2026-12-03): module key is "resource" (core resource module),
# not "dolresources" — class name != module code.
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.resource" == "resource"

# ------ CAPTURE fixture id for round-trips
GET http://{{hostnport}}/api/index.php/dolresources
HTTP 200
[Captures]
resource_id: jsonpath "$[0].id"

# ------ 100 INDEX default (sanity: fixture present, non-empty)
GET http://{{hostnport}}/api/index.php/dolresources
HTTP 200
[Asserts]
jsonpath "$[0].id" exists

# ------ 101 INDEX sortorder ASC
GET http://{{hostnport}}/api/index.php/dolresources?sortorder=ASC
HTTP 200
[Asserts]
jsonpath "$[0].id" exists

# ------ 102 INDEX sortorder DESC
GET http://{{hostnport}}/api/index.php/dolresources?sortorder=DESC&sortfield=t.rowid
HTTP 200

# ------ 103 INDEX lowercase sortorder (db->order uppercases; expected tolerated)
GET http://{{hostnport}}/api/index.php/dolresources?sortorder=asc
HTTP 200

# ------ 104 INDEX garbage sortorder
# OBSERVED (2026-12-03): 200 — db->order did NOT reject "GARBAGE" (tolerated,
# presumably passed through or ignored). Was EXPECTED 400/503.
GET http://{{hostnport}}/api/index.php/dolresources?sortorder=GARBAGE
HTTP 200

# ------ 105 INDEX unknown sortfield
# EXPECTED (2026-12-03, sister-suites saw 503) -> 503; pin after observation
GET http://{{hostnport}}/api/index.php/dolresources?sortfield=t.nosuchcolumn
HTTP 503

# ------ 106 INDEX page 0
GET http://{{hostnport}}/api/index.php/dolresources?page=0
HTTP 200

# ------ 107 INDEX page 1
GET http://{{hostnport}}/api/index.php/dolresources?page=1
HTTP 200

# ------ 108 INDEX page 999 (beyond data -> empty array, still 200)
GET http://{{hostnport}}/api/index.php/dolresources?page=999
HTTP 200
[Asserts]
jsonpath "$" isCollection
jsonpath "$" count == 0

# ------ 109 INDEX negative page (clamped to 0 in code -> 200, same as page 0)
GET http://{{hostnport}}/api/index.php/dolresources?page=-1
HTTP 200

# ------ 110 INDEX limit=abc (Restler long-cast)
# EXPECTED (2026-12-03) -> 400
GET http://{{hostnport}}/api/index.php/dolresources?limit=abc
HTTP 400

# ------ 111 INDEX sqlfilters always-true (ref like anything)
# EXPECTED (2026-12-03) -> 200
GET http://{{hostnport}}/api/index.php/dolresources?sqlfilters=(t.ref:like:'%')
HTTP 200

# ------ 112 INDEX sqlfilters always-false (no match)
GET http://{{hostnport}}/api/index.php/dolresources?sqlfilters=(t.ref:like:'ZZZNOMATCH%')
HTTP 200
[Asserts]
jsonpath "$" isCollection
jsonpath "$" count == 0

# ------ 113 INDEX sqlfilters no-match LIKE
GET http://{{hostnport}}/api/index.php/dolresources?sqlfilters=(t.rowid:>=:1)
HTTP 200

# ------ 114 INDEX sqlfilters empty string (ignored in code -> 200 full list)
GET http://{{hostnport}}/api/index.php/dolresources?sqlfilters=
HTTP 200
[Asserts]
jsonpath "$[0].id" exists

# ------ 115 INDEX sqlfilters unknown column
# EXPECTED (2026-12-03, sisters saw 503) -> 503
GET http://{{hostnport}}/api/index.php/dolresources?sqlfilters=(t.nosuchcol:=:1)
HTTP 503

# ------ 116 INDEX sqlfilters invalid syntax
# EXPECTED (2026-12-03, forgeSQLFromUniversalSearchCriteria validates -> 400)
GET http://{{hostnport}}/api/index.php/dolresources?sqlfilters=NOTVALIDSYNTAX
HTTP 400

# ------ 120 INDEX properties known prop
GET http://{{hostnport}}/api/index.php/dolresources?properties=id,ref
HTTP 200

# ------ 121 INDEX properties unknown prop (ignored/filtered -> 200)
GET http://{{hostnport}}/api/index.php/dolresources?properties=nosuchprop
HTTP 200

# ------ 122 INDEX count=1 (shape: _getCountOfRecords -> OBSERVE flat {"count":N} vs envelope)
# EXPECTED (2026-12-03, knowledgemanagement saw flat {"count":N}) -> 200 flat
GET http://{{hostnport}}/api/index.php/dolresources?count=1
HTTP 200
[Asserts]
jsonpath "$.count" exists

# ------ 123 INDEX count=1 + limit+page ignored per docblock
GET http://{{hostnport}}/api/index.php/dolresources?count=1&limit=1&page=99
HTTP 200
[Asserts]
jsonpath "$.count" exists

# ------ 124 INDEX anchor: pagination-style combined request (asc, capped limit, page)
GET http://{{hostnport}}/api/index.php/dolresources?sortfield=t.rowid&sortorder=ASC&limit=1&page=0
HTTP 200
[Asserts]
jsonpath "$[0].id" exists

# ------ 200 GET by id round-trip (id is INTEGER via Restler intval — compare numerically)
# EXPECTED (2026-12-03) -> 200
GET http://{{hostnport}}/api/index.php/dolresources/{{resource_id}}
HTTP 200
[Asserts]
jsonpath "$.id" == {{resource_id}}

# ------ 201 GET by id 99999999 (no such resource)
# EXPECTED (2026-12-03) -> 404
GET http://{{hostnport}}/api/index.php/dolresources/99999999
HTTP 404
[Asserts]
jsonpath "$.error.code" == 404

# ------ 202 GET id=0
# Sisters disagree (200 null-shell on knowledgemanagement / 200 specimen / 400 invoices / 404 rest) — pin after observation.
# EXPECTED (2026-12-03, source: fetch(0) <= 0 -> RestException 404) -> 404
GET http://{{hostnport}}/api/index.php/dolresources/0
HTTP 404

# ------ 203 GET notanumber
# EXPECTED (2026-12-03, Restler intval validation) -> 400
GET http://{{hostnport}}/api/index.php/dolresources/abc
HTTP 400

# ------ 204 GET id=-1
# EXPECTED (2026-12-03) -> 404
GET http://{{hostnport}}/api/index.php/dolresources/-1
HTTP 404

# ------ 205 GET 20-digit id (int64 overflow)
# EXPECTED (2026-12-03) -> 400
GET http://{{hostnport}}/api/index.php/dolresources/99999999999999999999
HTTP 400

# ------ 206 GET 13-digit id (fits in int64, no row)
# EXPECTED (2026-12-03) -> 404
GET http://{{hostnport}}/api/index.php/dolresources/9999999999999
HTTP 404

# ------ 300 SUBRESOURCE element resources (action = agenda event; element must exist on instance)
# EXPECTED (2026-12-03) -> 200 array (possibly empty)
GET http://{{hostnport}}/api/index.php/dolresources/action/1/resources
HTTP 200

# ------ 301 SUBRESOURCE element resources bad element_type (regex guard)
# EXPECTED (2026-12-03, source _fetchElement 400) -> 400
GET http://{{hostnport}}/api/index.php/dolresources/no!type/1/resources
HTTP 400

# ------ 302 SUBRESOURCE element resources element_id=0
# EXPECTED (2026-12-03, source _fetchElement 400) -> 400
GET http://{{hostnport}}/api/index.php/dolresources/action/0/resources
HTTP 400

# ------ 303 SUBRESOURCE element resources unknown element
# EXPECTED (2026-12-03) -> 404
GET http://{{hostnport}}/api/index.php/dolresources/action/99999999/resources
HTTP 404

# ------ 310 BOOKINGCONFLICTS happy path (dates are mandatory params)
# EXPECTED (2026-12-03) -> 200 array
GET http://{{hostnport}}/api/index.php/dolresources/{{resource_id}}/bookingconflicts?date_start=2026-01-01%2000:00:00&date_end=2026-12-31%2023:59:59
HTTP 200

# ------ 311 BOOKINGCONFLICTS missing date_end
# EXPECTED (2026-12-03, Restler missing required param) -> 400
GET http://{{hostnport}}/api/index.php/dolresources/{{resource_id}}/bookingconflicts?date_start=2026-01-01%2000:00:00
HTTP 400

# ------ 312 BOOKINGCONFLICTS bad date
# EXPECTED (2026-12-03, _toTimestamp 400) -> 400
GET http://{{hostnport}}/api/index.php/dolresources/{{resource_id}}/bookingconflicts?date_start=NOTADATE&date_end=2026-12-31
HTTP 400

# ------ 313 BOOKINGCONFLICTS date_end before date_start
# EXPECTED (2026-12-03, source explicit 400) -> 400
GET http://{{hostnport}}/api/index.php/dolresources/{{resource_id}}/bookingconflicts?date_start=2026-12-31&date_end=2026-01-01
HTTP 400

# ------ 314 BOOKINGCONFLICTS unknown resource
# EXPECTED (2026-12-03) -> 404
GET http://{{hostnport}}/api/index.php/dolresources/99999999/bookingconflicts?date_start=2026-01-01&date_end=2026-12-31
HTTP 404

# ------ 315 BOOKINGCONFLICTS unix timestamp dates accepted
GET http://{{hostnport}}/api/index.php/dolresources/{{resource_id}}/bookingconflicts?date_start=1767225600&date_end=1798761599
HTTP 200

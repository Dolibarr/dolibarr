# test/hurl/api/knowledgemanagement/10_knowledgemanagement.hurl
# GET-only tests for the knowledgemanagement (knowledgerecord) API.
# Preconditions: {{hostnport}} in env; DOLAPIKEY supplied by the runner
#   environment; module Knowledge Management (knowledgemanagement) must be
#   enabled. The LIST section captures "$[0]" and therefore requires at
#   least one knowledge record to exist on the instance. Everything else
#   tolerates an empty table.
# Portability: no assumptions about specific records or counts; only ids,
#   refs and response shapes are asserted, never free-text content
#   (records may carry question/answer texts and company names).
# Only GET requests in this file — write endpoints (POST/PUT/DELETE) are
#   deliberately not exercised, not even as negative tests, to keep the
#   suite strictly read-only.
#
# GET SURFACE (verified against develop blob + doxygen source of
#   api_knowledgemanagement.class.php, 2026-12-03):
#   - index(): sortfield, sortorder, limit, page, category, sqlfilters,
#     properties, pagination_data. NOTE: NO thirdparty_ids parameter on
#     this class — the docs-like wording on other classes does not apply;
#     the thirdparty_ids filter section known from interventions suite is
#     therefore ABSENT here by design.
#   - get(): GET knowledgerecords/{id}
#   - getCategories(): GET knowledgerecords/{id}/categories
#     (requires categorie->lire right, else 403)
#
# STATUS OF PINS: FULLY OBSERVED (probe runs 2026-12-03 and 2026-12-05).
#   Every status code and shape in this file has been confirmed against a
#   live 25.0.0-beta instance. Original pin baseline: develop cb401fa
#   (merge #43837); re-verified green on 9f6e94b (merge #43839); /0 pin
#   re-observed and updated on c0ba398 (merge #43895 era) after the
#   upstream fix of issue #43858. The deliberate-change rule applies:
#   "Change this assert deliberately, never accidentally."
# FINDINGS pinned across the module (candidates for the upstream report):
#   FINDING 1 (OBSERVED 2026-12-03): category=1,2 (comma multi-category)
#     -> 400 "Invalid value specified for `category`. Expecting integer
#     value" — strict single-integer param; multi-category filtering is
#     impossible via the list endpoint.
#   FINDING 2 (OBSERVED 2026-12-03): count=1 returns a FLAT object
#     {"count":N}, ignoring pagination_data (both true and false) — the
#     docs prose "as an array with the key 'count'" is misleading.
#   FINDING 3 (OBSERVED 2026-12-03, REPORTED AS #43858, FIXED UPSTREAM
#     between cb401fa-era develop and c0ba398): GET /0 previously answered
#     200 with an EMPTY NULL-FILLED SHELL (all fields null, specimen:0)
#     instead of 404. On current develop (re-verified 2026-12-05) it
#     returns a genuine specimen (generated ref, specimen:1), matching the
#     thirdparties/members convention. Suite pin updated accordingly.
#   FINDING 4 (OBSERVED 2026-12-03): id depends on the int64 boundary —
#     beyond PHP_INT_MAX Restler rejects as 400 (invalid integer), a
#     valid int64 outside the table gives 404.
#   FINDING 5 (OBSERVED 2026-12-03): unvalidated sortfield on the
#     categories subresource — t.rowid reaches ORDER BY and yields 503
#     "Unknown column 't.rowid'" (table aliases as s; s.rowid works).
#   FINDING 6 (OBSERVED 2026-12-03, REPORTED, FIXED UPSTREAM c0ba398-era):
#     getCategories() previously performed NO existence check on the
#     knowledgerecord id — 0, -1 and nonexistent integer ids all answered
#     200 [] on /{id}/categories, inconsistent with by-id get(). All three
#     re-observed 2026-12-05: now answer 404 (existence check added).

# ---------------------------------------------------------------- Module registry check (guard — run first)

# Module-enabled gauge (fail fast, readable). Two failure modes that
# otherwise look identical from the outside:
#   - module off -> no grantable right -> bare 403s everywhere
#     (N requests, no explanation);
#   - module on but no fixture data -> 200 empty list, capture fails with
#     "query didn't return any result".
# This gauge separates the two causes before the suite runs.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.knowledgemanagement" == "knowledgemanagement"

# ---------------------------------------------------------------- List & pagination

# List, ascending sort, capture first row id for later lookups.
# REQUIRES at least one knowledgerecord on the instance (portability note
# in the header).
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=ASC&limit=5
HTTP 200
[Captures]
kr_id: jsonpath "$[0].id"
[Asserts]
jsonpath "$" count <= 5
jsonpath "$[0].id" exists

# Same list, DESC sort — ordering param is accepted
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=DESC&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Variant: lowercase sortorder — must not break the request
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=desc&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Fuzz: garbage sortorder value — must not 500 (not validated, like siblings)
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=NOTASORTORDER&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Sort on a documented column of the knowledgerecord table
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.ref&sortorder=ASC&limit=5&page=0
HTTP 200
[Asserts]
jsonpath "$" count <= 5

# Fuzz: unknown sortfield — siblings (members, memberstypes,
# interventions) pin unvalidated sortfield flowing into ORDER BY -> 503.
# OBSERVED (2026-12-03): 503
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.nosuchfield&sortorder=ASC&limit=5
HTTP 503
[Asserts]
jsonpath "$.error" exists

# Page 1 — pagination works, valid empty-or-shorter page
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=ASC&page=1&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Page 0 — explicit zero page is legal
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=ASC&page=0&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Fuzz: far-out page — empty array expected, not an error
# OBSERVED (2026-12-03): 200, count == 0
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=ASC&page=999&limit=2
HTTP 200
[Asserts]
jsonpath "$" count == 0

# Fuzz: negative page — must not 500 (coerced on memberstypes)
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?page=-1&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Negative: non-numeric limit is rejected with 400 (strict validation as on
# interventions/expensereports/members siblings)
# OBSERVED (2026-12-03): 400
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?limit=abc
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400

# ---------------------------------------------------------------- List filters (category)

# category filter with an id: expect a valid (possibly empty) collection.
# Assertion stays shape-only (PII rule).
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?category=1&limit=5
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Multi-category comma form
# OBSERVED (2026-12-03, hurl probe run + manual curl): REJECTED with 400
# "Bad Request: Invalid value specified for `category`. Expecting integer
# value" — the parameter is strictly single-integer (Restler long typing),
# NO comma/multi-id form exists on this class, unlike thirdparty_ids on
# orders-derived classes. Documented as "filter by category" only.
# FINDING / upstream candidate: multi-category filtering is impossible via
# the list endpoint; category assignment must be verified through the
# /{id}/categories subresource instead.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?category=1,2&limit=5
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# Garbage (non-numeric) category — strict validation
# OBSERVED (2026-12-03): 400
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?category=abc&limit=5
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# ---------------------------------------------------------------- sqlfilters

# sqlfilters — always-true filter on rowid
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sqlfilters=(t.rowid%3A%3E%3A%270%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" count <= 10

# sqlfilters — always-false filter: response shape must still be a valid
# collection
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sqlfilters=(t.rowid%3A%3C%3A%270%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# sqlfilters — empty value: filter ignored, list still served
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sqlfilters=&limit=5
HTTP 200
[Asserts]
jsonpath "$" count <= 5

# sqlfilters — LIKE that matches nothing: still a valid (empty) collection
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sqlfilters=(t.ref%3Alike%3A%27ZZZ-NO-SUCH-%25%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Fuzz: unknown column parses fine but produces invalid SQL -> 503
# (unvalidated column reaching ORDER BY/WHERE).
# OBSERVED (2026-12-03): 503
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sqlfilters=(t.nosuchcolumn%3A%3D%3A%271%27)&limit=10
HTTP 503
[Asserts]
jsonpath "$.error" exists

# Negative: sqlfilters with invalid syntax is rejected with 400 — the
# validator members showed ("Bad syntax of the search string"). Contrast:
# unknown-column above still reaches the SQL engine (503), so syntax IS
# validated but column names are not whitelisted.
# OBSERVED (2026-12-03): 400
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sqlfilters=(t.datec%20%3E%3A%20%272000-01-01%27)&limit=10
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# ---------------------------------------------------------------- Field selection & envelope

# properties — field reduction; assert shape only
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?properties=id%2Cref&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# properties — unknown property must not 500
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?properties=id%2Cnosuchproperty&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# pagination_data=true — envelope with pagination metadata
# OBSERVED (2026-12-03): 200 with data/pagination keys
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?limit=100&page=0&pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" exists
jsonpath "$.pagination.total" >= 0
jsonpath "$.pagination.page" >= 0
jsonpath "$.pagination.page_count" >= 0
jsonpath "$.pagination.limit" == 100

# pagination_data=false — plain array, no envelope
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?limit=5&pagination_data=false
HTTP 200
[Asserts]
jsonpath "$" isCollection

# count=1 (25.0, documented in the explorer): returns only the number of
# records matching the filters, as an object with the key 'count', instead
# of the list (limit and page are then ignored).
# OBSERVED (2026-12-03, hurl probe run + curl): body is a FLAT object
# {"count":<N>} — NO data/pagination envelope despite the 25.0 envelope
# work. The prose "as an array with the key 'count'" in the docs is
# misleading: the actual shape is a bare object, not wrapped in an array
# and not inside $.data.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?count=1
HTTP 200
[Asserts]
jsonpath "$.count" >= 0

# Combined anchor-request: sort + filter + projection + pagination envelope
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=DESC&sqlfilters=(t.rowid%3A%3E%3A%270%27)&properties=id%2Cref&limit=2&page=0&pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" exists
jsonpath "$.pagination.limit" == 2

# ---------------------------------------------------------------- By id

# Positive: fetched by captured id — id round-trip.
# OBSERVED (2026-12-03, hurl probe run): id arrives as INTEGER — Restler
# applies its intval type-fix, so the roundtrip must compare numerically,
# not as a string ("{{kr_id}}" would be string "1" vs integer 1).
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/{{kr_id}}
HTTP 200
[Asserts]
jsonpath "$.id" == {{kr_id}}

# Negative: nonexistent id -> 404
# OBSERVED (2026-12-03): 404
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/99999999
HTTP 404
[Asserts]
jsonpath "$.error" exists

# id=0 with no ref/ref_ext. History: originally answered 200 with an EMPTY
# NULL-FILLED SHELL (all fields null, "specimen": 0) — reported upstream as
# issue #43858. FIXED upstream on current develop: GET /0 now returns a
# genuine specimen object (generated example values, "specimen": 1),
# matching the thirdparties/members convention.
# OBSERVED (2026-12-05, hurl run on develop c0ba398, merge #43895 era):
# id == 0, ref populated, specimen == 1.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/0
HTTP 200
[Asserts]
jsonpath "$.id" == 0
jsonpath "$.ref" exists
jsonpath "$.specimen" == 1

# Negative: non-numeric id — type-checked as on siblings
# OBSERVED (2026-12-03): 400
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/notanumber
HTTP 400
[Asserts]
jsonpath "$.error" exists

# Negative: negative id — 404 like nonexistent ids
# OBSERVED (2026-12-03): 404
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/-1
HTTP 404
[Asserts]
jsonpath "$.error" exists

# Negative: enormous id beyond any real rowid.
# OBSERVED (2026-12-03, hurl probe run + curl): the answer depends on the
# int64 boundary, NOT length. A 20-digit id exceeds PHP_INT_MAX (~9.2e18),
# so Restler rejects it as non-integer -> 400 "Invalid value specified for
# `id`. Expecting integer value". A 13-digit id is a valid int64 outside
# the table -> fetch fails -> 404 "KnowledgeRecord not found". Both sides
# pinned below.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/99999999999999999999
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# Large-but-valid int64 id outside the table -> 404 (int64-valid, table-miss)
# OBSERVED (2026-12-03, curl): 404 "Not Found: KnowledgeRecord not found"
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/9999999999999
HTTP 404
[Asserts]
jsonpath "$.error" exists

# ---------------------------------------------------------------- Subresource: categories

# Categories of the captured knowledgerecord. getCategories() requires the
# categorie->lire right on the API user; a user without it should see 403.
# On the standard admin-key fixture the right is granted, so the expected
# answer is 200 with a collection (possibly empty).
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/{{kr_id}}/categories
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Categories with sort/pagination parameters (documented on getCategories).
# OBSERVED (2026-12-03, hurl probe run + curl): the categories table aliases
# as `s` (default sortfield "s.rowid" in the getCategories signature) — a
# `t.`-prefixed sortfield reaches the SQL engine unvalidated and yields
# 503 "Error when retrieve category list : Unknown column 't.rowid' in
# 'ORDER BY'" (getListForItem returns <0, translated to 503 by
# getCategories()). FINDING: unvalidated sortfield on this subresource.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/{{kr_id}}/categories?sortfield=t.rowid&sortorder=ASC&limit=5&page=0
HTTP 503
[Asserts]
jsonpath "$.error.code" == 503

# Same request with the CORRECT alias prefix — s.rowid — must serve a
# sorted collection
# OBSERVED (2026-12-03): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/{{kr_id}}/categories?sortfield=s.rowid&sortorder=ASC&limit=5&page=0
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Nonexistent id on the subresource.
# HISTORY: originally answered 200 with [] — getCategories() performed NO
# existence check on the knowledgerecord id (part of FINDING 6, see below).
# OBSERVED (2026-12-05, hurl run on develop c0ba398, after the upstream fix
# wave around issue #43858): now answers 404 — an existence check has been
# added. FINDING 6 considered fixed; companion requests 0/categories and
# -1/categories re-observed in the same run.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/99999999/categories
HTTP 404
[Asserts]
jsonpath "$.error" exists

# Non-numeric id on the subresource — type-checked with 400
# OBSERVED (2026-12-03): 400
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/abc/categories
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# id=0 on the subresource — falsy-id check resolved.
# HISTORY: originally answered 200 (empty collection) — part of the missing
# existence check (FINDING 6).
# OBSERVED (2026-12-05, hurl run on develop c0ba398): 404, same upstream
# fix as 99999999/categories.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/0/categories
HTTP 404
[Asserts]
jsonpath "$.error" exists

# Negative id on the subresource.
# HISTORY: originally answered 200 (empty collection) — part of the missing
# existence check (FINDING 6).
# OBSERVED (2026-12-05, hurl run on develop c0ba398): 404, same upstream
# fix as 99999999/categories.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/-1/categories
HTTP 404
[Asserts]
jsonpath "$.error" exists

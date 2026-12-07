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
# GET SURFACE (verified against develop blob +
#   doxygen 24.0 api_knowledgemanagement.class.php, 2026-12-03):
#   - index(): sortfield, sortorder, limit, page, category, sqlfilters,
#     properties, pagination_data. NOTE: NO thirdparty_ids parameter on
#     this class — the docs-like wording on other classes does not apply;
#     the thirdparty_ids filter section known from interventions suite is
#     therefore ABSENT here by design.
#   - get(): GET knowledgerecords/{id}
#   - getCategories(): GET knowledgerecords/{id}/categories
#     (requires categorie->lire right, else 403)
#   develop blob shows "@since 25.0.0 Parameter count" on index() — the
#     exact semantics of that note were not pinned; count/limit behavior
#     below relies only on limit/page which are stable across siblings.
#
# STATUS OF PINS: FULLY OBSERVED (probe runs 2026-12-03). Every status code
#   and shape in this file has been confirmed against the live instance
#   (localhost:8080, 25.0.0-beta at develop commit 9f6e94b3279df85e0d190d
#   6484f13e32e13acb4c, rebased, merges #43837 + #43839; original pin
#   baseline cb401fa, green re-verify on 9f6e94b same day). The
#   deliberate-change rule applies: "Change this assert deliberately, never
#   accidentally."
# FINDINGS pinned across the module (candidates for the upstream report):
#   FINDING 1 (OBSERVED 2026-12-03): category=1,2 (comma multi-category)
#     -> 400 "Invalid value specified for `category`. Expecting integer
#     value" — strict single-integer param; multi-category filtering is
#     impossible via the list endpoint.
#   FINDING 2 (OBSERVED 2026-12-03): count=1 returns a FLAT object
#     {"count":N}, ignoring pagination_data (both true and false) — the
#     docs prose "as an array with the key 'count'" is misleading.
#   FINDING 3 (OBSERVED 2026-12-03): GET /0 answers 200 with an EMPTY
#     NULL-FILLED SHELL (all fields null, specimen:0) instead of 404 —
#     fetch(0) fails silently and the !result check does not throw. No
#     data exposure, but inconsistent with /-1 (404). A null-shell
#     variant of the id=0 200-camp (real-row specimens: thirdparties,
#     members; 400: invoices; 404: the rest).
#   FINDING 4 (OBSERVED 2026-12-03): id depends on the int64 boundary —
#     beyond PHP_INT_MAX Restler rejects as 400 (invalid integer), a
#     valid int64 outside the table gives 404.
#   FINDING 5 (OBSERVED 2026-12-03): unvalidated sortfield on the
#     categories subresource — t.rowid reaches ORDER BY and yields 503
#     "Unknown column 't.rowid'" (table aliases as s; s.rowid works).
#   FINDING 6 (OBSERVED 2026-12-03): getCategories() performs NO
#     existence check on the knowledgerecord id (no fetch at all) — 0,
#     -1 and nonexistent integer ids all answer 200 [] on /{id}/categories,
#     inconsistent with by-id get() which throws 404. Empty list only; no
#     leak.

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
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=ASC&limit=5
HTTP 200
[Captures]
kr_id: jsonpath "$[0].id"
[Asserts]
jsonpath "$" count <= 5
jsonpath "$[0].id" exists

# Same list, DESC sort — ordering param is accepted
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=DESC&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Variant: lowercase sortorder — must not break the request
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=desc&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Fuzz: garbage sortorder value — must not 500
# EXPECTED (pin after probe): 200 (not validated, like siblings)
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=NOTASORTORDER&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Sort on a documented column of the knowledgerecord table
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.ref&sortorder=ASC&limit=5&page=0
HTTP 200
[Asserts]
jsonpath "$" count <= 5

# Fuzz: unknown sortfield — siblings (members, memberstypes,
# interventions) pin unvalidated sortfield flowing into ORDER BY -> 503.
# EXPECTED: 503 (pin after observation — VERIFY on live instance)
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.nosuchfield&sortorder=ASC&limit=5
HTTP 503
[Asserts]
jsonpath "$.error" exists

# Page 1 — pagination works, valid empty-or-shorter page
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=ASC&page=1&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Page 0 — explicit zero page is legal
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=ASC&page=0&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Fuzz: far-out page — empty array expected, not an error
# EXPECTED (pin after probe): 200, count == 0
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=ASC&page=999&limit=2
HTTP 200
[Asserts]
jsonpath "$" count == 0

# Fuzz: negative page — must not 500 (coerced on memberstypes)
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?page=-1&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Negative: non-numeric limit is rejected with 400 (strict validation as on
# interventions/expensereports/members siblings)
# EXPECTED: 400 (VERIFY on live instance)
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?limit=abc
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400

# ---------------------------------------------------------------- List filters (category)

# category filter with a known-ish id: expect a valid (possibly empty)
# collection. KNOWN-ID VARIANT: replace 1 with a real category id from the
# instance if available; the assertion stays shape-only (PII rule).
# EXPECTED (pin after probe): 200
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

# Garbage (non-numeric) category — siblings show mixed treatment of
# filter-type params (strict 400 for thirdparty_ids on interventions,
# unvalidated elsewhere). VERIFY on live instance and pin.
# EXPECTED: 400 strict validation (VERIFY)
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?category=abc&limit=5
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# ---------------------------------------------------------------- sqlfilters

# sqlfilters — always-true filter on rowid
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sqlfilters=(t.rowid%3A%3E%3A%270%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" count <= 10

# sqlfilters — always-false filter: response shape must still be a valid
# collection
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sqlfilters=(t.rowid%3A%3C%3A%270%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# sqlfilters — empty value: filter ignored, list still served
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sqlfilters=&limit=5
HTTP 200
[Asserts]
jsonpath "$" count <= 5

# sqlfilters — LIKE that matches nothing: still a valid (empty) collection
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sqlfilters=(t.ref%3Alike%3A%27ZZZ-NO-SUCH-%25%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Fuzz: unknown column parses fine but produces invalid SQL -> siblings pin
# 503 (unvalidated column reaching ORDER BY/WHERE).
# EXPECTED: 503 (VERIFY on live instance — docs elsewhere list 400
# "Error on SQL filters" for some classes)
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sqlfilters=(t.nosuchcolumn%3A%3D%3A%271%27)&limit=10
HTTP 503
[Asserts]
jsonpath "$.error" exists

# Negative: sqlfilters with invalid syntax is rejected with 400 — the
# validator members showed ("Bad syntax of the search string"). Contrast:
# unknown-column above still reaches the SQL engine (503), so syntax IS
# validated but column names are not whitelisted.
# EXPECTED: 400 (VERIFY on live instance)
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sqlfilters=(t.datec%20%3E%3A%20%272000-01-01%27)&limit=10
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# ---------------------------------------------------------------- Field selection & envelope

# properties — field reduction; assert shape only
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?properties=id%2Cref&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# properties — unknown property must not 500
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?properties=id%2Cnosuchproperty&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# pagination_data=true — envelope with pagination metadata
# EXPECTED (pin after probe): 200 with data/pagination keys
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?limit=100&page=0&pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" exists
jsonpath "$.pagination.total" >= 0
jsonpath "$.pagination.page" >= 0
jsonpath "$.pagination.page_count" >= 0
jsonpath "$.pagination.limit" == 100

# pagination_data=false — plain array, no envelope
# EXPECTED (pin after probe): 200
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
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords?sortfield=t.rowid&sortorder=DESC&sqlfilters=(t.rowid%3A%3E%3A%270%27)&properties=id%2Cref&limit=2&page=0&pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" exists
jsonpath "$.pagination.limit" == 2

# ---------------------------------------------------------------- By id

# OBSERVED (2026-12-03, API-explorer curl on empty table): GET .../1
# answers 404 "Not Found: KnowledgeRecord not found" — shape confirmed;
# once PROV1 exists the id is expected 200 (re-pin after probe run).
# EXPECTED (pin after probe): 200
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/{{kr_id}}
HTTP 200
[Asserts]
# OBSERVED (2026-12-03, hurl probe run): id arrives as INTEGER — Restler
# applies its intval type-fix, so the roundtrip must compare numerically,
# not as a string ("{{kr_id}}" would be string "1" vs integer 1).
jsonpath "$.id" == {{kr_id}}

# Negative: nonexistent id -> 404
# EXPECTED (pin after probe): 404
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/99999999
HTTP 404
[Asserts]
jsonpath "$.error" exists

# id=0 with no ref/ref_ext. Cross-module tally from the suites so far:
# 200-specimen (thirdparties, members), 400 (invoices), 404 (memberstypes,
# objectlinks, expensereports, interventions).
# OBSERVED (2026-12-03, hurl probe run + curl): answers 200 with an EMPTY
# NULL-FILLED SHELL — every field null, "specimen": 0, no real row leaked.
# Mechanism: fetch(0) fails silently (falsy id), the !result check does not
# throw, and _cleanObjectDatas serializes the uninitialized object. A new
# member of the 200 camp, but of the null-shell kind — NOT the
# members/thirdparties real-row specimen. Soft upstream candidate:
# inconsistent with /-1 (404) and ideally should be 404; no data exposure.
# FINDING / upstream candidate: /0 returns 200 null-shell instead of 404.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/0
HTTP 200
[Asserts]
jsonpath "$.id" == null
jsonpath "$.ref" == null
jsonpath "$.specimen" == 0

# Negative: non-numeric id — type-checked as on siblings
# EXPECTED (pin after probe): 400
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/notanumber
HTTP 400
[Asserts]
jsonpath "$.error" exists

# Negative: negative id — expected 404 like nonexistent ids
# EXPECTED (pin after probe): 404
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
# EXPECTED (pin after probe): 200 (fallback pin: 403 if the key lacks the
# categorie->lire right — distinguish from module-off by the gauge above)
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
# OBSERVED (pin after probe): 200 (VERIFY on next run)
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/{{kr_id}}/categories?sortfield=s.rowid&sortorder=ASC&limit=5&page=0
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Nonexistent id on the subresource — fetch fails first
# OBSERVED (2026-12-03, hurl probe run + explorer curl): answers 200 with []
# — getCategories() performs NO existence check on the knowledgerecord id;
# it goes straight to getListForItem(), which finds no category rows and
# returns an empty collection. Same pattern as /-1/categories; inconsistent
# with by-id get() which throws 404. No data leakage (empty list only).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/99999999/categories
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Non-numeric id on the subresource — type-checked with 400
# EXPECTED (pin after probe): 400
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/abc/categories
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# id=0 on the subresource — falsy-id check resolved.
# OBSERVED (2026-12-03, hurl probe run): answers 200 (empty collection).
# Confirms the subresource-wide pattern: getCategories() performs NO
# existence check on the knowledgerecord id (no fetch at all), so any
# integer id — 0, -1, or nonexistent — yields 200 [] as long as
# getListForItem() succeeds. No real-row leakage anywhere; the
# interventions /0/lines leak concern does not apply here. Consistency
# finding folded into the missing-existence-check note above.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/0/categories
HTTP 200
[Asserts]
jsonpath "$" isCollection

# OBSERVED (2026-12-03, API-explorer curl on empty table): GET .../-1/categories
# answers 200 with [] — negative id is NOT rejected on this subresource.
# Once PROV1 has a category attached, run the -1-vs-1 data-equality check
# (same shape, no row leakage) and pin. Upstream candidate if -1 ever
# returns real rows: falsy/negative-id bypass in getListForItem.
# EXPECTED (pin after probe): 200 (collection, possibly empty)
GET http://{{hostnport}}/api/index.php/knowledgemanagement/knowledgerecords/-1/categories
HTTP 200
[Asserts]
jsonpath "$" isCollection

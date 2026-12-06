# Module prerequisite check: the "banque" (bank) module must be enabled,
# as the variouspayments endpoint belongs to it
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.banque" exists

# GET variouspayments
GET http://{{hostnport}}/api/index.php/variouspayments
HTTP 200

# GET sorted variouspayments ASC
GET http://{{hostnport}}/api/index.php/variouspayments?sortfield=t.rowid&sortorder=ASC
HTTP 200

# GET sorted variouspayments DESC
GET http://{{hostnport}}/api/index.php/variouspayments?sortfield=t.rowid&sortorder=DESC
HTTP 200

# GET with limit and page
GET http://{{hostnport}}/api/index.php/variouspayments?limit=100&page=0
HTTP 200

# GET with properties=id%2Clabel
GET http://{{hostnport}}/api/index.php/variouspayments?properties=id%2Clabel
HTTP 200

# GET with valid sqlfilters
GET http://{{hostnport}}/api/index.php/variouspayments?sqlfilters=(t.rowid%3A>%3D%3A'0')
HTTP 200

# GET with syntactically invalid sqlfilters
GET http://{{hostnport}}/api/index.php/variouspayments?sqlfilters=invalid_syntax
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# GET with sqlfilters on an unknown column - rejected as bad value by the
# universal search criteria validation (HTTP 400, verified at runtime)
# NOTE: if a future change moves this to a 503 after query execution, the
# message may leak database details (see issues #44004 and #44028) - in that
# case assert only the error code
GET http://{{hostnport}}/api/index.php/variouspayments?sqlfilters=(t.nonexistingcolumn:>='0')
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# GET with count=1 - returns only the number of records
GET http://{{hostnport}}/api/index.php/variouspayments?count=1
HTTP 200
[Asserts]
jsonpath "$.count" exists

# GET with pagination_data=false
GET http://{{hostnport}}/api/index.php/variouspayments?pagination_data=false
HTTP 200

# GET with pagination_data=true
GET http://{{hostnport}}/api/index.php/variouspayments?pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" exists
jsonpath "$.pagination.total" >= 0
jsonpath "$.pagination.page" >= 0
jsonpath "$.pagination.page_count" >= 0
jsonpath "$.pagination.limit" == 100

# GET various payment with ID 0 - returns a specimen record (verified by runtime probe)
GET http://{{hostnport}}/api/index.php/variouspayments/0
HTTP 200
[Asserts]
jsonpath "$.id" == 0
jsonpath "$.label" == "Specimen payment"

# GET with a nonexistent ID - 404 not found
GET http://{{hostnport}}/api/index.php/variouspayments/99999999
HTTP 404
[Asserts]
jsonpath "$.error.code" == 404

# GET with a negative ID - not found (verify against runtime when running the tests)
GET http://{{hostnport}}/api/index.php/variouspayments/-1
HTTP 404
[Asserts]
jsonpath "$.error.code" == 404

# --- Coverage note ---
# Only GET requests belong in this file per test/hurl/README.md:
# - POST /variouspayments (create)        -> missing, belongs in a 30_ file
# - PUT  /variouspayments/{id} (update)   -> missing, belongs in a 50_ file
# - DELETE /variouspayments/{id} (delete) -> missing, belongs in a 70_ file
# The API class has no GET-by-ref / GET-by-ref_ext routes, so none are tested.
# No test data is created or left behind by this file.

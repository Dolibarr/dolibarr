# Check that the tax module is enabled
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.tax" exists

# GET localtaxes
GET http://{{hostnport}}/api/index.php/localtaxes
HTTP 200

# GET sorted localtaxes ASC
GET http://{{hostnport}}/api/index.php/localtaxes?sortfield=t.rowid&sortorder=ASC
HTTP 200

# GET sorted localtaxes DESC
GET http://{{hostnport}}/api/index.php/localtaxes?sortfield=t.rowid&sortorder=DESC
HTTP 200

# GET with limit and page
GET http://{{hostnport}}/api/index.php/localtaxes?limit=100&page=0
HTTP 200

# GET with properties=id%2Clabel
GET http://{{hostnport}}/api/index.php/localtaxes?properties=id%2Clabel
HTTP 200

# GET with count=1
GET http://{{hostnport}}/api/index.php/localtaxes?count=1
HTTP 200
[Asserts]
jsonpath "$.count" exists

# GET with pagination_data=false
GET http://{{hostnport}}/api/index.php/localtaxes?pagination_data=false
HTTP 200

# GET with pagination_data=true
GET http://{{hostnport}}/api/index.php/localtaxes?pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" exists
jsonpath "$.pagination.total" >= 0
jsonpath "$.pagination.page" >= 0
jsonpath "$.pagination.page_count" >= 0
jsonpath "$.pagination.limit" == 100

# GET with a valid sqlfilter
GET http://{{hostnport}}/api/index.php/localtaxes?sqlfilters=(t.rowid:>=:0)
HTTP 200

# GET with a syntactically invalid sqlfilter
GET http://{{hostnport}}/api/index.php/localtaxes?sqlfilters=invalid_filter
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" contains "Error when validating parameter sqlfilters"

# GET with a sqlfilter on an unknown column: currently a 503
# (known bug, reported in issue #43984, should be a 400)
GET http://{{hostnport}}/api/index.php/localtaxes?sqlfilters=(t.unknown_column:>=:0)
HTTP 503
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 503

# GET local tax with ID 0 - returns a specimen record (runtime-verified)
GET http://{{hostnport}}/api/index.php/localtaxes/0
HTTP 200
[Asserts]
jsonpath "$.id" == 0

# GET local tax with an unknown id
GET http://{{hostnport}}/api/index.php/localtaxes/999999999
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" contains "Local tax not found"

# GET localtaxes DOLAPIENTITY: 1
GET http://{{hostnport}}/api/index.php/localtaxes
DOLAPIENTITY: 1
HTTP 200

# GET localtaxes DOLAPIENTITY: 2
GET http://{{hostnport}}/api/index.php/localtaxes
DOLAPIENTITY: 2
HTTP 403
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 403
jsonpath "$.error.message" contains "Forbidden"

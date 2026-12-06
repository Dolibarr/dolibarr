# Check that the tax module is enabled
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.tax" exists

# GET vatpayments
GET http://{{hostnport}}/api/index.php/vatpayments
HTTP 200

# GET sorted vatpayments ASC
GET http://{{hostnport}}/api/index.php/vatpayments?sortfield=t.rowid&sortorder=ASC
HTTP 200

# GET sorted vatpayments DESC
GET http://{{hostnport}}/api/index.php/vatpayments?sortfield=t.rowid&sortorder=DESC
HTTP 200

# GET with limit and page
GET http://{{hostnport}}/api/index.php/vatpayments?limit=100&page=0
HTTP 200

# GET with properties=id%2Clabel
GET http://{{hostnport}}/api/index.php/vatpayments?properties=id%2Clabel
HTTP 200

# GET with count=1
GET http://{{hostnport}}/api/index.php/vatpayments?count=1
HTTP 200
[Asserts]
jsonpath "$.count" exists

# GET with pagination_data=false
GET http://{{hostnport}}/api/index.php/vatpayments?pagination_data=false
HTTP 200

# GET with pagination_data=true
GET http://{{hostnport}}/api/index.php/vatpayments?pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" exists
jsonpath "$.pagination.total" >= 0
jsonpath "$.pagination.page" >= 0
jsonpath "$.pagination.page_count" >= 0
jsonpath "$.pagination.limit" == 100

# GET with a valid sqlfilter
GET http://{{hostnport}}/api/index.php/vatpayments?sqlfilters=(t.rowid:>=:0)
HTTP 200

# GET with a syntactically invalid sqlfilter
GET http://{{hostnport}}/api/index.php/vatpayments?sqlfilters=invalid_filter
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" contains "Error when validating parameter sqlfilters"

# GET with a sqlfilter on an unknown column: currently a 503
# (known bug, reported in issue #43984, should be a 400)
GET http://{{hostnport}}/api/index.php/vatpayments?sqlfilters=(t.unknown_column:>=:0)
HTTP 503
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 503

# GET VAT payment with ID 0 - returns a specimen record (runtime-verified)
GET http://{{hostnport}}/api/index.php/vatpayments/0
HTTP 200
[Asserts]
jsonpath "$.id" == 0

# GET VAT payment with an unknown id
GET http://{{hostnport}}/api/index.php/vatpayments/999999999
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" contains "VAT payment not found"

# GET payments sub-resource of a non-existent declaration (empty list)
GET http://{{hostnport}}/api/index.php/vatpayments/0/payments
HTTP 200

# GET all payments (collection). Must not be mistaken for /{id} with id=payments.
GET http://{{hostnport}}/api/index.php/vatpayments/payments
HTTP 200

# GET a single payment with ID 0 - which should not exist
GET http://{{hostnport}}/api/index.php/vatpayments/payments/0
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" contains "VAT payment not found"

# GET a single payment with an unknown id
GET http://{{hostnport}}/api/index.php/vatpayments/payments/999999999
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" contains "VAT payment not found"

# GET vatpayments DOLAPIENTITY: 1
GET http://{{hostnport}}/api/index.php/vatpayments
DOLAPIENTITY: 1
HTTP 200

# GET vatpayments DOLAPIENTITY: 2
GET http://{{hostnport}}/api/index.php/vatpayments
DOLAPIENTITY: 2
HTTP 403
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 403
jsonpath "$.error.message" contains "Forbidden"

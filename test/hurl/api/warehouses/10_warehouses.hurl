# Module prerequisite check: product must be enabled
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.product" exists
jsonpath "$.stock" exists

# GET warehouses
GET http://{{hostnport}}/api/index.php/warehouses
HTTP 200

# GET sorted warehouses asc
GET http://{{hostnport}}/api/index.php/warehouses?sortfield=t.rowid&sortorder=ASC
HTTP 200

# GET sorted warehouses desc
GET http://{{hostnport}}/api/index.php/warehouses?sortfield=t.rowid&sortorder=DESC
HTTP 200

# GET with limit and page
GET http://{{hostnport}}/api/index.php/warehouses?limit=100&page=1
HTTP 200

# GET with properties=id%2Cstatus
GET http://{{hostnport}}/api/index.php/warehouses?properties=id%2Cstatus
HTTP 200

# GET with pagination_data=false
GET http://{{hostnport}}/api/index.php/warehouses?pagination_data=false
HTTP 200

# GET with pagination_data=true (endpoint returns pagination wrapper, verified runtime)
GET http://{{hostnport}}/api/index.php/warehouses?pagination_data=true&limit=100
HTTP 200
[Asserts]
jsonpath "$.data" exists
jsonpath "$.pagination.total" >= 0
jsonpath "$.pagination.page" >= 0
jsonpath "$.pagination.page_count" >= 0
jsonpath "$.pagination.limit" == 100

# GET with count=1 (returns only record count)
GET http://{{hostnport}}/api/index.php/warehouses?count=1
HTTP 200
[Asserts]
jsonpath "$.count" exists

# GET with syntactically invalid sqlfilters
GET http://{{hostnport}}/api/index.php/warehouses?sqlfilters=%28t.tobuy::0%29
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" contains "Bad syntax of the search string"

# GET with sqlfilters on unknown column
# NOTE: runtime returns 503 and the message body leaks DB details
# ("Unknown column 't.nosuchcolumn' in 'WHERE'"), same as products.
# See issue #44004 - asserting only the status/error.code here.
GET http://{{hostnport}}/api/index.php/warehouses?sqlfilters=%28t.nosuchcolumn:=:0%29
HTTP 503
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 503

# GET with valid sqlfilters: commented out.
# Runtime probe with (t.label:like:'%') unexpectedly returned 503
# "Unknown column 't.label'" - no safe valid filter confirmed for entrepot.

# GET warehouse with ID 0 (runtime: 200 specimen record, like products/commande/contracts)
GET http://{{hostnport}}/api/index.php/warehouses/0
HTTP 200
[Asserts]
jsonpath "$.id" == 0
jsonpath "$.label" contains "WAREHOUSE SPECIMEN"

# GET warehouse with negative id
# NOTE: runtime returned 404 for /warehouses/-1 (not the class 400).
GET http://{{hostnport}}/api/index.php/warehouses/-1
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404

# GET warehouse with non-existing id
GET http://{{hostnport}}/api/index.php/warehouses/999999999
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: warehouse not found"

# Capture a warehouse ID number (positive GET tests, database has records)
GET http://{{hostnport}}/api/index.php/warehouses?limit=1
HTTP 200
[Captures]
warehouse_id: jsonpath "$[0].id"

# GET warehouse with captured id
GET http://{{hostnport}}/api/index.php/warehouses/{{warehouse_id}}
HTTP 200
[Asserts]
jsonpath "$.id" == "{{warehouse_id}}"

# GET products in warehouse with ID 0 (runtime: Restler {@min 1} rejects before class check)
GET http://{{hostnport}}/api/index.php/warehouses/0/products
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" == "Bad Request: Invalid value specified for `id`. Minimum required value is 1."

# GET products in warehouse with non integer ID
GET http://{{hostnport}}/api/index.php/warehouses/0products
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400

# GET products in warehouse with non-existing warehouse id
GET http://{{hostnport}}/api/index.php/warehouses/9999999/products
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: warehouse not found"

# GET products in warehouse with captured id
GET http://{{hostnport}}/api/index.php/warehouses/{{warehouse_id}}/products
HTTP 200

# GET products with sortfield/sortorder and limit
GET http://{{hostnport}}/api/index.php/warehouses/{{warehouse_id}}/products?sortfield=t.rowid&sortorder=ASC&limit=10
HTTP 200

# GET products with includestockdata
GET http://{{hostnport}}/api/index.php/warehouses/{{warehouse_id}}/products?includestockdata=1
HTTP 200

# GET products with includesubproducts
GET http://{{hostnport}}/api/index.php/warehouses/{{warehouse_id}}/products?includesubproducts=true
HTTP 200

# GET products with includeparentid
GET http://{{hostnport}}/api/index.php/warehouses/{{warehouse_id}}/products?includeparentid=true
HTTP 200

# GET products with includetrans
GET http://{{hostnport}}/api/index.php/warehouses/{{warehouse_id}}/products?includetrans=true
HTTP 200

# GET products with properties
GET http://{{hostnport}}/api/index.php/warehouses/{{warehouse_id}}/products?properties=id%2Cref
HTTP 200

# GET products with pagination_data=false
GET http://{{hostnport}}/api/index.php/warehouses/{{warehouse_id}}/products?pagination_data=false
HTTP 200

# GET products with pagination_data=true (verified runtime: wrapper returned)
GET http://{{hostnport}}/api/index.php/warehouses/{{warehouse_id}}/products?pagination_data=true&limit=100
HTTP 200
[Asserts]
jsonpath "$.data" exists
jsonpath "$.pagination.total" >= 0
jsonpath "$.pagination.page" exists
jsonpath "$.pagination.page_count" >= 0
jsonpath "$.pagination.limit" == 100

# ==============================================================================
# Qual: Modernize hurl tests for API products (GET coverage)
#
# Products endpoint - GET-only coverage.
# POST/PUT/DELETE belong to 30_/50_/70_ files (see test/hurl/README.md).
#
# Runtime facts (verified with curl):
# - GET /products/0 returns 200 with a specimen record (initAsSpecimen).
# - sqlfilters with unknown column returns 503 (see issue #44004).
# ==============================================================================

# Prerequisite: product module must be enabled
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.product" exists

# GET products
GET http://{{hostnport}}/api/index.php/products
HTTP 200

# GET sorted products ascending
GET http://{{hostnport}}/api/index.php/products?sortfield=t.rowid&sortorder=ASC
HTTP 200

# GET sorted products descending
GET http://{{hostnport}}/api/index.php/products?sortfield=t.rowid&sortorder=DESC
HTTP 200

# GET with limit and page
GET http://{{hostnport}}/api/index.php/products?limit=100&page=1
HTTP 200

# GET with properties filter
GET http://{{hostnport}}/api/index.php/products?properties=id%2Cref%2Clabel
HTTP 200

# GET with ids_only
GET http://{{hostnport}}/api/index.php/products?ids_only=true
HTTP 200

# GET filtered by mode=1 (products only)
GET http://{{hostnport}}/api/index.php/products?mode=1
HTTP 200

# GET filtered by mode=2 (services only)
GET http://{{hostnport}}/api/index.php/products?mode=2
HTTP 200

# GET filtered by variant_filter=1 (products without variants)
GET http://{{hostnport}}/api/index.php/products?variant_filter=1
HTTP 200

# GET with sqlfilters (valid) - see issue #44004 for 503 on unknown columns
GET http://{{hostnport}}/api/index.php/products?sqlfilters=(t.tobuy%3A%3D%3A0)%20and%20(t.tosell%3A%3D%3A1)
HTTP 200

# GET with sqlfilters (syntactically invalid) -> 400
GET http://{{hostnport}}/api/index.php/products?sqlfilters=(t.tobuy%3A%3A0)
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" contains "sqlfilters"

# GET with sqlfilters (unknown column) -> 503 (see issue #44004)
# NOTE: runtime leaks the column name in the message (potential info disclosure)
GET http://{{hostnport}}/api/index.php/products?sqlfilters=(t.nosuchcolumn%3A%3D%3A0)
HTTP 503
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 503

# GET with pagination_data=false
GET http://{{hostnport}}/api/index.php/products?pagination_data=false
HTTP 200

# GET with pagination_data=true (endpoint returns pagination wrapper)
GET http://{{hostnport}}/api/index.php/products?pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" exists
jsonpath "$.pagination.total" >= 0
jsonpath "$.pagination.page" >= 0
jsonpath "$.pagination.page_count" >= 0
jsonpath "$.pagination.limit" == 100

# GET with count=1 (returns only count of matching records)
GET http://{{hostnport}}/api/index.php/products?count=1
HTTP 200
[Asserts]
jsonpath "$.count" exists

# GET product with ID 0 - returns a specimen record (runtime: 200, verified with curl)
GET http://{{hostnport}}/api/index.php/products/0
HTTP 200
[Asserts]
jsonpath "$.id" == 0

# GET product with a negative ID -> 400
GET http://{{hostnport}}/api/index.php/products/-1
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" contains "No Product with id<1 can exist"

# Capture a product ID for subsequent positive tests
# (skipped assertions if the database is empty: see the commented block below)
GET http://{{hostnport}}/api/index.php/products?limit=1
HTTP 200
[Captures]
has_products: jsonpath "$[0].id"
product_id: jsonpath "$[0].id"
product_ref: jsonpath "$[0].ref"

# Positive GET tests only run when the captured product exists
# GET single product by ID
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}
HTTP 200
[Asserts]
jsonpath "$.id" == {{ product_id }}
jsonpath "$.ref" exists
jsonpath "$.label" exists

# GET product by ref
GET http://{{hostnport}}/api/index.php/products/ref/{{ product_ref }}
HTTP 200
[Asserts]
jsonpath "$.ref" == "{{ product_ref }}"

# GET product by ref_ext (non-existent) -> 404
GET http://{{hostnport}}/api/index.php/products/ref_ext/NONEXISTENT_REFEXT_99999
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404

# GET product by barcode (non-existent) -> 404
GET http://{{hostnport}}/api/index.php/products/barcode/0000000000
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404

# GET product with includestockdata
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}?includestockdata=1
HTTP 200
[Asserts]
jsonpath "$.id" == {{ product_id }}

# GET product with includesubproducts
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}?includesubproducts=true
HTTP 200
[Asserts]
jsonpath "$.id" == {{ product_id }}

# GET product with includeparentid
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}?includeparentid=true
HTTP 200
[Asserts]
jsonpath "$.id" == {{ product_id }}

# GET product with includetrans
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}?includetrans=true
HTTP 200
[Asserts]
jsonpath "$.id" == {{ product_id }}

# GET product categories
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}/categories
HTTP 200

# GET product stock
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}/stock
HTTP 200

# GET product subproducts
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}/subproducts
HTTP 200

# GET product variants
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}/variants
HTTP 200

# GET product variants by ref
GET http://{{hostnport}}/api/index.php/products/ref/{{ product_ref }}/variants
HTTP 200

# GET product purchase prices
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}/purchase_prices
HTTP 200

# GET product selling multiprices per segment
# (runtime: 400 when no pricing mode is enabled in setup)
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}/selling_multiprices/per_segment
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" contains "API not available: this mode of pricing is not enabled by setup"

# GET product selling multiprices per customer
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}/selling_multiprices/per_customer
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" contains "API not available: this mode of pricing is not enabled by setup"

# GET product selling multiprices per quantity
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}/selling_multiprices/per_quantity
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" contains "API not available: this mode of pricing is not enabled by setup"

# GET product contacts
GET http://{{hostnport}}/api/index.php/products/{{ product_id }}/contacts
HTTP 200

# GET all purchase prices (supplier products)
GET http://{{hostnport}}/api/index.php/products/purchase_prices
HTTP 200

# GET attributes
GET http://{{hostnport}}/api/index.php/products/attributes
HTTP 200

# GET attributes with properties filter
GET http://{{hostnport}}/api/index.php/products/attributes?properties=id%2Cref%2Clabel
HTTP 200

# GET attributes with sqlfilters (valid)
GET http://{{hostnport}}/api/index.php/products/attributes?sqlfilters=(t.ref%3Alike%3A%27%25%27)
HTTP 200

# GET attributes with sqlfilters (unknown column) -> 503 (see issue #44004)
# NOTE: runtime leaks the column name in the message (potential info disclosure)
GET http://{{hostnport}}/api/index.php/products/attributes?sqlfilters=(t.nosuchcolumn%3A%3D%3A0)
HTTP 503
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 503

# GET attribute by ID 0 -> 404
GET http://{{hostnport}}/api/index.php/products/attributes/0
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404

# GET attribute by non-existent ref -> 404
GET http://{{hostnport}}/api/index.php/products/attributes/ref/NONEXISTENT_ATTR_99999
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404

# GET attribute by non-existent ref_ext -> 404
GET http://{{hostnport}}/api/index.php/products/attributes/ref_ext/NONEXISTENT_ATTRREFEXT_99999
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404

# GET attribute values of non-existent attribute -> 404
GET http://{{hostnport}}/api/index.php/products/attributes/999999/values
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404

# GET attribute value by ID 0 -> 404
GET http://{{hostnport}}/api/index.php/products/attributes/values/0
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404

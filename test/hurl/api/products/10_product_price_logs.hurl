# ==============================================================================
# Qual: Modernize hurl tests for API products purchase price logs (GET coverage)
#
# GET {id}/purchase_prices/logs coverage.
# POST/PUT/DELETE belong to 30_/50_/70_ files (see test/hurl/README.md).
#
# Runtime facts (verified with curl):
# - id=0 alone throws 400 "bad value for parameter id, ref, ref_ext or barcode".
# - Non-existent id throws 404 "Product not found".
# ==============================================================================

# Prerequisite: product module must be enabled
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.product" exists

# Capture a valid Product ID from the first available product
GET http://{{hostnport}}/api/index.php/products?limit=1
HTTP 200
[Captures]
target_id: jsonpath "$[0].id"

# GET with ID 0 -> 400 (id, ref, ref_ext and barcode all empty)
GET http://{{hostnport}}/api/index.php/products/0/purchase_prices/logs
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" contains "bad value for parameter id, ref, ref_ext or barcode"

# GET with a non-existent ID -> 404
GET http://{{hostnport}}/api/index.php/products/999999/purchase_prices/logs
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" contains "Product not found"

# GET logs using the captured ID
GET http://{{hostnport}}/api/index.php/products/{{ target_id }}/purchase_prices/logs
HTTP 200

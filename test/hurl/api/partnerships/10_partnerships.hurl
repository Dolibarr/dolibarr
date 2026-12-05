# Hurl test for Dolibarr API endpoint /partnerships (GET only)
# Requires: PARTNERSHIP module enabled
# Conventions: see .agents/skills/skill-doli-test-hurl/SKILL.md
# Note: routes mount as /api/index.php/partnerships/partnerships (class + @url prefix)

# Check that the PARTNERSHIP module is enabled via module list
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Captures]
partnership_active: jsonpath "$.partnership"
[Asserts]
jsonpath "$.partnership" == "partnership"

# Skip the rest of this file if the module is not active (captured above)
# (assertion above fails the file early when module is off)

# GET partnerships list
GET http://{{hostnport}}/api/index.php/partnerships/partnerships
HTTP 200
[Asserts]
body not contains "xdebug-error"
body not contains "Warning:"
body not contains "Error:"
body not contains "notice"

# GET partnerships sorted ASC
GET http://{{hostnport}}/api/index.php/partnerships/partnerships?sortfield=t.rowid&sortorder=ASC
HTTP 200

# GET partnerships sorted DESC
GET http://{{hostnport}}/api/index.php/partnerships/partnerships?sortfield=t.rowid&sortorder=DESC
HTTP 200

# GET partnerships with limit and page
GET http://{{hostnport}}/api/index.php/partnerships/partnerships?limit=100&page=1
HTTP 200

# GET partnerships with sqlfilters
GET http://{{hostnport}}/api/index.php/partnerships/partnerships?sqlfilters=(t.rowid:>=:0)
HTTP 200

# GET partnerships with invalid sqlfilters
GET http://{{hostnport}}/api/index.php/partnerships/partnerships?sqlfilters=(t.invalidfilter:like:%27X%27)
HTTP 503
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 503

# GET partnerships with properties restriction
GET http://{{hostnport}}/api/index.php/partnerships/partnerships?properties=id%2Cstatus
HTTP 200

# GET partnerships with count=1
GET http://{{hostnport}}/api/index.php/partnerships/partnerships?count=1
HTTP 200
[Asserts]
jsonpath "$.count" >= 0

# GET partnership with ID 0 - returns a specimen record (initAsSpecimen)
GET http://{{hostnport}}/api/index.php/partnerships/partnerships/0
HTTP 200
[Asserts]
jsonpath "$.specimen" == 1
jsonpath "$.ref" == "ABCD1234"
body not contains "xdebug-error"

# GET partnership with a non-existing ID
GET http://{{hostnport}}/api/index.php/partnerships/partnerships/-1
HTTP 404
{"error":{"code":404,"message":"Not Found: Partnership not found"}}

# GET partnerships DOLAPIENTITY: 1
GET http://{{hostnport}}/api/index.php/partnerships/partnerships
DOLAPIENTITY: 1
HTTP 200

# GET partnerships DOLAPIENTITY: 2 (wrong entity)
GET http://{{hostnport}}/api/index.php/partnerships/partnerships
DOLAPIENTITY: 2
HTTP 403
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 403

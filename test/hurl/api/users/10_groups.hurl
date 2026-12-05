# GET users/groups
GET http://{{hostnport}}/api/index.php/users/groups
HTTP 200

# GET sorted users/groups
GET http://{{hostnport}}/api/index.php/users/groups?sortfield=t.rowid&sortorder=ASC
HTTP 200

# GET sorted users/groups
GET http://{{hostnport}}/api/index.php/users/groups?sortfield=t.rowid&sortorder=DESC
HTTP 200

# GET with limit and page
GET http://{{hostnport}}/api/index.php/users/groups?limit=100&page=1
HTTP 200

# GET with group_ids
GET http://{{hostnport}}/api/index.php/users/groups?group_ids=1
HTTP 200

# GET with properties=name
GET http://{{hostnport}}/api/index.php/users/groups?properties=name
HTTP 200

# GET with pagination_data=false
GET http://{{hostnport}}/api/index.php/users/groups?pagination_data=false
HTTP 200

# GET with pagination_data=true (endpoint does not return a pagination wrapper, stays a plain list)
GET http://{{hostnport}}/api/index.php/users/groups?pagination_data=true
HTTP 200

# GET with count=1
GET http://{{hostnport}}/api/index.php/users/groups?count=1
HTTP 200
[Asserts]
jsonpath "$.count" exists
jsonpath "$.count" >= 0

# GET with a valid sqlfilters
GET http://{{hostnport}}/api/index.php/users/groups?sqlfilters=(t.rowid:>=:1)
HTTP 200

# GET with a syntactically invalid sqlfilters
GET http://{{hostnport}}/api/index.php/users/groups?sqlfilters=(t.rowid:like:)
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" contains "Error when validating parameter sqlfilters"

# GET with an unknown column in sqlfilters
# Currently returns 503 instead of 400, see bug report Dolibarr issue #43984
GET http://{{hostnport}}/api/index.php/users/groups?sqlfilters=(t.unknown_column_xyz:=:1)
HTTP 503
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 503

# GET group with ID 0 - which should not exist
GET http://{{hostnport}}/api/index.php/users/groups/0
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" == "Bad Request: No usergroup with id=0 can exist"

# GET a non existing group
GET http://{{hostnport}}/api/index.php/users/groups/999999999
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: Usergroup not found"

# POST {} - group creation requires a name, fails in create() -> 500
POST http://{{hostnport}}/api/index.php/users/groups
{}
HTTP 500
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 500
jsonpath "$.error.message" == "Internal Server Error: Error creating"

# DELETE
DELETE http://{{hostnport}}/api/index.php/users/groups/
HTTP 400

# PUT
PUT http://{{hostnport}}/api/index.php/users/groups/
{}
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" == "Bad Request: invalid value specified for `id`"

# PUT group with ID 0 - invalid id -> 400
PUT http://{{hostnport}}/api/index.php/users/groups/0
{}
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400

# PUT a non existing group
PUT http://{{hostnport}}/api/index.php/users/groups/999999999
{}
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: Usergroup not found"

# DELETE a non existing group
DELETE http://{{hostnport}}/api/index.php/users/groups/999999999
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: Usergroup not found"

# GET users/groups DOLAPIENTITY: 1
GET http://{{hostnport}}/api/index.php/users/groups
DOLAPIENTITY: 1
HTTP 200

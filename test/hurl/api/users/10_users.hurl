# GET users
GET http://{{hostnport}}/api/index.php/users
HTTP 200

# GET sorted users
GET http://{{hostnport}}/api/index.php/users?sortfield=t.rowid&sortorder=ASC
HTTP 200

# GET sorted users
GET http://{{hostnport}}/api/index.php/users?sortfield=t.rowid&sortorder=DESC
HTTP 200

# GET with limit and page
GET http://{{hostnport}}/api/index.php/users?limit=100&page=1
HTTP 200

# GET with user_ids
GET http://{{hostnport}}/api/index.php/users?user_ids=1
HTTP 200

# GET with properties=id%2Cstatus
GET http://{{hostnport}}/api/index.php/users?properties=id%2Cstatus
HTTP 200

# GET with pagination_data=false
GET http://{{hostnport}}/api/index.php/users?pagination_data=false
HTTP 200

# GET with pagination_data=true (endpoint does not return a pagination wrapper, stays a plain list)
GET http://{{hostnport}}/api/index.php/users?pagination_data=true
HTTP 200

# GET with count=1
GET http://{{hostnport}}/api/index.php/users?count=1
HTTP 200
[Asserts]
jsonpath "$.count" exists
jsonpath "$.count" >= 0

# GET with a valid sqlfilters
GET http://{{hostnport}}/api/index.php/users?sqlfilters=(t.rowid:>=:1)
HTTP 200

# GET with a syntactically invalid sqlfilters
GET http://{{hostnport}}/api/index.php/users?sqlfilters=(t.rowid:like:)
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" contains "Error when validating parameter sqlfilters"

# GET with a forbidden field in sqlfilters (password fields can never be filtered on)
# Currently still returns 200: forgeSQLFromUniversalSearchCriteria does not reject forbidden fields here
GET http://{{hostnport}}/api/index.php/users?sqlfilters=(t.pass:like:%25)
HTTP 200

# GET with an unknown column in sqlfilters
# Currently returns 503 instead of 400, see bug report Dolibarr issue #43984
GET http://{{hostnport}}/api/index.php/users?sqlfilters=(t.unknown_column_xyz:=:1)
HTTP 503
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 503

# GET users sorting on a forbidden field
GET http://{{hostnport}}/api/index.php/users?sortfield=t.pass
HTTP 403
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 403
jsonpath "$.error.message" contains "Sorting on field pass is not allowed"

# GET user with ID 0 - returns a specimen record, see get() in api_users.class.php
GET http://{{hostnport}}/api/index.php/users/0
HTTP 200
[Asserts]
jsonpath "$.id" exists

# GET user with ID 0 - groups of user 0 can not exist
GET http://{{hostnport}}/api/index.php/users/0/groups
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" == "Bad Request: No user with id=0 can exist"

# POST {} - login is the only mandatory field, missing -> 500 per post()
POST http://{{hostnport}}/api/index.php/users
{}
HTTP 500
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 500
jsonpath "$.error.message" == "Internal Server Error: login field missing"

# POST with forbidden property api_key -> 405
POST http://{{hostnport}}/api/index.php/users
{ "login" : "api-test-user-temp", "api_key" : "should-not-be-settable" }
HTTP 405
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 405
jsonpath "$.error.message" contains "can't be set/modified using the APIs"

# POST with forbidden property pass_crypted -> 405
POST http://{{hostnport}}/api/index.php/users
{ "login" : "api-test-user-temp", "pass_crypted" : "should-not-be-settable" }
HTTP 405
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 405
jsonpath "$.error.message" contains "can't be set/modified using the APIs"

# DELETE
DELETE http://{{hostnport}}/api/index.php/users/
HTTP 405

# DELETE user with ID 0 - which should not exist
DELETE http://{{hostnport}}/api/index.php/users/0
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: User not found"

# DELETE user with a non existing ID
DELETE http://{{hostnport}}/api/index.php/users/999999999
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: User not found"

# PUT
PUT http://{{hostnport}}/api/index.php/users/
{}
HTTP 405

# PUT user with ID 0 - which should not exist
PUT http://{{hostnport}}/api/index.php/users/0
{}
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: Account not found"

# PUT user with a non existing ID
PUT http://{{hostnport}}/api/index.php/users/999999999
{}
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: Account not found"

# PUT with forbidden property api_key -> 405
# Uses a captured existing id further down; placed after capture section

# GET users DOLAPIENTITY: 1
GET http://{{hostnport}}/api/index.php/users
DOLAPIENTITY: 1
HTTP 200

# GET id of first user
GET http://{{hostnport}}/api/index.php/users?limit=1&page=0
HTTP 200
[Asserts]
jsonpath "$[0].id" exists
[Captures]
user-id: jsonpath "$[0]['id']"

# GET user by id captured above
GET http://{{hostnport}}/api/index.php/users/{{ user-id }}
HTTP 200
[Asserts]
jsonpath "$.id" exists

# GET user with includepermissions=1 and includegroups=1
GET http://{{hostnport}}/api/index.php/users/{{ user-id }}?includepermissions=1&includegroups=1
HTTP 200
[Asserts]
jsonpath "$.id" exists

# PUT with a forbidden property api_key -> 405
PUT http://{{hostnport}}/api/index.php/users/{{ user-id }}
{ "api_key" : "should-not-be-settable" }
HTTP 405
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 405
jsonpath "$.error.message" contains "can't be set/modified using the APIs"

# PUT trying to change entity -> 403
PUT http://{{hostnport}}/api/index.php/users/{{ user-id }}
{ "entity" : 99 }
HTTP 403
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 403
jsonpath "$.error.message" contains "Changing entity of a user using the APIs is not possible"

# GET user by a non existing login
GET http://{{hostnport}}/api/index.php/users/login/nonexistinglogin99999
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: User not found"

# GET user by email - unknown email
GET http://{{hostnport}}/api/index.php/users/email/nobody-99999@example.com
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: User not found"

# GET info of current API user
GET http://{{hostnport}}/api/index.php/users/info
HTTP 200
[Asserts]
jsonpath "$.id" exists

# GET groups of the captured user
GET http://{{hostnport}}/api/index.php/users/{{ user-id }}/groups
HTTP 200

# GET groups of a non existing user
GET http://{{hostnport}}/api/index.php/users/999999999/groups
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: User not found"

# GET setPassword endpoint - disabled by default -> 403
GET http://{{hostnport}}/api/index.php/users/{{ user-id }}/setPassword
HTTP 403
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 403

# GET setGroup with non existing user -> 404
GET http://{{hostnport}}/api/index.php/users/999999999/setGroup/1
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: User not found"

# POST remove-group with a non existing user -> 404
POST http://{{hostnport}}/api/index.php/users/999999999/remove-group/1
HTTP 404
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 404
jsonpath "$.error.message" == "Not Found: User not found"

# GET notifications of a non existing user -> 403 (access check happens before fetch)
GET http://{{hostnport}}/api/index.php/users/999999999/notifications
HTTP 403
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 403

# GET user with ID 0 - notifications of user 0 can not exist
GET http://{{hostnport}}/api/index.php/users/0/notifications
HTTP 400
[Asserts]
jsonpath "$.error" exists
jsonpath "$.error.code" == 400
jsonpath "$.error.message" == "Bad Request: No user with id=0 can exist"

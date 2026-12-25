# Requires the Bank and Categories modules and an admin API key for fixture setup.
POST http://{{hostnport}}/api/index.php/bankaccounts
{ "ref": "HURLLCAT", "label": "Hurl bank line categories", "type": 1, "currency_code": "EUR", "country_id": 1 }
HTTP 200
[Captures]
account_id: jsonpath "$"

POST http://{{hostnport}}/api/index.php/bankaccounts
{ "ref": "HURLLCAT2", "label": "Hurl other bank account", "type": 1, "currency_code": "EUR", "country_id": 1 }
HTTP 200
[Captures]
other_account_id: jsonpath "$"

POST http://{{hostnport}}/api/index.php/categories
{ "label": "Hurl bank line category one", "type": "bank_line" }
HTTP 200
[Captures]
category_one: jsonpath "$"

POST http://{{hostnport}}/api/index.php/categories
{ "label": "Hurl bank line category two", "type": "bank_line" }
HTTP 200
[Captures]
category_two: jsonpath "$"

POST http://{{hostnport}}/api/index.php/categories
{ "label": "Hurl wrong bank line category type", "type": "customer" }
HTTP 200
[Captures]
wrong_type: jsonpath "$"

# Create using the existing single-category parameter.
POST http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines
{ "date": 1783468800, "type": "VIR", "label": "Hurl category transaction", "amount": 12, "category": {{category_one}}, "num_releve": "HURL-CAT" }
HTTP 200
[Captures]
line_id: jsonpath "$"

GET http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines/{{line_id}}/categories
HTTP 200
[Asserts]
jsonpath "$" count == 1
jsonpath "$[0]" == {{category_one}}

# Repeated IDs and repeated requests both produce one link per category.
PUT http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines/{{line_id}}/categories
{ "categories": [{{category_two}}, {{category_one}}, {{category_two}}] }
HTTP 200
[Asserts]
jsonpath "$" count == 2
jsonpath "$[0]" == {{category_one}}
jsonpath "$[1]" == {{category_two}}

PUT http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines/{{line_id}}/categories
{ "categories": [{{category_one}}, {{category_two}}] }
HTTP 200
[Asserts]
jsonpath "$" count == 2
jsonpath "$[0]" == {{category_one}}
jsonpath "$[1]" == {{category_two}}

GET http://{{hostnport}}/api/index.php/bankaccounts/{{other_account_id}}/lines/{{line_id}}/categories
HTTP 404

PUT http://{{hostnport}}/api/index.php/bankaccounts/{{other_account_id}}/lines/{{line_id}}/categories
{ "categories": [] }
HTTP 404

PUT http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines/{{line_id}}/categories
{ "categories": [{{category_one}}, {{wrong_type}}] }
HTTP 400

PUT http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines/{{line_id}}/categories
{ "categories": [0] }
HTTP 400

PUT http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines/{{line_id}}/categories
{ "categories": { "id": {{category_one}} } }
HTTP 400

PUT http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines/{{line_id}}/categories
{ "categories": {} }
HTTP 400

PUT http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines/{{line_id}}/categories
{}
HTTP 400

# Failed updates left both previous associations intact.
GET http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines/{{line_id}}/categories
HTTP 200
[Asserts]
jsonpath "$" count == 2
jsonpath "$[0]" == {{category_one}}
jsonpath "$[1]" == {{category_two}}

PUT http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines/{{line_id}}/categories
{ "categories": [{{category_two}}] }
HTTP 200
[Asserts]
jsonpath "$" count == 1
jsonpath "$[0]" == {{category_two}}

PUT http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines/{{line_id}}/categories
{ "categories": [] }
HTTP 200
[]

GET http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines/{{line_id}}/categories
HTTP 200
[]

GET http://{{hostnport}}/api/index.php/bankaccounts/lines/{{line_id}}
HTTP 200
[Asserts]
jsonpath "$.label" == "Hurl category transaction"
jsonpath "$.amount" toFloat == 12.0
jsonpath "$.num_releve" == "HURL-CAT"
jsonpath "$.rappro" == 0
body not contains "Error:"
body not contains "Warning:"
body not contains "notice"
body not contains "warning"
body not contains "xdebug-error"

DELETE http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}/lines/{{line_id}}
HTTP 200

DELETE http://{{hostnport}}/api/index.php/bankaccounts/{{account_id}}
HTTP 200

DELETE http://{{hostnport}}/api/index.php/bankaccounts/{{other_account_id}}
HTTP 200

DELETE http://{{hostnport}}/api/index.php/categories/{{category_one}}
HTTP 200

DELETE http://{{hostnport}}/api/index.php/categories/{{category_two}}
HTTP 200

DELETE http://{{hostnport}}/api/index.php/categories/{{wrong_type}}
HTTP 200

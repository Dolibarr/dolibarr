# Preflight: route needs the holiday module (right holiday/read), otherwise 403 below
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.holiday" exists

# GET setup/dictionary/public_holiday without country filter
GET http://{{hostnport}}/api/index.php/setup/dictionary/public_holiday?limit=500
HTTP 200
[Asserts]
body not contains "xdebug-error"
body not contains "Error:"
body not contains "Warning:"
jsonpath "$" isList
jsonpath "$[?(@.code == 'NEWYEARDAY1')]" count == 1
jsonpath "$[?(@.code == 'FR-NATIONALDAY')]" count == 1

# GET with fk_country=1 (France): holidays common to all countries (fk_country 0) must be kept
GET http://{{hostnport}}/api/index.php/setup/dictionary/public_holiday?fk_country=1&limit=500
HTTP 200
[Asserts]
body not contains "xdebug-error"
body not contains "Error:"
body not contains "Warning:"
jsonpath "$" isList
jsonpath "$[?(@.code == 'NEWYEARDAY1')].fk_country" includes "0"
jsonpath "$[?(@.code == 'CHRISTMASDAY1')]" count == 1
jsonpath "$[?(@.code == 'FR-NATIONALDAY')]" count == 1
jsonpath "$[?(@.code == 'BE-NATIONALDAY')]" count == 0

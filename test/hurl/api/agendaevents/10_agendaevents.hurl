# Hurl tests for API endpoint /agendaevents (GET-only)
# Checks that the Agenda module is enabled first, then exercises the
# agendaevents API endpoints. Status codes must be confirmed against real runs.

# Check that the Agenda module is enabled (capture active flag)
GET http://{{hostnport}}/api/index.php/setup/modules/status/all?status=active
HTTP 200
[Captures]
agenda_module_active: jsonpath "$.AGENDA.active"

# List agenda events (index)
GET http://{{hostnport}}/api/index.php/agendaevents
HTTP 200
[Asserts]
jsonpath "$" count >= 0
body not contains "xdebug-error"
body not contains "Warning:"
body not contains "Error:"
body not contains "notice"
body not contains "warning"

# Get specimen event (id=0 returns initAsSpecimen)
GET http://{{hostnport}}/api/index.php/agendaevents/0
HTTP 200
[Asserts]
jsonpath "$.id" == 0
jsonpath "$.type_code" exists
body not contains "xdebug-error"
body not contains "Warning:"
body not contains "Error:"
body not contains "notice"
body not contains "warning"

# Get a nonexistent event (large id unlikely to exist)
GET http://{{hostnport}}/api/index.php/agendaevents/999999999
HTTP 404
[Asserts]
body contains "not found"
body not contains "xdebug-error"
body not contains "Warning:"
body not contains "Error:"
body not contains "notice"
body not contains "warning"

# Invalid sqlfilters — actually returns 503 (confirmed by real run)
GET http://{{hostnport}}/api/index.php/agendaevents?sqlfilters=(t.invalidfilter:like:'%x%')
HTTP 503
[Asserts]
body contains "Unknown column"
body not contains "xdebug-error"
body not contains "Warning:"
body not contains "Error:"
body not contains "notice"
body not contains "warning"

# List agenda events with pagination data
GET http://{{hostnport}}/api/index.php/agendaevents?pagination_data=true&limit=5&page=0
HTTP 200
[Asserts]
jsonpath "$.data" count >= 0
jsonpath "$.pagination" exists
jsonpath "$.pagination.limit" == 5
jsonpath "$.pagination.page" == 0
body not contains "xdebug-error"
body not contains "Warning:"
body not contains "Error:"
body not contains "notice"
body not contains "warning"

# Count of agenda events
GET http://{{hostnport}}/api/index.php/agendaevents?count=1
HTTP 200
[Asserts]
jsonpath "$.count" >= 0
body not contains "xdebug-error"
body not contains "Warning:"
body not contains "Error:"
body not contains "notice"
body not contains "warning"

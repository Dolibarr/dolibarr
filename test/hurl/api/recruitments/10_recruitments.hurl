# test/hurl/api/recruitments/10_recruitments.hurl
#
# PR: PENDING — phase 2 deliverable on explicit request (no numbers in
#   this file by standing rule M7; findings catalogue only).
#
# PLACEMENT NOTE: FLAT FILE in the workdir per contributor instruction
#   (convention since the multicurrencies episode): only ONE file is
#   delivered for phase 1 — 10_recruitments.hurl, no directories. The
#   runner globs */10*.hurl — the filename MUST keep the 10_ prefix.
#   Spec-of-record decision: the instance's own swagger.json section
#   is named "/recruitments" (explorer paste 2026-11-28) — the
#   prompt's /recruitments-vs-recruitment tension resolves TRIVIALLY,
#   PAI7/HOL7 precedent upheld; no rename needed.
#
# ATTRIBUTION: This test suite was generated with the help of Lumo AI
#   (Proton), reviewed and maintained by human contributors. Applies to
#   all hurl tests, issue files and probe scripts in this series.
#
# GET-only tests for the recruitments API — RecruitmentJobPosition +
#   RecruitmentCandidature surfaces of ONE api class (class Recruitments,
#   source: the full class source pasted 2026-11-28; the API class file
#   is htdocs/recruitment/class/api_recruitment.class.php per its OWN
#   docblock \file line — HYPOTHESIS-honoured path; the prompt's guess
#   api_recruitments.class.php diverges from the docblock: PAI8-i path-
#   lie lesson says VERIFY with find/grep before trusting — the \file
#   line CAN lie; pending on-disk verification at first run).
#   WARNING (prompt + paste): this is the RECRUITMENT module
#   (job ads / applications), NOT user/HR-management.
#
# SPEC OF RECORD: the instance's own swagger.json — re-pull at first
#   run, ALWAYS:
#     curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#       "http://${DOLIHOST}/api/index.php/explorer/swagger.json" \
#       | jq '.paths."/recruitments"'
#   Fresh explorer paste (2026-11-28) CONFIRMED the section name
#   "/recruitments" with EXACTLY these GET operations; every parameter
#   below agrees between paste and class source.
#
# GET SURFACE (SOURCE-SEALED 2026-11-28; explorer paste agrees on every
#   route and parameter — prompt checklist a)-h) closed as follows):
#     GET /recruitments/jobposition      indexJobPosition (list)
#     GET /recruitments/jobposition/{id} getJobPosition
#     GET /recruitments/candidature      indexCandidature (list)
#     GET /recruitments/candidature/{id} getCandidature
#   Write routes exist (POST/PUT/DELETE on both subpaths) but are OUT
#   OF SCOPE for this GET-only suite. A POST route DOES exist (route
#   NOT probed in phase 1 beyond fixture needs).
#
#   a) BY-VALUE ROUTES: NONE in the explorer paste AND none in the
#      class source — no /byref/, no /bystatus/{status} (REFUTED by
#      both sources). NO by-value section.
#   b) TABLE ALIAS: the plain family alias **t** on BOTH lists
#      ("FROM ...recruitmentjobposition AS t LEFT JOIN
#      ...recruitmentjobposition_extrafields AS ef", and
#      "FROM ...recruitmentcandidature AS t LEFT JOIN
#      ...recruitmentcandidature_extrafields AS ef" — source-sealed).
#      NO divergence; the t.* pins below are NORMATIVE. No u/s joins
#      on either list.
#   c) FILTER FLAT: BOTH list routes expose EXACTLY: sortfield
#      (default "t.rowid"), sortorder (default 'ASC'), limit
#      (default 100), page (default 0), sqlfilters, properties,
#      pagination_data (bool, default false), count (@since 25.0.0,
#      default 0). NO user/status/fk_recruiter query filters exist
#      (RECRUITMENT-scoping is DERIVED: fk_soc equality for external
#      users + the search_sale branch on the JOBPOSITION list ONLY —
#      see f) below; a REAL falsy-drop target is ABSENT, unlike
#      holidays' user_ids: the 0/abc filter matrix has NO id-form
#      target — PAI3 EMPTY-surface precedent, DOCUMENTED CHOICE
#      REC3). sqlfilterlines ABSENT — two-probe regression guard.
#   d) SUBRESOURCES: NONE. A jobposition carries NO lines; a
#      candidature is a top-level object linked BACK to its job
#      position via fk_recruitmentjobposition (source-sealed). The
#      prompt's {id}/lines expectation is REFUTED. 0-probers NOT
#      needed on id-bearing routes beyond the falsy-family (there is
#      no separate subresource route to 0-probe).
#   e) count PRESENT on BOTH list routes ("@since 25.0.0 Parameter
#      count" docblock, returned AFTER sqlfilters validation and
#      BEFORE order()/plimit()). pagination_data IS a DECLARED bool
#      parameter on BOTH lists (holidays-form, NOT paiements-form):
#      TRUE reshapes the payload into
#      {data:[...],pagination:{total,page,page_count,limit}}.
#   f) PERMISSION GATES (SOURCE-SEALED): ALL FOUR GET routes gate
#      GATE-FIRST on ONE right: hasRight('recruitment',
#      'recruitmentjobposition', 'read'). SEVENTH datapoint for the
#      #43620 gate-order kin (multicurrencies ORACLE;
#      bankaccounts/paiements/holidays/salaries CLEAN). NOVEL facet
#      (REC6): the CANDIDATURE routes — get/list AND the write routes
#      — gate on the *JOBPOSITION* right ('recruitmentjobposition'
#      read/write/delete), NOT on a candidature-scoped right: a user
#      with candidature-only rights (if constructible) is 403 on
#      reading candidatures THROUGH the jobposition gate. Also:
#      the candidature WRITE routes reuse the jobposition WRITE right
#      (write-a-candidature-needs-jobposition-write — another facet
#      of the same gate-borrowing trait). getJobPosition additionally
#      runs DolibarrApi::_checkAccessToResource('recruitment', ...,
#      'recruitment_recruitmentjobposition') AFTER fetch, and
#      getCandidature runs the resource check with table
#      'recruitment_recruitmentcandidature' — then BOTH walk a
#      THIRD-party chain: _checkAccessToThirdpartyOfJobPosition
#      (fk_soc) resp. _checkAccessToJobPositionOfCandidature (parent
#      job position's fk_soc). EXTERNAL-user rules (source-sealed):
#      a record NOT linked to any thirdparty/job-position CANNOT
#      belong to an external user -> 403; a linked record is checked
#      against societe rights; a DANGLING fk_soc (thirdparty fetch
#      fails) -> 404 "Thirdparty with id=N not found or not allowed".
#      NOTE THE ORDER on {id} routes: fetch FIRST, 403/404 checks
#      AFTER — fetch REJECTS non-existing non-zero ids (404
#      envelope, run-1 OBSERVED) while id=0 serves the ALL-NULL
#      SPECIMEN (REC1 hybrid; the paste-only /0-extrapolation was
#      corrected at run 1), so the THIRD-layer verdicts (403/404)
#      for junk ids on an EXTERNAL key differ per id-shape — BOTH
#      facets pre-registered in C6 probe 2.
#   g) PHP truthiness: 'if ($count)' truthiness on both lists
#      (count=2 truthy -> STILL count mode). 'if ($limit)' KIN
#      verbatim on both lists (limit<=0 skips plimit -> UNBOUNDED;
#      negative page clamped INSIDE the block; inner loop trims via
#      min($num, ($limit <= 0 ? $num : $limit))). sortorder: db->order
#      sanitation, no coercion branch visible.
#   h) COPY-PASTE ARTEFACT WATCH: the sqlfilters docblock example
#      "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101')" is
#      the verbatim family-wide SO-% SUPPLIER-ORDER flavour
#      (BAF-h/MCF8/PAI8-iii/HOL8 kin). t.ref and t.date_creation's
#      existence on llx_recruitmentjobposition/llx_recruitmentcandidature
#      are SCHEMA-SEAL flip-candidates (decided by the live probes +
#      SHOW COLUMNS seal below). NO forbiddenfilterfields list on
#      EITHER list — the holidays silent-strip mechanism (HOL9/
#      #43663) is ABSENT on a surface that CARRIES personal data
#      (candidature: email, phone, birth date, IP address!, plus
#      recruiter email on jobposition) — clauses on those REAL columns
#      must EXECUTE (200-contrast probes in C6 probe 8). FILED AS
#      WISH: GitHub issue #43672 (posted 2026-11-28; see
#      WISH_recruitments_candidature_pii_filters.md). The
#      _cleanObjectDatas() override unsets ONLY rowid + canvas; a
#      LARGE commented-out unset() family (name/statut/country/
#      total_ht/mode_reglement/...) sits DEAD in the source
#      (#43515/#43514/#43569 dead-code kin — REC8). Generic-object
#      pollution CONFIRMED by the pastes (specimen body carries ~60
#      inherited CommonObject fields, ALL null: total_ht,
#      cond_reglement_id, barcode_type*, multicurrency_*,
#      shipping_method*, actiontypecode, totalpaid*... plus a
#      literal "specimen": 0 field — REC5). The candidature specimen
#      ALSO carries pure-thirdparty echo fields (civility_id,
#      demand_reason_id...) from the shared CommonObject base —
#      pollution family, comment-grade.
#      Docblock artefact: "List candatures" typo (comment-grade).
#      The __construct() carries "@url GET /" — routing the bare
#      /recruitments/ path to the CONSTRUCTOR: RESTLER skeleton
#      quirk, a potential dead/odd GET route (/recruitments root) —
#      exploratory probe in C6 probe 8 (swagger does NOT advertise it).
#
# EXPLORER PASTE EVIDENCE (2026-11-28, OBSERVED pre-run — campes are
#   LIVE-DECIDED for id=0, family extended at run):
#   /recruitments/candidature/0 -> HTTP 200 ALL-NULL SPECIMEN (id null,
#   every field null, specimen: 0). /recruitments/jobposition/0 ->
#   HTTP 200 ALL-NULL SPECIMEN likewise. The 404-envelope camp
#   (supplierproposals/tasks/multicurrencies/HOLIDAYS) AND the PAI9
#   wrong-row camp are BOTH refuted FOR id=0 on this surface:
#   recruitments joins the 200-all-null camp (productlots/bankaccounts/
#   SALARIES) for /0 — fetch(0) being truthy (#43634 family).
#   RUN 1 CORRECTION (2026-11-28, OBSERVED): far-out
#   /jobposition/99999999 -> 404 ENVELOPE — the SAL-widened reading
#   (whole non-existing id-space = specimen) is REFUTED; the camp is
#   a HYBRID: id=0 serves the specimen, every OTHER non-existing id
#   404s (existence oracle PRESENT, salaries-contrast).
#
# Preconditions: {{hostnport}} in env; DOLAPIKEY supplied by the runner
#   environment; recruitment/recruitmentjobposition/read right on the
#   key; the Recruitment module enabled and at least ONE job position
#   on the instance (GUI: Recruitment module — "Job positions"; or
#   POST /recruitments/jobposition — the route EXISTS; NOTE the
#   salaries lesson: the POST field-contract may DIVERGE from the
#   table force — _validate() walks $object->fields with
#   notnull==1-no-default rows as mandatory; from the class source
#   the natural mandatory set is label + qty (+fk_user_recruiter?);
#   ANY divergence observed while building the fixture is a POST-gap
#   CANDIDATE for phase 2 — never "out of scope"). At least ONE
#   candidature DESIRABLE for the candidature round-trips (GUI
#   recruitment/candidature tab, or POST /recruitments/candidature —
#   mandatory set likely includes email; deviations logged as
#   candidates). Fixture chain MAY need dictionary lookups (numerical
#   fk_recruitment_origin from a dictionary endpoint — jq probes
#   ready before any POST).
#   Gauge BEFORE the first run:
#     curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#       "http://${DOLIHOST}/api/index.php/recruitments/jobposition?limit=100&count=1"
#     curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#       "http://${DOLIHOST}/api/index.php/recruitments/candidature?limit=100&count=1"
#   Empty instance ({"count":0}) = MISSING FIXTURE, not a pin failure.
#
# ENVIRONMENT / VARIABLES:
#   - All requests: http://{{hostnport}}/api/index.php/... (runner env)
#   - Manual curl examples: http://${DOLIHOST}/api/index.php/... with
#     DOLIHOST e.g. localhost:8080 — never a hardcoded host.
#   - DOLAPIKEY supplied by the runner environment (admin key).
#   - INSTANS-COMMIT: FIRST GREEN RUN OBSERVED 2026-11-28 — 92/92
#     requests in 3112 ms on
#     **bfd0813e115f5c2e00dfb4f0130747291eda82d2** (HEAD -> develop,
#     origin/develop, origin/HEAD, merge of 2a7bc22eee7 + 1c819c2bba8,
#     Laurent Destailleur, 2026-11-28 17:56:48 +0100) — the SAME
#     commit as the salaries episode's green run (same-day suite
#     pair; no advance).
#     pin-history convention:
#     ... -> a6eb6f21 -> 3d7bc9ab -> 41b713fa -> 0235f081 -> 1c819c2b
#          -> bfd0813e (advanced; holidays/paiements ran on 1c819c2b;
#          salaries/recruitments on bfd0813e).
#   RUN HISTORY (2026-11-28): run 1 RED at request 41 — far-out
#     /jobposition/99999999 pinned 200 returned 404 (the
#     paste-extrapolated specimen camp refuted; hybrid camp
#     established). Pins flipped per OBSERVED evidence: far-out ->
#     404 envelope; /-1 /-22 + the candidature mirror re-pinned 404
#     BY-ANALOGY. Run 2 GREEN 92/92 in 3112 ms — all flipped pins
#     HELD (family 404s confirmed OBSERVED, not analogy anymore);
#     no further flips. The whole non-positive-except-zero family
#     now OBSERVED on BOTH routes: /0 -> 200 all-null specimen,
#     /-1 /-22 /99999999 -> 404 envelope.
#
# PORTABILITY: no hardcoded ids, refs or dates — everything captured
#   at runtime. VERIFY THE ROW SHAPES FIRST with jq before trusting
#   captures (id tally now TEN STRING vs TWO NUMBER — shipments,
#   holidays; ANTAG INGEN DEFAULT: the jq probe comes FIRST, asserts
#   below stay TYPE-AGNOSTIC, #43307):
#     curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#       "http://${DOLIHOST}/api/index.php/recruitments/jobposition?limit=1" \
#       | jq '.[0].id, (.[0].id|type)'
#     curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#       "http://${DOLIHOST}/api/index.php/recruitments/candidature?limit=1" \
#       | jq '.[0].id, (.[0].id|type)'
#   Date fields to probe individually (unset-vs-set rendering:
#   empty-string vs null vs 0 — #43661 facet): date_creation/tms
#   (both tables), date_planned (jobposition), date_birth/email_date
#   (candidature). No asserts on free text — only status codes, ids,
#   codes and shapes.
#
# FINDINGS CATALOGUED (REC = Recruitment Finding; catalogue prefix
#   pre-allocated; OBSERVED items carry their date):
#   REC1: id-camp, PER ROUTE, BOTH {id} routes. PIN HISTORY: (i)
#     BY-PASTE 2026-11-28 — /0 -> 200 ALL-NULL SPECIMEN on BOTH
#     routes (404-envelope AND wrong-row camps refuted for /0);
#     (ii) RUN 1 OBSERVED 2026-11-28 — far-out /jobposition/99999999
#     -> 404 ENVELOPE: the SAL-facet reading (fetch never rejects)
#     is REFUTED; the camp is a HYBRID: id=0 serves the ALL-NULL
#     SPECIMEN (a 0-special-case in fetch, #43634 kin) while every
#     OTHER non-existing id (negative AND far-out) 404s — there IS
#     an existence oracle on this surface, CONTRAST salaries/#43668.
#     (iii) RUN 2 OBSERVED 2026-11-28 (green 92/92) — /-1 and /-22
#     returned 404 on BOTH routes: the BY-ANALOGY pins held; the
#     ENTIRE family is now OBSERVED on BOTH {id} routes. NEVER
#     far-out-404-blind — PAI9 discipline upheld: the paste-only
#     /0-extrapolation WAS the mistake, caught by run 1.
#   REC2: strict 400 on BOUND typed params (limit/page/count long,
#     pagination_data bool, path id long) vs SILENT passthrough on
#     UNBOUND (unknown params, sqlfilterlines). NO {@pattern}/
#     {@choice} annotations anywhere in the class — the bankaccounts
#     annotation-watch has NO target on this surface (streak note).
#   REC3: DOCUMENTED CHOICE — NO id-form filter on either list;
#     scoping is DERIVED (fk_soc/search_sale on jobposition, parent
#     chain on candidature): EMPTY filter surface (PAI3 precedent).
#   REC4: limit idiom = if($limit) KIN verbatim on BOTH lists;
#     pagination_data DECLARED (holidays-form, envelope-shape asserts
#     + limit=0 page_count==1 pin); count mode on BOTH lists with the
#     full ordering battery (validation-wins-over-count; limit/page/
#     sortfield ignored in count mode; count=2 truthy-streak).
#   REC5: serialisation (id + date/amount/quadrant) via manual jq
#     C6 round; specimen-body shape notes: ALL-NULL with ~60
#     inherited fields + "specimen": 0; date-rendering facet
#     (#43661) probed on REAL rows.
#   REC6: gate order SEVENTH #43620-kin datapoint (GATE-FIRST on all
#     four GET routes, source-sealed; C6 confirms); REVISED facet:
#     candidature routes gate on the jobposition right — confirmed
#     BY DESIGN via the GUI permission list (one bundled right
#     covers both object types; BUG framing withdrawn pre-posting);
#     remaining facet = naming/metadata mismatch — FILED AS WISH:
#     GitHub issue #43673 (2026-11-28); the fetch-first/specimen
#     interplay on external keys stays a C6 probe 2 facet.
#   REC7: spec-of-record — swagger section /recruitments CONFIRMED
#     2026-11-28; closes at first green run.
#   REC8: artefacts/no-mechanism watch — NO forbiddenfield strip
#     mechanism on a surface carrying candidate PII (email/phone/
#     birth/ip — strip-vs-execute contrast probes in C6 probe 8;
#     FILED AS WISH: GitHub issue #43672, 2026-11-28);
#     DEAD commented-out unset() family in _cleanObjectDatas (the
#     #43515 kin with a holidays-flavour mass, unique shape here:
#     comments-not-code); "__construct @url GET /" route quirk
#     (bare-path probe); "candatures" docblock typo; generic-
#     pollution catalogue entry; POST-gap candidates logged during
#     fixture build (phase 2 material only).
#
# SCHEMA-SEAL REQUESTED from contributor (BEFORE the sqlfilters
#   matrix is trusted):
#     SHOW COLUMNS FROM llx_recruitmentjobposition;
#     SHOW COLUMNS FROM llx_recruitmentcandidature;
#   (phpMyAdmin dump / command paste) — PENDING at first run; the
#   docblock-example probes (t.ref, t.date_creation) below are pinned
#   provisionally 200 and are the DESIGNATED flip-candidates of this
#   suite (PAI8-iii reading: 503 = stale docblock artefact AGAIN).
#   Column-existence is decided INDIVIDUALLY per table
#   (datec-vs-date_creation lesson).

# ---------------------------------------------------------------- GET /recruitments/jobposition (index)

# Positive: list, source-sealed alias t, capture first id for the
#   get() round-trips. REQUIRES the fixture (>=1 job position).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sortfield=t.rowid&sortorder=ASC&limit=5
HTTP 200
[Captures]
jobposition_id: jsonpath "$[0].id"
[Asserts]
jsonpath "$" count <= 5
jsonpath "$[0].id" exists

# Sortorder idiom (source-sealed: db->order, no coercion branch):
#   lowercase "desc" accepted.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sortfield=t.rowid&sortorder=desc&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Unknown sortorder value: db->order sanitation decides; 200-with-
#   list is the primary expectation (family streak).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sortfield=t.rowid&sortorder=NOTASORTORDER&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Sort on a jobposition-specific column (label — real column per the
#   specimen paste; SCHEMA-SEAL confirms at run).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sortfield=t.label&sortorder=ASC&limit=5
HTTP 200
[Asserts]
jsonpath "$" count <= 5

# Family pin: unknown sortfield -> query error -> RestException(503).
#   Legal alias, bogus column.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sortfield=t.nosuchfield&sortorder=ASC&limit=5
HTTP 503
[Asserts]
jsonpath "$.error" exists

# Page 1 — pagination works.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?page=1&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Far-out page -> empty array, not an error.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?page=999&limit=2
HTTP 200
[Asserts]
jsonpath "$" count == 0

# REC4 (source-sealed clamp inside if($limit)): negative page ->
#   clamped to 0, no 500.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?page=-1&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# REC4 (source-sealed if($limit) idiom): negative limit SKIPS plimit
#   -> UNBOUNDED list; 200 either way on a small fixture, row-count
#   NOT asserted.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?limit=-1
HTTP 200
[Asserts]
jsonpath "$" isCollection

# REC2: non-numeric limit (typed long) -> 400. Bound-param streak.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?limit=abc
HTTP 400
[Asserts]
jsonpath "$.error" exists

# REC2: non-numeric page (typed long) -> 400. Streak probe.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?page=abc
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# REC4 (pagination_data DECLARED here, bool typed): true reshapes the
#   payload into {data:[...], pagination:{...}} — ENVELOPE SHAPE
#   asserted, not values.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?limit=2&pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" isCollection
jsonpath "$.pagination" exists
jsonpath "$.pagination.total" exists

# REC4: pagination_data=false -> the plain list shape (no envelope).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?limit=2&pagination_data=false
HTTP 200
[Asserts]
jsonpath "$" isCollection

# REC2: pagination_data junk (typed bool) -> 400. Bound-param streak.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?limit=2&pagination_data=junk
HTTP 400
[Asserts]
jsonpath "$.error" exists

# REC4 (#42952 pattern, PARAMETERISED shape): limit=0 skips plimit
#   AND pagination_data declared — 200 with the envelope; the source
#   pins page_count==1 when limit<=0 ('($limit > 0 ? ceil(...) : 1)').
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?limit=0&pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" isCollection
jsonpath "$.pagination" exists
jsonpath "$.pagination.page_count" == 1

# REC2: unbound unknown parameter — silent passthrough.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?nosuchparameter=42&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# properties (declared, string): restrict to id + label — both REAL
#   fields per the specimen paste.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?properties=id,label&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# properties with one unknown field: _filterObjectProperties decides
#   (family behaviour: unknown names ignored or empty — NOT pinned
#   value-wise; 200 shape-only, flip-candidate if an error appears).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?properties=nosuchproperty&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# ---------------------------------------------------------------- Index: count mode (REC4, @since 25.0.0)

# count=1: {"count": <n>} — number, no list payload.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?count=1
HTTP 200
[Asserts]
jsonpath "$.count" exists

# REC4 (source-sealed truthiness gate 'if ($count)'): count=2 is also
#   truthy -> STILL count mode ({"count": n}, not a list of 2).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?count=2
HTTP 200
[Asserts]
jsonpath "$.count" exists

# count honours sqlfilters (validated BEFORE the count branch,
#   source-sealed).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?count=1&sqlfilters=(t.rowid%3A%3E%3A%270%27)
HTTP 200
[Asserts]
jsonpath "$.count" exists

# REC4 (validation-wins-over-count): bad sqlfilters syntax 400s
#   BEFORE counting.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?count=1&sqlfilters=(t.rowid%20%3E%3A%20%27x%27)
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# count returns BEFORE order(): unknown sortfield IGNORED in count
#   mode -> 200 (contrast the list's 503 pin above).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?count=1&sortfield=t.nosuchfield
HTTP 200
[Asserts]
jsonpath "$.count" exists

# count + limit/page: both ignored in count mode.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?count=1&limit=5&page=1
HTTP 200
[Asserts]
jsonpath "$.count" exists

# REC2: limit stays typed (long) in count mode — junk -> 400.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?count=1&limit=abc
HTTP 400
[Asserts]
jsonpath "$.error" exists

# REC2: count itself typed long — junk -> 400.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?count=abc
HTTP 400
[Asserts]
jsonpath "$.error" exists

# ---------------------------------------------------------------- Index: sqlfilters matrix (REC8 no-forbidden-list facet)

# Always-true filter on the source-sealed alias t.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sqlfilters=(t.rowid%3A%3E%3A%270%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" count <= 10

# Always-false filter: valid empty collection.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sqlfilters=(t.rowid%3A%3C%3A%270%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Empty sqlfilters: guard skips parsing, list served.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sqlfilters=&limit=5
HTTP 200
[Asserts]
jsonpath "$" count <= 5

# LIKE matching nothing on a jobposition-specific column (label —
#   REAL column per the specimen paste).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sqlfilters=(t.label%3Alike%3A%27ZZZ-NO-SUCH-LABEL%25%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Family pin: unknown legal-alias column -> query error -> 503.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sqlfilters=(t.nosuchcolumn%3A%3D%3A%271%27)&limit=10
HTTP 503
[Asserts]
jsonpath "$.error" exists

# DOCBLOCK FLIP-CANDIDATE 1 (REC8): docblock example clause 1 names
#   t.ref — its existence on llx_recruitmentjobposition is UNSEALED
#   (specimen body carries the INHERITED ref:null; a native column is
#   PLAUSIBLE for jobposition refs, e.g. the "PJ/SJ" flavour). PIN
#   HISTORY: (i) 2026-11-28 pinned 200 provisionally (schema-seal
#   PENDING); (ii) OBSERVED/flip at run — 503 = stale docblock
#   artefact AGAIN (PAI8-iii reading).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sqlfilters=(t.ref%3Alike%3A%27SO-%25%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# DOCBLOCK FLIP-CANDIDATE 2 (REC8): docblock example clause 2 names
#   t.date_creation. PIN HISTORY: (i) 2026-11-28 pinned 200
#   provisionally (specimen paste shows a date_creation KEY, but
#   datec-vs-date_creation is decided INDIVIDUALLY per table;
#   SHOW COLUMNS seal PENDING); (ii) OBSERVED/flip at run.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sqlfilters=(t.date_creation%3A%3E%3A%2720160101%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# SOURCE-SEALED: invalid sqlfilters syntax -> 400 (validation guard).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sqlfilters=(t.rowid%20%3E%3A%20%272000-01-01%27)&limit=10
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# Injection fuzz: quote inside value — never 500.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sqlfilters=(t.label%3Alike%3A%27%25%27%27OR%271%27%3D%271%27%25%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# ---------------------------------------------------------------- sqlfilterlines — ABSENT (two-probe regression guard)

# Guard 1: valid-form must be silently ignored (200).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sqlfilterlines=(t.rowid%3A%3E%3A%270%27)&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Guard 2 (decisive, #43388 vs #43430/#43439): bad syntax -> 200 =
#   silently ignored (expected); 400 = bound (flip).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sqlfilterlines=(t.rowid%20%3E%3A%20%27x%27)&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# ---------------------------------------------------------------- Combined smoke (all documented filters at once)

GET http://{{hostnport}}/api/index.php/recruitments/jobposition?sortfield=t.rowid&sortorder=DESC&limit=3&page=0&sqlfilters=(t.rowid%3A%3E%3A%270%27)
HTTP 200
[Asserts]
jsonpath "$" count <= 3

# Count-mode combined smoke (count + filter + sort, sort ignored).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition?count=1&sqlfilters=(t.rowid%3A%3E%3A%270%27)&sortfield=t.rowid&sortorder=DESC
HTTP 200
[Asserts]
jsonpath "$.count" exists

# ---------------------------------------------------------------- GET /recruitments/jobposition/{id}

# Positive round-trip: the captured list id resolves (real row).
GET http://{{hostnport}}/api/index.php/recruitments/jobposition/{{jobposition_id}}
HTTP 200
[Asserts]
jsonpath "$.id" exists

# REC1 (far-out): PIN HISTORY: (i) 2026-11-28 pinned 200 by the SAL-
#   facet reading (fetch never rejects -> specimen everywhere);
#   (ii) OBSERVED/FLIP AT RUN 1 2026-11-28 — 404 ENVELOPE. The
#   specimen camp is a /0-ONLY special case on this surface
#   (hybrid camp; #43634 kin, salaries-contrast). Existence oracle
#   PRESENT for non-zero ids.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition/99999999
HTTP 404
[Asserts]
jsonpath "$.error" exists

# REC2: non-numeric path id (typed long) -> 400. Streak probe.
#   Note: binding-vs-gate order (the #43620 /abc-400 facet) decided
#   by the LOWKEY zero-rights probe in C6 probe 1.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition/abc
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# REC1: id=0 — the paste-OBSERVED specimen pin (200 ALL-NULL, both
#   routes). PIN HISTORY: (i) BY-PASTE 2026-11-28 (explorer paste,
#   HTTP 200, id null, specimen: 0); (ii) OBSERVED run 1. NEVER
#   body-assert: a wrong-row answer (PAI9 shape) is body-silent by
#   design.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition/0
HTTP 200

# REC1: /-1 — PIN HISTORY: (i) 2026-11-28 pinned 200 by the
#   extrapolated specimen camp; (ii) FLIP AT RUN 1 2026-11-28 —
#   far-out /99999999 OBSERVED 404, refuting the widened camp; /-1
#   re-pinned 404 BY-ANALOGY (same non-existing-id mechanics);
#   confirm at run 2.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition/-1
HTTP 404
[Asserts]
jsonpath "$.error" exists

# REC1: /-22 — same family pin as /-1 (404 BY-ANALOGY, run-1 flip).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition/-22
HTTP 404
[Asserts]
jsonpath "$.error" exists

# REC2: unbound unknown parameter on get(): silent passthrough.
GET http://{{hostnport}}/api/index.php/recruitments/jobposition/{{jobposition_id}}?nosuchparameter=1
HTTP 200
[Asserts]
jsonpath "$.id" exists

# ---------------------------------------------------------------- GET /recruitments/candidature (index)

# Positive: list, source-sealed alias t, capture first id. REQUIRES a
#   candidature fixture (>=1 application) — if the instance holds
#   NONE, this capture errors ("No query result"): a MISSING FIXTURE,
#   not a pin failure (create via the GUI Recruitment/candidature tab
#   or POST /recruitments/candidature).
# NOTE (REC6, source-sealed): this list gates on the JOBPOSITION read
#   right, and restrictonsocid=0 — NO fk_soc scoping clause on the
#   list itself (scoping walks the PARENT job position's thirdparty
#   on the {id} routes only).
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sortfield=t.rowid&sortorder=ASC&limit=5
HTTP 200
[Captures]
candidature_id: jsonpath "$[0].id"
[Asserts]
jsonpath "$" count <= 5
jsonpath "$[0].id" exists

# Sortorder idiom: lowercase desc accepted (db->order, no coercion).
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sortfield=t.rowid&sortorder=desc&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Unknown sortorder: db->order sanitation decides; 200 primary.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sortfield=t.rowid&sortorder=NOTASORTORDER&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Sort on a candidature-specific column (lastname — REAL column per
#   the specimen paste; SCHEMA-SEAL confirms at run).
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sortfield=t.lastname&sortorder=ASC&limit=5
HTTP 200
[Asserts]
jsonpath "$" count <= 5

# Family pin: unknown sortfield -> query error -> 503.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sortfield=t.nosuchfield&sortorder=ASC&limit=5
HTTP 503
[Asserts]
jsonpath "$.error" exists

# Page 1 pagination.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?page=1&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Far-out page -> empty array, not an error.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?page=999&limit=2
HTTP 200
[Asserts]
jsonpath "$" count == 0

# REC4: negative page clamped inside if($limit) -> no 500.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?page=-1&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# REC4: limit<=0 skips plimit -> UNBOUNDED; row-count NOT asserted.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?limit=-1
HTTP 200
[Asserts]
jsonpath "$" isCollection

# REC2: limit typed long — junk -> 400.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?limit=abc
HTTP 400
[Asserts]
jsonpath "$.error" exists

# REC2: page typed long — junk -> 400.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?page=abc
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# REC4: pagination_data DECLARED bool — true reshapes to the envelope.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?limit=2&pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" isCollection
jsonpath "$.pagination" exists
jsonpath "$.pagination.total" exists

# REC4: pagination_data=false -> plain list shape.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?limit=2&pagination_data=false
HTTP 200
[Asserts]
jsonpath "$" isCollection

# REC2: pagination_data junk (typed bool) -> 400. Streak.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?limit=2&pagination_data=junk
HTTP 400
[Asserts]
jsonpath "$.error" exists

# REC4 (#42952 pattern): limit=0 + pagination_data=true — envelope
#   with page_count==1 (source-sealed '($limit > 0 ? ceil(...) : 1)').
GET http://{{hostnport}}/api/index.php/recruitments/candidature?limit=0&pagination_data=true
HTTP 200
[Asserts]
jsonpath "$.data" isCollection
jsonpath "$.pagination" exists
jsonpath "$.pagination.page_count" == 1

# REC2: unbound unknown parameter — silent passthrough.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?nosuchparameter=42&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# properties (declared, string): restrict to id + lastname + email —
#   all REAL candidature columns per the specimen paste.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?properties=id,lastname,email&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# properties with one unknown field: 200 shape-only (flip-candidate
#   if an error appears).
GET http://{{hostnport}}/api/index.php/recruitments/candidature?properties=nosuchproperty&limit=2
HTTP 200
[Asserts]
jsonpath "$" isCollection

# ---------------------------------------------------------------- Candidature index: count mode (REC4, @since 25.0.0)

# count=1: {"count": <n>} — number, no list payload.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?count=1
HTTP 200
[Asserts]
jsonpath "$.count" exists

# REC4 (truthiness gate 'if ($count)'): count=2 still count mode.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?count=2
HTTP 200
[Asserts]
jsonpath "$.count" exists

# count honours sqlfilters (validated BEFORE the count branch).
GET http://{{hostnport}}/api/index.php/recruitments/candidature?count=1&sqlfilters=(t.rowid%3A%3E%3A%270%27)
HTTP 200
[Asserts]
jsonpath "$.count" exists

# REC4 (validation-wins-over-count): bad syntax 400s before counting.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?count=1&sqlfilters=(t.rowid%20%3E%3A%20%27x%27)
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# count returns BEFORE order(): unknown sortfield ignored in count
#   mode -> 200.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?count=1&sortfield=t.nosuchfield
HTTP 200
[Asserts]
jsonpath "$.count" exists

# count + limit/page: ignored in count mode.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?count=1&limit=5&page=1
HTTP 200
[Asserts]
jsonpath "$.count" exists

# REC2: limit typed (long) in count mode — junk -> 400.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?count=1&limit=abc
HTTP 400
[Asserts]
jsonpath "$.error" exists

# REC2: count typed long — junk -> 400.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?count=abc
HTTP 400
[Asserts]
jsonpath "$.error" exists

# ---------------------------------------------------------------- Candidature index: sqlfilters matrix (REC8 PII facet)

# Always-true filter on the source-sealed alias t.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sqlfilters=(t.rowid%3A%3E%3A%270%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" count <= 10

# Always-false filter: valid empty collection.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sqlfilters=(t.rowid%3A%3C%3A%270%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Empty sqlfilters: guard skips parsing, list served.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sqlfilters=&limit=5
HTTP 200
[Asserts]
jsonpath "$" count <= 5

# LIKE matching nothing on a candidature-specific column (email —
#   REAL column per the specimen paste).
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sqlfilters=(t.email%3Alike%3A%27ZZZ-NO-SUCH-EMAIL%25%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# Family pin: unknown legal-alias column -> query error -> 503.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sqlfilters=(t.nosuchcolumn%3A%3D%3A%271%27)&limit=10
HTTP 503
[Asserts]
jsonpath "$.error" exists

# DOCBLOCK FLIP-CANDIDATE 1 (REC8): docblock example clause 1 names
#   t.ref — the candidature specimen carries the INHERITED ref:null
#   key only; a NATIVE ref column is unsealed (SHOW COLUMNS seal
#   PENDING). PIN HISTORY: (i) 2026-11-28 pinned 200 provisionally;
#   (ii) OBSERVED/flip at run — 503 = stale docblock artefact AGAIN.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sqlfilters=(t.ref%3Alike%3A%27SO-%25%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# DOCBLOCK FLIP-CANDIDATE 2 (REC8): t.date_creation — decided
#   INDIVIDUALLY per table (datec-vs-date_creation lesson); pinned
#   200 provisionally, schema-seal PENDING.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sqlfilters=(t.date_creation%3A%3E%3A%2720160101%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# SOURCE-SEALED: invalid sqlfilters syntax -> 400.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sqlfilters=(t.rowid%20%3E%3A%20%272000-01-01%27)&limit=10
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# Injection fuzz: quote inside value — never 500.
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sqlfilters=(t.email%3Alike%3A%27%25%27%27OR%271%27%3D%271%27%25%27)&limit=10
HTTP 200
[Asserts]
jsonpath "$" isCollection

# ---------------------------------------------------------------- sqlfilterlines — ABSENT (two-probe regression guard)

# Guard 1: valid-form silently ignored (200).
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sqlfilterlines=(t.rowid%3A%3E%3A%270%27)&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# Guard 2 (decisive, #43388 vs #43430/#43439): bad syntax -> 200 =
#   silently ignored (expected); 400 = bound (flip).
GET http://{{hostnport}}/api/index.php/recruitments/candidature?sqlfilterlines=(t.rowid%20%3E%3A%20%27x%27)&limit=2
HTTP 200
[Asserts]
jsonpath "$" count <= 2

# ---------------------------------------------------------------- Combined smoke (all documented filters at once)

GET http://{{hostnport}}/api/index.php/recruitments/candidature?sortfield=t.rowid&sortorder=DESC&limit=3&page=0&sqlfilters=(t.rowid%3A%3E%3A%270%27)
HTTP 200
[Asserts]
jsonpath "$" count <= 3

# Count-mode combined smoke (count + filter + sort, sort ignored).
GET http://{{hostnport}}/api/index.php/recruitments/candidature?count=1&sqlfilters=(t.rowid%3A%3E%3A%270%27)&sortfield=t.rowid&sortorder=DESC
HTTP 200
[Asserts]
jsonpath "$.count" exists

# ---------------------------------------------------------------- GET /recruitments/candidature/{id}

# Positive round-trip: the captured list id resolves (real row).
#   NOTE (REC6): gated via the JOBPOSITION read right + the parent-
#   chain check (_checkAccessToJobPositionOfCandidature) — 200 here
#   proves the whole chain passed for an internal admin key.
GET http://{{hostnport}}/api/index.php/recruitments/candidature/{{candidature_id}}
HTTP 200
[Asserts]
jsonpath "$.id" exists

# REC1 (far-out): PIN HISTORY: (i) 2026-11-28 pinned 200 by the SAL-
#   facet reading (fetch never rejects -> specimen everywhere);
#   (ii) FLIP AT RUN 1 2026-11-28 — the JOBPOSITION far-out probe
#   OBSERVED 404 envelope, refuting the widened camp; the candidature
#   mirror re-pinned 404 BY-ANALOGY (same indexJobPosition-derived
#   get mechanics, same WHERE t.rowid shape); confirm at run 2.
#   Existence oracle PRESENT for non-zero ids (SAL-contrast).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/recruitments/candidature/99999999
HTTP 404
[Asserts]
jsonpath "$.error" exists

# REC2: non-numeric path id (typed long) -> 400. Streak probe.
#   Binding-vs-gate order decided by the LOWKEY zero-rights probe in
#   C6 probe 1.
GET http://{{hostnport}}/api/index.php/recruitments/candidature/abc
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# REC1: id=0 — the paste-OBSERVED specimen pin (200 ALL-NULL).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/recruitments/candidature/0
HTTP 200

# REC1: /-1 — PIN HISTORY: (i) 2026-11-28 pinned 200 (extrapolated
#   specimen camp); (ii) FLIP AT RUN 1 2026-11-28 — re-pinned 404
#   BY-ANALOGY with the observed jobposition far-out 404; confirm
#   at run 2.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/recruitments/candidature/-1
HTTP 404
[Asserts]
jsonpath "$.error" exists

# REC1: /-22 — same family pin as /-1 (404 BY-ANALOGY, run-1 flip).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/recruitments/candidature/-22
HTTP 404
[Asserts]
jsonpath "$.error" exists

# REC2: unbound unknown parameter on get(): silent passthrough.
GET http://{{hostnport}}/api/index.php/recruitments/candidature/{{candidature_id}}?nosuchparameter=1
HTTP 200
[Asserts]
jsonpath "$.id" exists

# ---------------------------------------------------------------- C6 MANUAL PROBES (shell-agnostic, PENDING until run)
# All manual probes: POSIX loop, export on its own line, NO
#   placeholders in commands; jq --arg for interpolation; curl with
#   http://${DOLIHOST}/api/index.php/... — never a hardcoded host.
#   Never {{lowkey}} in this file; LOWKEY only via manual curl.
#
# 0) CONTROL PROBE FIRST (standing discipline): confirm the surface
#    answers at all before any hypothesis test.
#      export ADMINKEY=<admin-api-key>
#      export DOLIHOST=localhost:8080
#      curl -s -w "\nHTTP %{http_code}\n" -H "DOLAPIKEY: ${ADMINKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments/jobposition?limit=1"
#    (iii) RUN 2 OBSERVED 2026-11-28 (green 92/92) — the /-1/-22
#    analogies held; the ENTIRE family is OBSERVED on BOTH routes:
#    /0 -> 200 all-null specimen, /-1 /-22 /99999999 -> 404 envelope.
#    RESULT-FIELD: OBSERVED (hurl-side pins); the jq body-shape
#    round remains available for deep verification.
#
# 1) ZERO-RIGHTS MATRIX (LOWKEY) — covers all FOUR GET gates. REC6
#    predicts GATE-FIRST 403 everywhere (source-sealed); any non-403
#    (esp. 404/200) instantiates the #43620 oracle. The /abc entries
#    decide binding-vs-gate order on typed path ids (the BAF-facet:
#    400 = binding-before-gate, 403 = gate-before-binding).
#      export LOWKEY=<zero-rights-key>
#      for p in "jobposition?limit=1" "jobposition/99999999" \
#        "jobposition/0" "jobposition/abc" \
#        "candidature?limit=1" "candidature/99999999" \
#        "candidature/0" "candidature/abc"; do \
#        printf "probe recruitments/%s -> " "${p}"; \
#        curl -s -w "\nHTTP %{http_code}\n" -H "DOLAPIKEY: ${LOWKEY}" \
#          "http://${DOLIHOST}/api/index.php/recruitments/${p}"; done
#    EXPECTED (REC6): 403 on ALL eight; /abc may 400 under
#    binding-before-gate.
#    RESULT-FIELD: PENDING.
#
# 2) EXTERNAL-USER SCOPING (source-sealed, three layers — the
#    fk_soc/search_sale derivation on the jobposition list, the
#    societe check via _checkAccessToThirdpartyOfJobPosition, and
#    the candidature parent-chain):
#      export EKEY=<external-user-key with the recruitment read right>
#      curl -s -w "\nHTTP %{http_code}\n" -H "DOLAPIKEY: ${EKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments/jobposition?limit=10"
#      curl -s -w "\nHTTP %{http_code}\n" -H "DOLAPIKEY: ${EKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments/jobposition/<a runtime-captured jobposition id>"
#      curl -s -w "\nHTTP %{http_code}\n" -H "DOLAPIKEY: ${EKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments/jobposition/<id with fk_soc=0 if any>"
#      curl -s -w "\nHTTP %{http_code}\n" -H "DOLAPIKEY: ${EKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments/candidature/<a runtime-captured candidature id>"
#      curl -s -w "\nHTTP %{http_code}\n" -H "DOLAPIKEY: ${EKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments/jobposition/99999999"
#    EXPECTED (source-sealed): an external key sees ONLY rows linked
#    to its OWN thirdparty (possibly EMPTY — empty scoping IS an
#    answer, PAI-C6 discipline); any record not linked to a
#    thirdparty -> 403 "not linked to any thirdparty not allowed for
#    external login"; dangling fk_soc -> 404 "Thirdparty ... not
#    found"; far-out id on the EXTERNAL key -> BOTH facets live
#    (fetch-first specimen-200 vs the null-fk_soc external 403 —
#    whichever fires is the OBSERVED truth; recorded per facet).
#    RESULT-FIELD: PENDING.
#
# 3) WRITE-WITHOUT-READ / GATE-BORROWING GUI-COUPLING CHECKS (REC6
#    novel facet): can a user hold recruitment/recruitmentjobposition/
#    WRITE without READ? If the GUI refuses the grant: N/A-BY-DESIGN.
#    If granted: POST/PUT on candidature should ACCEPT while GET
#    403s (write routes borrow ONLY the jobposition right — same
#    object name — so this checks the coupling trait itself).
#      export WKEY=<write-without-read-key>
#      curl -s -w "\nHTTP %{http_code}\n" -H "DOLAPIKEY: ${WKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments/jobposition?limit=1"
#      curl -s -w "\nHTTP %{http_code}\n" -H "DOLAPIKEY: ${WKEY}" \
#        -X POST -H "Content-Type: application/json" \
#        -d '{"label":"hurl-gate-probe","qty":1}' \
#        "http://${DOLIHOST}/api/index.php/recruitments/jobposition"
#    EXPECTED: GET -> 403; POST -> 200 (or the POST-gap shape from
#    the fixture-build lesson). Also probe the DELETE gate borrowing
#    on BOTH objects (deleteCandidature gates on the JOBPOSITION
#    delete right — confirm the right-name reading live). Write-side
#    probes ONLY through this manual section — the hurl file stays
#    GET-only.
#    RESULT-FIELD: PENDING.
#
# 4) SERIALISATION JQ PROBES (REC5 decides; id tally #43307 — ten
#    STRING vs TWO NUMBER entering this episode; date-rendering
#    facet #43661 — empty-string vs null vs 0, decided per field):
#      export DOLIHOST=localhost:8080
#      curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments/jobposition?limit=5" \
#        | jq '.[0].id, (.[0].id|type)'
#      curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments/jobposition/<id>" \
#        | jq '.id, (.id|type), .ref, (.ref|type), .label, (.label|type), \
#              .qty, (.qty|type), .remuneration_suggested, \
#              (.remuneration_suggested|type), .date_planned, \
#              (.date_planned|type), .date_creation, (.date_creation|type), \
#              .tms, (.tms|type), .fk_soc, (.fk_soc|type)'
#      curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments/candidature/<id>" \
#        | jq '.id, (.id|type), .lastname, (.lastname|type), .email, \
#              (.email|type), .date_birth, (.date_birth|type), \
#              .email_date, (.email_date|type), .remuneration_requested, \
#              (.remuneration_requested|type), .ip, (.ip|type)'
#    RESULT-FIELD: PENDING.
#
# 5) FALSY-ID BODY-SHAPE JQ PROBE (REC1 pin verification — campes are
#    decided by BODY SHAPE, never by status alone. RUN 1 UPDATE: the
#    hybrid camp is OBSERVED — /0 = all-null specimen, far-out = 404
#    envelope; the jq probe now verifies BOTH branches and the
#    /-1/--22 analogies):
#      export DOLIHOST=localhost:8080
#      for p in "jobposition/0" "jobposition/-1" "jobposition/-22" \
#        "jobposition/99999999" "candidature/0" "candidature/-1" \
#        "candidature/-22" "candidature/99999999"; do \
#        printf "%s -> " "${p}"; \
#        curl -s -w "HTTP %{http_code} " -H "DOLAPIKEY: ${ADMINKEY}" \
#          -o /dev/null \
#          "http://${DOLIHOST}/api/index.php/recruitments/${p}"; \
#        curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#          "http://${DOLIHOST}/api/index.php/recruitments/${p}" \
#          | jq -c '{id: .id, ref: .ref, label: .label, lastname: .lastname, specimen: .specimen}'; \
#      done
#    EXPECTED (hybrid, run-1 shape): /0 -> HTTP 200 + all-null
#    specimen; /-1 /-22 /99999999 -> HTTP 404 + error envelope. Any
#    populated row anywhere = wrong-row camp (PAI9 flip -> BUG
#    candidate phase 2).
#    RESULT-FIELD: PENDING.
#
# 6) FILTER-LEAKAGE GUARD (sqlfilters rowid equality; tostring BOTH
#    sides — the shipments string-vs-number trap):
#      export DOLIHOST=localhost:8080
#      export JPID=<a runtime-captured jobposition id>
#      curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments/jobposition?sqlfilters=(t.rowid%3A%3D%3A%27${JPID}%27)&limit=100" \
#        | jq --arg jpid "${JPID}" '[.[] | select((.id|tostring) != $jpid)] | length'
#    Expected 0. Nonzero = leakage -> BUG issue (phase 2). Repeat for
#    candidature with a captured candidature id.
#    RESULT-FIELD: PENDING.
#
# 7) PII EXECUTE-PROBES (REC8 no-forbidden-list facet): the class has
#    NO forbiddenfilterfields list, so clauses on REAL PII columns
#    must EXECUTE — LIKE '%' matches all rows, LIKE 'ZZZ-NONE' none.
#    Identical counts would instead indicate a silent strip (HOL9/
#    #43663 kin — an unexpected sight on a blacklisting-free class).
#      export DOLIHOST=localhost:8080
#      curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments/candidature?sqlfilters=(t.email%3Alike%3A%27%25%27)&limit=100" \
#        | jq 'length'
#      curl -s -H "DOLAPIKEY: ${ADMINKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments/candidature?sqlfilters=(t.email%3Alike%3A%27ZZZ-NONE%27)&limit=100" \
#        | jq 'length'
#    Expected: total vs 0 (EXECUTE). Same pair on t.ip and t.phone.
#    RESULT-FIELD: PENDING.
#
# 8) BARE-PATH CONSTRUCTOR ROUTE (REC8 quirk): the __construct()
#    docblock carries "@url GET /" — swagger does NOT advertise a
#    bare GET /recruitments. The explorer decides (503/404/200
#    whatever it answers is a catalogue note — never a pin):
#      curl -s -w "\nHTTP %{http_code}\n" -H "DOLAPIKEY: ${ADMINKEY}" \
#        "http://${DOLIHOST}/api/index.php/recruitments"
#    RESULT-FIELD: PENDING.
#
# 9) SOURCE-READ CHECKLIST — CLOSED 2026-11-28 (full class source
#    pasted and analysed; class Recruitments; docblock \file line
#    says api_recruitment.class.php — the prompt guessed
#    api_recruitments.class.php: docblock-vs-prompt divergence noted,
#    on-disk verification PENDING at first run):
#    (i) gates: all four GET routes = recruitment/recruitmentjobposition/
#        read GATE-FIRST; write routes = the same object-name write
#        right; deletes = the same object-name delete right;
#        candidature routes BORROW the jobposition right (REC6);
#    (ii) aliases: t on BOTH lists (+ ef extrafields joins); no u/s
#        joins;
#    (iii) NO id-form filters (REC3 empty-surface choice);
#    (iv) limit idiom: if($limit) + plimit($limit+1) + inner page
#        clamp — REC4 closed (family KIN verbatim);
#    (v) @since tags: count 25.0.0 on BOTH lists; no {@choice}/
#        {@pattern} anywhere (REC2 annotation-watch has no target);
#    (vi) artefacts: dead commented-out unset() family;
#        "List candatures" typo; constructor @url GET / quirk;
#        NO forbiddenfilterfields despite candidature PII (REC8);
#    (vii) subresources/by-value routes: NONE (closed NEGATIVE).
#    Retained grep for re-runs:
#      grep -n "function index\|function get\|hasRight\|@url\|@param\|@since\|FROM " \
#        htdocs/recruitment/class/api_recruitment.class.php

# ---------------------------------------------------------------- FAMILY STATUS AT OPENING
# Recruitments OPENS as a DOUBLE-surface suite (four GET routes, two
#   object types, ONE borrowed gate) with a HYBRID falsy-id camp
#   OBSERVED at run 1: /0 serves the ALL-NULL SPECIMEN on BOTH {id}
#   routes (paste-OBSERVED), while far-out /99999999 -> 404 ENVELOPE
#   (run-1 OBSERVED) — an existence oracle PRESENT for non-zero ids,
#   salaries-contrast. Second NOVEL facet: the candidature surface
#   borrows the jobposition rights wholesale (REC6 — read, write
#   AND delete). Third: NO forbiddenfield mechanism on a candidature
#   surface carrying PII (email/phone/birth/ip — REC8). The
#   bare-path constructor route is a family-first oddity probe.
#   Existing tallies gain EVIDENCE on the existing issues (#43307,
#   #43386, #43568, #43430/#43439, #42952, #43515, #43514, #43569,
#   #43596, #43620, #43634, #43661, #43663, #43664, #43666, #43667,
#   #43668, #43669) — never duplicates. Findings remain CATALOGUE-
#   only (episode decision: no comment drafts; own BUG/WISH files
#   only for REAL new shapes, phase 2, on explicit request).

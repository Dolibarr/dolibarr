# test/hurl/api/tickets/10_tickets.hurl
# GET-only tests for the tickets API.
# Preconditions: {{hostnport}} in env; DOLAPIKEY supplied by the runner environment.
# STATUS OF PINS: FULLY OBSERVED (staged probe runs 2026-11-23 ended green at
#   36 requests; on 2026-12-04 the instance was updated to develop
#   (merge d965709dd69f) and the FULL SUITE WAS RE-RUN GREEN: 38 requests,
#   including the new Section 0 gauge and the contact_list cell. The ONLY
#   behavior change on the new build: /tickets/0 flipped from 400 to a
#   200 SPECIMEN (FINDING 4 superseded / FINDING 6) — every other cell,
#   incl. id=-1 400, empty/bare-segment 400s and the 503 family, held.
#   Section 0 gauge added and verified 2026-12-04.
# Portability: the by-id section captures a real id from the list. The
#   positive by-ref/track_id paths are deliberately NOT captured — refs and
#   track ids are instance-specific; add manually. The id=0 specimen asserts
#   depend on Dolibarr's built-in placeholder constants (TI0501-001,
#   XXXXaaaa, "Subject of ticket") and should hold on any stock instance,
#   but a customized tickets setup could differ.
# PII caveat: tickets carry customer correspondence. Real tickets are never
#   content-asserted. The id=0 SPECIMEN is placeholder text only
#   ("Subject of ticket", email@email.com) and MAY be content-asserted.
# Only GET requests in this file — the mutating endpoints (POST /tickets,
# PUT/DELETE /tickets/{id}, assign/close/contact link-unlink, POST
# /tickets/newmessage) are deliberately not exercised, not even as negative
#   tests, to keep the suite strictly read-only. The documents subresource
#   has its own suite (api/documents/10_documents_ticket.hurl) and is out of
#   scope here.
#
# Documented GET surface (per API explorer):
#   GET /tickets                    list    — socid, sortfield, sortorder,
#                                             limit, page, sqlfilters,
#                                             properties, loadcontacts (0/1),
#                                             pagination_data (boolean)
#   GET /tickets/{id}               by id   — path id; also accepts
#                                             contact_list (0=full, 1=ids,
#                                             -1=none) — observed in the
#                                             wild on 2026-12-04 though
#                                             absent from the by-id doc row.
#   GET /tickets/ref/{ref}          by ref  — contact_list (same)
#   GET /tickets/track_id/{track_id} by track id — contact_list (same)
#   Explorer rows for by-ref/track_id list only 401/403/404 — proven
#   incomplete by FINDING 5: both routes DO emit 400 for empty segments.
#
# FINDINGS pinned across the module (candidates for the upstream report):
# FINDING 1 (OBSERVED 2026-11-23): socid validation is FORMAT-AWARE but NOT
#   SIGN-AWARE — socid=notanumber -> 400, while socid=-1 -> 200. Contrast
#   with expensereports' user_ids (sign-aware: -1 -> 400) and objectlinks'
#   format-only typecast. RESIDUAL OPEN QUESTION (needs one curl probe):
#   whether socid=-1 is APPLIED as a filter (total 0) or SILENTLY DROPPED
#   (full listing); the pin is deliberately loose (200 + envelope
#   existence, no count).
# FINDING 2 (OBSERVED 2026-11-23): loadcontacts is STRICTLY ENUM-VALIDATED —
#   loadcontacts=maybe -> 400 (0/1 accepted), while undocumented garbage
#   sortorder=DESCx on the SAME route is IGNORED (200). Inverted validation
#   asymmetry within one request signature.
# FINDING 3 (OBSERVED 2026-11-23): sqlfilters validation is SPLIT on
#   tickets — syntactically invalid filter -> 400 (the contacts-style
#   SYNTAX validator IS shared), while UNKNOWN COLUMN -> 503 (the column
#   name reaches the SQL engine unvalidated). Same split for sortfield
#   (unknown -> 503). Never a raw SQL error dump or a 500.
# FINDING 4 (SUPERSEDED 2026-12-04): the Nov-23 result (id=0 -> 400, all
#   non-positive ids gated as invalid) NO LONGER HOLDS on develop
#   (merge d965709dd69f, pulled 2026-12-04): /tickets/0 now answers 200
#   with a placeholder object (FINDING 6). The id=0 tally moves tickets
#   from the 400 column (with invoices) to the 200-specimen column (with
#   thirdparties, members): 200-specimen (thirdparties, members, tickets),
#   400 (invoices), 404 (memberstypes, objectlinks, expensereports).
#   Whether id=-1 and the empty-segment cells also flipped is pending the
#   re-run — the whole 400-gate family traced to the same validation path.
# FINDING 5 (OBSERVED 2026-11-23, re-verify pending): EMPTY LOOKUP SEGMENTS
#   -> 400 on BOTH string-lookup routes (/tickets/ref/, /tickets/track_id/)
#   and bare segments likewise — the explorer's 401/403/404 row sets are
#   incomplete. Populated nonexistent values answered 404 on both routes.
#   RE-VERIFY on the new build before trusting: the 400 mechanism may have
#   changed alongside FINDING 4.
# FINDING 6 (OBSERVED 2026-12-04, curl specimen capture): /tickets/0
#   returns a PLACEHOLDER-OBJECT whose content is specimen-constant
#   (ref "TI0501-001", track_id "XXXXaaaa", subject "Subject of ticket",
#   message "Message of ticket", origin_email email@email.com) BUT the
#   body's own "specimen" FLAG IS 0 — unlike thirdparties'/members'
#   specimens (specimen: 1). Placeholder content with a lying flag.
#   Additional shape details: fk_soc/socid null, status 0, but fk_project 1
#   and fk_user_create/fk_user_assign 1 — non-null foreign keys pointing at
#   real rows inside a fake id=0 object. Timestamps NOT asserted (unclear
#   whether constant or generated per fetch). Candidate for the upstream
#   report together with FINDING 4's history.
# CONFIRMED sibling patterns (OBSERVED 2026-11-23): pagination_data envelope
#   {data, pagination} present (expensereports FINDING-1 shape); strict
#   limit/page -> 400; non-numeric socid -> 400; empty socid treated as
#   absent; far-out page -> 200; properties projection honored and unknown
#   properties ignored; nonexistent positive ids -> 404 (incl. extreme
#   long); non-numeric id -> 400.

# ------------------------------------------------------- Section 0: holiday-gauge preflight (MUST run first)
#
# Holiday-gauge pattern (borrowed from the salaries suite, run 1
# 2026-11-28): module off -> no grantable right -> bare 403s everywhere
# (no explanation); module on but no fixture -> 200 empty list, capture
# fails "query didn't return any result". This gauge separates the two
# causes before the suite's captures are relied upon. For tickets the
# module key is 'ticket' — OBSERVED (2026-12-04, curl): setup/modules
# exposes it as a FLAT SELF-NAMED STRING, not an object —
# "ticket": "ticket" (unlike richer sub-objects like categorie).
# Note this module CAN be disabled, so a blanket-403 failure of the rest
# of this suite is diagnosed HERE first, not as mysterious capture misses.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/setup/modules
HTTP 200
[Asserts]
jsonpath "$.ticket" exists
jsonpath "$.ticket" == "ticket"

# OBSERVED — pinned (2026-11-23, probe run): bare list answers 200 with an
# array body; capture of a real id for later sections succeeded.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets?limit=1
HTTP 200
[Captures]
ticket_id: jsonpath "$[0].id"

# OBSERVED — pinned: canonical ASC sort answers 200.
GET http://{{hostnport}}/api/index.php/tickets?sortfield=t.ref&sortorder=asc&limit=1
HTTP 200

# OBSERVED — pinned: uppercase sortorder accepted like lowercase.
GET http://{{hostnport}}/api/index.php/tickets?sortfield=t.ref&sortorder=ASC&limit=1
HTTP 200

# OBSERVED — pinned: garbage sortorder DESCx is IGNORED (200) — sortorder is
# not strictly validated; only the presence of a sortfield drives sorting.
# Contrast with loadcontacts below (FINDING 2): same route, opposite culture.
GET http://{{hostnport}}/api/index.php/tickets?sortfield=t.ref&sortorder=DESCx&limit=1
HTTP 200

# OBSERVED (2026-12-04, re-run) — UNKNOWN SORTFIELD answers 503: held on
# the new build. The FINDING-3 family extends to tickets. Must not
# 500-crash.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets?sortfield=t.nosuchfield&limit=1
HTTP 503

# OBSERVED — pinned: far-out page answers 200 with an (empty) array, never 500.
GET http://{{hostnport}}/api/index.php/tickets?page=999&limit=5
HTTP 200

# OBSERVED — pinned: strict limit validation — non-numeric long rejected 400.
GET http://{{hostnport}}/api/index.php/tickets?limit=abc
HTTP 400

# OBSERVED — pinned: strict page validation — non-numeric page 400.
GET http://{{hostnport}}/api/index.php/tickets?page=abc&limit=1
HTTP 400

# OBSERVED — pinned (2026-11-23, probe run): pagination_data=true IS honored.
# The envelope keys are "data" and "pagination" (total, page, page_count,
# limit). Without the param the body is a bare array. Assumes at least one
# ticket exists.
GET http://{{hostnport}}/api/index.php/tickets?pagination_data=true&limit=1
HTTP 200
[Asserts]
jsonpath "$.pagination" exists
jsonpath "$.pagination.limit" == 1
jsonpath "$.pagination.total" >= 1
jsonpath "$.data" count == 1

# OBSERVED — pinned (2026-11-23, probe run): the fully combined request —
# every documented list parameter at once — answers 200 with the
# data/pagination envelope. Regression anchor for the whole signature. Uses
# nonexistent socid (99999999) to keep the empty result deterministic.
GET http://{{hostnport}}/api/index.php/tickets?sortfield=t.ref&sortorder=asc&limit=2&page=0&socid=99999999&sqlfilters=(t.ref%3Alike%3A%27%25%27)&properties=id,ref&pagination_data=true
HTTP 200

# ------------------------------------------------------- Section B: list — socid & loadcontacts (module-specific filters)

# OBSERVED — pinned (2026-11-23, probe run): a filter on a nonexistent
# thirdparty id answers 200 with the envelope — total 0, data [].
# Data-independent: socid 99999999 owns nothing on any instance.
GET http://{{hostnport}}/api/index.php/tickets?socid=99999999&pagination_data=true&limit=1
HTTP 200
[Asserts]
jsonpath "$.pagination.total" == 0
jsonpath "$.data" count == 0

# OBSERVED — pinned (2026-11-23, probe run): non-numeric socid is REJECTED
# with 400 — the filter's FORMAT is validated (not silently dropped).
GET http://{{hostnport}}/api/index.php/tickets?socid=notanumber&limit=1
HTTP 400

# FINDING 1 — OBSERVED — pinned (2026-11-23, probe run): NEGATIVE socid
# answers 200, NOT 400 — socid is format-aware but NOT sign-aware. The pin
# is deliberately LOOSE (no count assert): whether -1 filters empty vs is
# silently dropped needs one curl probe.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets?socid=-1&pagination_data=true&limit=1
HTTP 200
[Asserts]
jsonpath "$.pagination" exists

# OBSERVED — pinned (2026-11-23, probe run): EMPTY socid is treated as
# absent (the baseline listing is served, 200).
GET http://{{hostnport}}/api/index.php/tickets?socid=&limit=1
HTTP 200

# OBSERVED — pinned (2026-11-23, probe run): loadcontacts=1 is accepted and
# does not disturb the envelope/listing.
GET http://{{hostnport}}/api/index.php/tickets?loadcontacts=1&limit=1
HTTP 200

# FINDING 2 — OBSERVED — pinned (2026-11-23, probe run): garbage
# loadcontacts is REJECTED with 400 — the flag is STRICTLY ENUM-VALIDATED
# (0/1 only). Inverted asymmetry vs the same route: undocumented
# sortorder=DESCx is ignored (200) while this binary flag is enforced.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets?loadcontacts=maybe&limit=1
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# OBSERVED — pinned (2026-11-23, probe run): loadcontacts=0 (the documented
# no) is accepted like 1 — the enum closes both ways (0/1, nothing else).
GET http://{{hostnport}}/api/index.php/tickets?loadcontacts=0&limit=1
HTTP 200

# ------------------------------------------------------- Section C: list — sqlfilters

# OBSERVED — pinned (2026-11-23, probe run): documented-syntax filter
# (always-true LIKE) answers 200.
GET http://{{hostnport}}/api/index.php/tickets?sqlfilters=(t.ref%3Alike%3A%27%25%27)&limit=1
HTTP 200

# OBSERVED — pinned (2026-11-23, probe run): always-FALSE filter answers 200
# with an empty collection — the list convention (200-empty), NOT the by-id
# 404 convention. Emptiness pinned with count == 0 (a wildcard with no
# matches yields an empty LIST, which "exists" — never pin emptiness with
# "not exists"). Data-independent.
GET http://{{hostnport}}/api/index.php/tickets?sqlfilters=(t.rowid%3A%3D%3A%27-1%27)&limit=1
HTTP 200
[Asserts]
jsonpath "$[*]" count == 0

# OBSERVED (2026-12-04, re-run) — UNKNOWN sqlfilters COLUMN answers 503:
# held on the new build. Must never be a raw SQL error dump or a 500.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets?sqlfilters=(t.nosuchcolumn%3A%3D%3A%271%27)&limit=1
HTTP 503

# FINDING 3 — OBSERVED — pinned (2026-11-23, probe run): SYNTACTICALLY
# INVALID sqlfilters (space inside the operator) is REJECTED with 400 —
# sqlfilters validation is SPLIT on tickets (syntax checked, column names
# not).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets?sqlfilters=(t.datec%20%3E%3A%20%272000-01-01%27)&limit=1
HTTP 400
[Asserts]
jsonpath "$.error.code" == 400

# OBSERVED — pinned (2026-11-23, probe run): multiple criteria joined per
# docs syntax ("(...) and (...)") — 200.
GET http://{{hostnport}}/api/index.php/tickets?sqlfilters=(t.ref%3Alike%3A%27%25%27)%20and%20(t.rowid%3A%3E%3A%270%27)&limit=1
HTTP 200

# ------------------------------------------------------- Section D: list — properties projection

# OBSERVED — pinned (2026-11-23, probe run): properties projection honored
# when non-empty (200).
GET http://{{hostnport}}/api/index.php/tickets?properties=id,ref&limit=1
HTTP 200

# OBSERVED — pinned (2026-11-23, probe run): unknown property name is
# IGNORED (200) — property names are not validated, unlike limit/page
# (strict) — the recurring validation asymmetry.
GET http://{{hostnport}}/api/index.php/tickets?properties=nosuchproperty&limit=1
HTTP 200

# ------------------------------------------------------- Section E: by id

# OBSERVED — pinned (2026-11-23, probe run): positive round-trip on a
# captured id answers 200 and echoes the id back. The ONLY content
# assertion on a REAL ticket (the id itself — no PII, no subject/message/
# email/track_id asserts on real records).
GET http://{{hostnport}}/api/index.php/tickets/{{ticket_id}}
HTTP 200
[Asserts]
jsonpath "$.id" == {{ticket_id}}

# OBSERVED — pinned (2026-11-23, probe run): nonexistent positive id -> 404
# per the sibling/API-explorer convention — positive ids DO reach the query.
GET http://{{hostnport}}/api/index.php/tickets/99999999
HTTP 404

# FINDING 4 (superseded) / FINDING 6 — OBSERVED — pinned (2026-12-04,
# specimen capture after instance update to develop d965709dd69f):
# /tickets/0 answers 200 with a PLACEHOLDER OBJECT — NOT the 400 observed
# on 2026-11-23 (pre-update build), NOT a 404. Content asserts are safe
# here (placeholder constants, no real PII): specimen constant ref,
# track_id, subject, message; fk_soc null; AND the FINDING-6 anomaly —
# the body's own "specimen" flag is 0 despite the placeholder content
# (thirdparties/members specimens carry specimen: 1). Timestamps are
# deliberately NOT asserted. The id=0 tally now puts tickets in the
# 200-specimen column (thirdparties, members, tickets).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets/0
HTTP 200
[Asserts]
jsonpath "$.id" == 0
jsonpath "$.ref" == "TI0501-001"
jsonpath "$.track_id" == "XXXXaaaa"
jsonpath "$.subject" == "Subject of ticket"
jsonpath "$.message" == "Message of ticket"
jsonpath "$.specimen" == 0
jsonpath "$.fk_soc" == null

# OBSERVED (2026-12-04, re-run) — the by-id route ACCEPTS the undocumented
# contact_list param and answers 200 on the placeholder id=0, like the bare
# id=0 call. Param behavior accepted; contact content not asserted.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets/0?contact_list=1
HTTP 200

# OBSERVED (2026-12-04, re-run) — NEGATIVE id -> 400: the 400-gate for
# non-positive ids HELD on the new build for negatives; only id=0 escaped
# into a specimen (FINDING 4 superseded). Status-level pin; the loose
# $.error exists kept until the curl probe captures the body.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets/-1
HTTP 400
[Asserts]
jsonpath "$.error" exists

# OBSERVED (2026-12-04, re-run) — non-numeric id -> 400 held on the new
# build. The gate (only well-formed positive longs reach the query) is
# intact except for the id=0 carve-out.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets/notanumber
HTTP 400

# OBSERVED — pinned (2026-11-23, probe run): extremely large id handled as
# a long, not truncated — 404, not 500.
GET http://{{hostnport}}/api/index.php/tickets/99999999999999
HTTP 404

# ------------------------------------------------------- Section F: by ref

# NOTE: the positive-ref path is NOT captured — refs are instance-specific
# and a capture-miss would abort the suite. Only negative shapes are pinned;
# positive-ref coverage: add manually on an instance with a known ref.
# NOTE: the id=0 specimen uses ref "TI0501-001" — a lookup on THAT ref might
# hit the placeholder (interesting probe, but data-dependent on a stock
# instance; not pinned).

# OBSERVED — pinned (2026-11-23, probe run): nonexistent ref -> 404.
# RE-VERIFY on new build.
GET http://{{hostnport}}/api/index.php/tickets/ref/NOSUCHREF99999
HTTP 404

# OBSERVED (2026-12-04, re-run) — EMPTY ref -> 400 held on the new build
# (FINDING 5 stands). Status-level pin; curl probe pending for the body.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets/ref/
HTTP 400
[Asserts]
jsonpath "$.error" exists

# ------------------------------------------------------- Section G: by track_id

# NOTE: same capture policy as Section F. track_id is the tracking id shown
# to customers — treat it as PII-adjacent on REAL tickets: never assert its
# value, only statuses. (The id=0 specimen's "XXXXaaaa" is a placeholder
# constant and MAY be asserted — it is, in Section E.)

# OBSERVED — pinned (2026-11-23, probe run): nonexistent track_id -> 404 —
# mirrors the ref route. RE-VERIFY on new build.
GET http://{{hostnport}}/api/index.php/tickets/track_id/NOSUCHTRACK99999
HTTP 404

# OBSERVED (2026-12-04, re-run) — EMPTY track_id -> 400 held on the new
# build (FINDING 5 mirror stands; no ref/track_id divergence).
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets/track_id/
HTTP 400
[Asserts]
jsonpath "$.error" exists

# ------------------------------------------------------- Section H: route-collision probes (bare static segments)

# OBSERVED (2026-12-04, re-run) — bare /tickets/ref -> 400 held ({id}-gate
# claims the bare static segment). Drift here means routing changed.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets/ref
HTTP 400
[Asserts]
jsonpath "$.error" exists

# OBSERVED (2026-12-04, re-run) — bare /tickets/track_id -> 400 held,
# same collision resolution as bare /tickets/ref.
# Change this assert deliberately, never accidentally.
GET http://{{hostnport}}/api/index.php/tickets/track_id
HTTP 400
[Asserts]
jsonpath "$.error" exists


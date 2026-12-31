Fixtures
--------

SOAP documents used by CheckVatGrTest, and where each one comes from.

| File | Origin | Licence | SHA-256 |
|------|--------|---------|---------|
| rgwspublic-response-success.xml | https://github.com/marios88/php-gsis/blob/0.3.1/tests/Fixtures/responses/rgwspublic-success.xml | MIT, Copyright (c) 2019 Marios Kaintatzis, https://github.com/marios88/php-gsis/blob/0.3.1/LICENSE | 8ed23f3b50153aaaceceed7f593919e9b01caa25b77460b2d3363db65199b36c |
| rgwspublic-response-error.xml | www1.gsis.gr, captured 2026-12-01 with a probe username and AFM 090000045 | not applicable, produced by the service | 71a19cb8c07d6f1f506d901c05204336c1a42c822ef451a865e57e5339b649bd |
| rgwspublic.wsdl | https://www1.gsis.gr/webtax2/wsgsis/RgWsPublic/RgWsPublicPort?WSDL, fetched 2026-12-01 | not applicable, produced by the service | cc3794a3f64a4391dd8c13bd49cd8f902381b75468091d40c5209d7aa16065d6 |

Details
-------

rgwspublic-response-success.xml
  Copied from tag 0.3.1 (commit f3e8c10a58087b3ea436a4f33593d2347876ae9b, 2026-10-26) on 2026-12-01.
  The tag is used in the links because it is readable; it resolves to that commit, so the file cannot
  change under the reference.
  A successful rgWsPublicAfmMethod reply for AFM 222222222, with the registered name, the
  firm-activity list, pCallSeqId_out and pErrorRec_out nil. The SHA-256 above is the digest of
  the file as it is here; compare it with the upstream raw file to confirm nothing was altered.

rgwspublic-response-error.xml
  errorCode RG_WS_PUBLIC_TOKEN_USERNAME_NOT_AUTHENTICATED. The service authenticates before it
  reads the payload, so this is what an unauthenticated caller receives whatever AFM is sent.

rgwspublic.wsdl
  The only change from the URL above is the soap:address location, replaced with __ENDPOINT__.
  Every other byte is the service's.
  checkVatGr.php now calls in non-WSDL mode, so nothing fetches this at run time. It is kept as the
  reference for the namespaces and elementFormDefault the tests assert: WS_NAMESPACE and the
  qualified afmCalledBy/afmCalledFor elements in CheckVatGrTest come from here.

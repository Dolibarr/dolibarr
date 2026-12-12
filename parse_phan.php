<?php
/* Temporary script of the temporary branch tmp-phan-scan-20261212b (to be deleted with the branch).
 * Converts the Phan JSON output into an ordered flat list, like the table of
 * the Technical debt section of https://cti.dolibarr.org/
 */
$issues = json_decode((string) file_get_contents(__DIR__.'/phan_out.json'), true);
if (!is_array($issues)) {
	file_put_contents(__DIR__.'/phan_scan_result.txt', "ERROR: phan_out.json is not a valid JSON array
");
	exit(0);
}
$out = "TOTAL ISSUES: ".count($issues)."
";
$i = 0;
foreach ($issues as $iss) {
	if (empty($iss['location']) || ($iss['location']['path'] ?? '') === 'internal') {
		continue;
	}
	$i++;
	$desc = preg_replace('/\s+/', ' ', (string) ($iss['description'] ?? ''));
	$out .= $i."|".($iss['location']['path'] ?? '')."|".($iss['location']['lines']['begin'] ?? 0)."|".($iss['check_name'] ?? '')."|".$desc."
";
	if ($i >= 60) {
		break;
	}
}
file_put_contents(__DIR__.'/phan_scan_result.txt', $out);

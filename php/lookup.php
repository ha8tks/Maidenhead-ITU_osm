<?php
declare(strict_types=1);
// Demo / JSON service: Maidenhead locator -> ITU zone, from data/itu_osm.bin (no database).
//   form page:  php/lookup.php            JSON:  php/lookup.php?loc=JN97MM&format=json   (several: space / comma)
require __DIR__ . '/ItuOsmLookup.php';
$names = [];
$q = new ItuOsm\ItuOsmLookup(__DIR__ . '/../data/itu_osm.bin');
$in = isset($_REQUEST['loc']) ? (string) $_REQUEST['loc'] : '';
$locs = array_slice(array_values(array_filter(preg_split('/[\s,;]+/', strtoupper(trim($in))) ?: [])), 0, 500);
$res = [];
foreach ($locs as $l) {
    $ok = ItuOsm\ItuOsmLookup::cellRange($l) !== null;
    $res[] = ['locator' => $l, 'valid' => $ok, 'codes' => $ok ? $q->lookup($l) : []];
}
if (($_REQUEST['format'] ?? '') === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    echo json_encode(count($res) === 1 ? $res[0] : $res, JSON_UNESCAPED_UNICODE);
    exit;
}
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?><!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Maidenhead locator → ITU zone</title>
<style>body{font-family:system-ui,sans-serif;margin:24px;max-width:760px}textarea{width:100%;font:16px monospace}
table{border-collapse:collapse;margin-top:16px;width:100%}th,td{border-bottom:1px solid #ddd;padding:5px 8px;text-align:left}
th{background:#f4f4f4}.none{color:#1f6fb2}.bad{color:#b00}.multi{color:#a60;font-size:13px}</style></head>
<body>
<h2>Maidenhead locator → ITU zone</h2>
<form method="get"><textarea name="loc" rows="3" placeholder="e.g. JN, JN97 or JN97MM" autofocus><?= h($in) ?></textarea><br>
<button type="submit">Look up</button></form>
<?php if ($res): ?><table><tr><th>Locator</th><th>ITU zone</th></tr>
<?php foreach ($res as $r): ?><tr><td><code><?= h($r['locator']) ?></code></td>
<?php if (!$r['valid']): ?><td class="bad">invalid locator (2, 4 or 6 characters, e.g. JN, JN97, JN97MM)</td>
<?php elseif (!$r['codes']): ?><td class="none">no zone</td>
<?php else: ?><td><?= implode('<br>', array_map(function ($c) use ($names) { return h((string) $c); }, $r['codes'])) ?>
<?php if (count($r['codes']) > 1): ?><div class="multi">border cell</div><?php endif; ?></td><?php endif; ?></tr>
<?php endforeach; ?></table><?php endif; ?>
<p style="color:#666;font-size:13px">Data © OpenStreetMap contributors, ODbL 1.0. JSON: <code>?loc=JN97MM&amp;format=json</code></p>
</body></html>

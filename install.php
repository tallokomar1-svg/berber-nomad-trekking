<?php
header('Content-Type: text/plain; charset=utf-8');
$dir = __DIR__ . '/assets';
$ok = 0; $fail = [];
foreach (glob($dir . '/*.b64') as $f) {
    $target = substr($f, 0, -4);
    $data = base64_decode(file_get_contents($f), true);
    if ($data === false || file_put_contents($target, $data) === false) { $fail[] = basename($target); continue; }
    unlink($f); $ok++;
}
echo "decoded=$ok failed=" . count($fail) . "\n";
foreach ($fail as $x) echo "FAIL $x\n";
if (!$fail && $ok > 0) { @unlink(__FILE__); echo "installer removed\n"; }

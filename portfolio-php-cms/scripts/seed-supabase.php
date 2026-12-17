<?php
declare(strict_types=1);
$root = dirname(__DIR__);
foreach (file($root . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
    [$name, $value] = explode('=', $line, 2);
    $name = trim($name); $value = trim(trim($value), "\"'");
    if (getenv($name) === false) putenv($name . '=' . $value);
}
$url = rtrim((string)getenv('SUPABASE_URL'), '/');
$key = (string)getenv('SUPABASE_SERVICE_ROLE_KEY');
if ($url === '' || $key === '') { fwrite(STDERR, "Set SUPABASE_URL and SUPABASE_SERVICE_ROLE_KEY in .env first.\n"); exit(1); }
$content = json_decode((string)file_get_contents($root . '/data/content.example.json'), true);
if (!is_array($content)) { fwrite(STDERR, "Could not read starter content.\n"); exit(1); }
$ch = curl_init($url . '/rest/v1/portfolio_content?on_conflict=id');
curl_setopt_array($ch, [CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['apikey: '.$key,'Authorization: Bearer '.$key,'Content-Type: application/json','Prefer: resolution=merge-duplicates,return=minimal'],CURLOPT_POSTFIELDS=>json_encode(['id'=>'main','content'=>$content],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),CURLOPT_TIMEOUT=>20]);
$body = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
if ($body === false || $status < 200 || $status >= 300) { fwrite(STDERR, 'Supabase seed failed (' . $status . '). Check the project URL, key, table, and network connection.' . "\n"); exit(1); }
fwrite(STDOUT, "Portfolio starter content saved to Supabase.\n");

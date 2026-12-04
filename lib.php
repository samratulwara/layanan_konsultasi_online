<?php
$C = require __DIR__ . '/config.php';
$C += ['telegram_token' => '', 'telegram_chat_id' => '', 'ntfy_topic' => '', 'ntfy_server' => 'https://ntfy.sh'];
const ID_RE = '/^[a-f0-9]{16}$/';
@mkdir(__DIR__ . '/data', 0775, true);

function out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function body() { return json_decode(file_get_contents('php://input'), true) ?: []; }
function clean($s, $max) { return mb_substr(trim((string)$s), 0, $max); }
function kode($id) { return strtoupper(substr($id, 0, 5)); }
function now() { return gmdate('Y-m-d\TH:i:s\Z'); }

function db_read() {
    $raw = @file_get_contents(__DIR__ . '/data/data.json');
    return json_decode($raw ?: '{}', true) ?: [];
}
function db_update(callable $fn) {
    $f = fopen(__DIR__ . '/data/data.json', 'c+');
    flock($f, LOCK_EX);
    $d = json_decode(stream_get_contents($f) ?: '{}', true) ?: [];
    $res = $fn($d);
    ftruncate($f, 0); rewind($f);
    fwrite($f, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    fflush($f); flock($f, LOCK_UN); fclose($f);
    return $res;
}

function catat($pesan) {
    file_put_contents(__DIR__ . '/data/notifikasi.log', date('c') . ' ' . $pesan . "\n", FILE_APPEND);
}

function kirim_telegram($text) {
    global $C;
    if (!$C['telegram_token'] || !$C['telegram_chat_id']) return;
    $ch = curl_init('https://api.telegram.org/bot' . $C['telegram_token'] . '/sendMessage');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['chat_id' => $C['telegram_chat_id'], 'text' => $text, 'disable_web_page_preview' => true]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
    ]);
    $r = curl_exec($ch);
    if ($r === false) catat('GAGAL Telegram: ' . curl_error($ch));
    curl_close($ch);
}

function kirim_ntfy($judul, $pesan, $link = '') {
    global $C;
    if (empty($C['ntfy_topic'])) return;
    $server = rtrim($C['ntfy_server'] ?? 'https://ntfy.sh', '/');
    $header = ['Title: ' . $judul, 'Priority: high', 'Tags: bell'];
    if ($link !== '') $header[] = 'Click: ' . $link;
    $ch = curl_init($server . '/' . rawurlencode($C['ntfy_topic']));
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $pesan,
        CURLOPT_HTTPHEADER => $header,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
    ]);
    $r = curl_exec($ch);
    $kode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($r === false) catat('GAGAL ntfy: ' . curl_error($ch));
    elseif ($kode >= 400) catat('GAGAL ntfy: HTTP ' . $kode);
    curl_close($ch);
}

function notify($text) {
    global $C;
    $telegram = $C['telegram_token'] && $C['telegram_chat_id'];
    $ntfy = !empty($C['ntfy_topic']);
    if (!$telegram && !$ntfy) { catat('[nonaktif] ' . $text); return; }
    preg_match('~https?://\S+~', $text, $m);
    $link = $m[0] ?? '';
    kirim_telegram($text);
    kirim_ntfy(strtok($text, "\n"), $text, $link);
}

function require_admin() {
    global $C;
    $u = $_SERVER['PHP_AUTH_USER'] ?? '';
    $p = $_SERVER['PHP_AUTH_PW'] ?? '';
    if ($u === '') {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (stripos($h, 'Basic ') === 0) {
            $d = explode(':', base64_decode(substr($h, 6)), 2);
            $u = $d[0]; $p = $d[1] ?? '';
        }
    }
    if ($C['admin_pass'] !== '' && hash_equals($C['admin_user'], $u) && hash_equals($C['admin_pass'], $p)) return;
    header('WWW-Authenticate: Basic realm="Panel petugas"');
    http_response_code(401);
    exit($C['admin_pass'] === '' ? 'admin_pass di config.php belum diisi.' : 'Login diperlukan');
}

function rate_limit($key, $max, $window) {
    $k = $key . ':' . ($_SERVER['REMOTE_ADDR'] ?? 'x'); $t = time();
    $f = fopen(__DIR__ . '/data/rate.json', 'c+');
    flock($f, LOCK_EX);
    $d = json_decode(stream_get_contents($f) ?: '{}', true) ?: [];
    foreach ($d as $kk => $ts) {
        $d[$kk] = array_values(array_filter($ts, fn($x) => $x > $t - 3600));
        if (!$d[$kk]) unset($d[$kk]);
    }
    $hits = array_values(array_filter($d[$k] ?? [], fn($x) => $x > $t - $window));
    $ok = count($hits) < $max;
    if ($ok) $hits[] = $t;
    $d[$k] = $hits;
    ftruncate($f, 0); rewind($f); fwrite($f, json_encode($d));
    flock($f, LOCK_UN); fclose($f);
    if (!$ok) out(['error' => 'Terlalu banyak permintaan. Coba lagi nanti.'], 429);
}
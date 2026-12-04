<?php
require __DIR__ . '/lib.php';
$r = $_GET['r'] ?? '';
$id = $_GET['id'] ?? '';
$m = $_SERVER['REQUEST_METHOD'];
$validId = preg_match(ID_RE, $id) === 1;
if (strpos($r, 'admin_') === 0) require_admin();
if (in_array($r, ['konsultasi', 'pesan', 'admin_balas', 'admin_selesai']) && $m !== 'POST') out(['error' => 'Metode salah'], 405);

switch ($r) {
case 'konsultasi':
    rate_limit('baru', 5, 900);
    $b = body();
    if (!empty($b['website'])) out(['id' => bin2hex(random_bytes(8))]); // jebakan bot
    if (empty($b['setuju'])) out(['error' => 'Centang persetujuan terlebih dahulu.'], 400);
    $pesan = clean($b['pesan'] ?? '', 2000);
    if (mb_strlen($pesan) < 5) out(['error' => 'Pesan terlalu pendek.'], 400);
    $nama = clean($b['nama'] ?? '', 60) ?: 'Anonim';
    $kat = clean($b['kategori'] ?? '', 80) ?: 'Lainnya';
    $id = bin2hex(random_bytes(8));
    $waktu = now();
    $balasanOtomatis = 'Terima kasih sudah menghubungi kami. Konsultasimu telah diterima dan akan segera ditindaklanjuti oleh petugas.';
    db_update(function (&$d) use ($id, $nama, $kat, $pesan, $waktu, $balasanOtomatis) {
        $d[$id] = [
            'id' => $id,
            'nama' => $nama,
            'kategori' => $kat,
            'status' => 'baru',
            'dibuat' => $waktu,
            'messages' => [
                ['dari' => 'klien', 'teks' => $pesan, 'waktu' => $waktu],
                ['dari' => 'petugas', 'teks' => $balasanOtomatis, 'waktu' => $waktu],
            ],
        ];
    });
    notify('Konsultasi baru #' . kode($id) . "\nBuka panel: " . $C['base_url'] . '/admin.php#' . $id);
    out(['id' => $id]);

case 'tiket':
    $t = $validId ? (db_read()[$id] ?? null) : null;
    if (!$t) out(['error' => 'Tiket tidak ditemukan.'], 404);
    out(['kode' => kode($id), 'status' => $t['status'], 'messages' => $t['messages']]);

case 'pesan':
    rate_limit('balas', 20, 300);
    $teks = clean(body()['teks'] ?? '', 2000);
    $res = db_update(function (&$d) use ($id, $validId, $teks) {
        if (!$validId || !isset($d[$id])) return 'nf';
        if ($d[$id]['status'] === 'selesai') return 'done';
        if ($teks === '') return 'empty';
        $d[$id]['messages'][] = ['dari' => 'klien', 'teks' => $teks, 'waktu' => now()];
        $d[$id]['status'] = 'baru';
        return 'ok';
    });
    if ($res === 'nf') out(['error' => 'Tiket tidak ditemukan.'], 404);
    if ($res === 'done') out(['error' => 'Tiket sudah selesai.'], 400);
    if ($res === 'empty') out(['error' => 'Pesan kosong.'], 400);
    notify('Balasan baru di tiket #' . kode($id) . "\nBuka panel: " . $C['base_url'] . '/admin.php#' . $id);
    out(['ok' => true]);

case 'admin_list':
    $list = array_values(db_read());
    usort($list, fn($a, $b) => strcmp($b['dibuat'], $a['dibuat']));
    out(array_map(fn($t) => ['id' => $t['id'], 'kode' => kode($t['id']), 'nama' => $t['nama'], 'kategori' => $t['kategori'],
        'status' => $t['status'], 'dibuat' => $t['dibuat'],
        'cuplikan' => mb_substr(end($t['messages'])['teks'], 0, 60)], $list));

case 'admin_detail':
    $t = $validId ? (db_read()[$id] ?? null) : null;
    if (!$t) out(['error' => 'Tiket tidak ditemukan.'], 404);
    $t['kode'] = kode($id);
    out($t);

case 'admin_balas':
    $teks = clean(body()['teks'] ?? '', 2000);
    $res = db_update(function (&$d) use ($id, $validId, $teks) {
        if (!$validId || !isset($d[$id])) return 'nf';
        if ($teks === '') return 'empty';
        $d[$id]['messages'][] = ['dari' => 'petugas', 'teks' => $teks, 'waktu' => now()];
        $d[$id]['status'] = 'dibalas';
        return 'ok';
    });
    if ($res === 'nf') out(['error' => 'Tiket tidak ditemukan.'], 404);
    if ($res === 'empty') out(['error' => 'Balasan kosong.'], 400);
    out(['ok' => true]);

case 'admin_selesai':
    $res = db_update(function (&$d) use ($id, $validId) {
        if (!$validId || !isset($d[$id])) return 'nf';
        $d[$id]['status'] = 'selesai';
        return 'ok';
    });
    if ($res === 'nf') out(['error' => 'Tiket tidak ditemukan.'], 404);
    out(['ok' => true]);

default:
    out(['error' => 'Tidak dikenal'], 404);
}
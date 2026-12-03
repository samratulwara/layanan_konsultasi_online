<?php require __DIR__ . '/lib.php'; require_admin(); ?>
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Panel petugas</title><link rel="stylesheet" href="style.css"></head>
<body><main style="max-width:960px">
<h1>Daftar konsultasi</h1>
<p class="muted">Khusus petugas. Jangan bagikan link atau password panel ini.</p>
<div class="adm">
  <div id="list"></div>
  <div id="detail"><p class="muted">Pilih konsultasi di daftar.</p></div>
</div>
</main>
<script>
const $ = (s) => document.querySelector(s);
const label = { baru: 'Belum dibalas', dibalas: 'Sudah dibalas', selesai: 'Selesai' };
const fmt = (s) => new Date(s).toLocaleString('id-ID', { dateStyle: 'short', timeStyle: 'short' });
const api = (r, id, o) => fetch('api.php?r=' + r + (id ? '&id=' + encodeURIComponent(id) : ''), o);
const post = (r, id, body) => api(r, id, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) });
let current = location.hash.slice(1);

async function loadList() {
  const list = await (await api('admin_list')).json();
  $('#list').replaceChildren(...list.map((t) => {
    const d = document.createElement('div');
    d.className = 'item' + (t.id === current ? ' on' : '');
    const a = document.createElement('b'); a.textContent = '#' + t.kode + ' · ' + label[t.status];
    const b = document.createElement('small'); b.textContent = t.kategori + ' · ' + fmt(t.dibuat);
    const c = document.createElement('small'); c.textContent = t.cuplikan;
    d.append(a, b, c);
    d.onclick = () => { current = t.id; location.hash = t.id; loadList(); loadDetail(); };
    return d;
  }));
}

async function loadDetail() {
  if (!current) return;
  const r = await api('admin_detail', current);
  if (!r.ok) { $('#detail').textContent = 'Tiket tidak ditemukan.'; return; }
  const t = await r.json();
  const box = $('#detail'); box.replaceChildren();
  const h = document.createElement('div'); h.className = 'head';
  const title = document.createElement('b'); title.textContent = '#' + t.kode + ' · ' + t.nama + ' · ' + t.kategori;
  const done = document.createElement('button'); done.className = 'ghost'; done.textContent = 'Tandai selesai';
  done.onclick = async () => { await post('admin_selesai', t.id); refresh(); };
  h.append(title, done);
  box.append(h, ...t.messages.map((m) => {
    const d = document.createElement('div'); d.className = 'bub ' + m.dari; d.textContent = m.teks; return d;
  }));
  const f = document.createElement('form'); f.className = 'send';
  const i = document.createElement('input'); i.placeholder = 'Tulis balasan'; i.required = true; i.maxLength = 2000;
  const s = document.createElement('button'); s.textContent = 'Balas';
  f.append(i, s);
  f.onsubmit = async (e) => { e.preventDefault(); await post('admin_balas', t.id, { teks: i.value }); refresh(); };
  box.append(f);
}

function refresh() { loadList(); loadDetail(); }
window.onhashchange = () => { current = location.hash.slice(1); refresh(); };
refresh();
setInterval(loadList, 15000);
</script></body></html>

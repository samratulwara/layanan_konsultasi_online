<?php require __DIR__ . '/lib.php'; require_admin(); ?>
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Panel petugas</title><link rel="stylesheet" href="style.css">
<style>
.send textarea{margin:0;flex:1}
.bar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:0 0 16px}
.bar button{font-size:14px;padding:8px 14px}
.hitung{font-size:14px;padding:2px 10px;border-radius:6px;background:var(--ac2)}
.hitung.ada{background:var(--warn)}
#toast{position:sticky;top:8px;z-index:5;display:none;align-items:center;justify-content:space-between;gap:12px;padding:12px 14px;margin-bottom:14px;border-radius:10px;background:var(--ac);color:var(--bg);font-weight:500}
#toast.on{display:flex}
#toast button{background:transparent;color:inherit;border:1px solid currentColor;padding:4px 12px;margin-left:6px}
</style></head>
<body><main style="max-width:960px">
<h1>Daftar konsultasi</h1>
<p class="muted">Khusus petugas. Jangan bagikan link atau password panel ini.</p>

<div id="toast" role="status" aria-live="polite"><span id="toastTeks"></span><span><button id="toastBuka" type="button">Buka</button><button id="toastTutup" type="button">Tutup</button></span></div>
<div class="bar">
  <button type="button" class="ghost" id="notif" aria-pressed="false">Aktifkan bunyi dan pemberitahuan</button>
  <span class="hitung" id="hitung">Belum dibalas: 0</span>
</div>
<p class="muted" style="font-size:14px;margin:-6px 0 16px">Biarkan halaman ini terbuka agar petugas diberi tahu saat ada konsultasi baru.</p>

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
const judul = document.title;

// ---------- pemberitahuan petugas ----------
const baca = () => { try { return localStorage.getItem('adminNotif') === '1'; } catch { return false; } };
const simpan = (v) => { try { localStorage.setItem('adminNotif', v); } catch {} };
let aktif = baca();
let dikenal = null;      // kumpulan id tiket "belum dibalas" yang sudah diketahui
let jumlahBaru = 0;
let idPertama = '';
let kedip = null;

let audioCtx = null;
function siapkanAudio() {
  try {
    audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
    if (audioCtx.state === 'suspended') audioCtx.resume();
  } catch {}
}
function ting(mulai) {
  const o = audioCtx.createOscillator(), g = audioCtx.createGain(), t = audioCtx.currentTime + mulai;
  o.type = 'sine'; o.frequency.value = 880;
  g.gain.setValueAtTime(0.0001, t);
  g.gain.exponentialRampToValueAtTime(0.3, t + 0.02);
  g.gain.exponentialRampToValueAtTime(0.0001, t + 0.45);
  o.connect(g); g.connect(audioCtx.destination);
  o.start(t); o.stop(t + 0.5);
}
function bunyi() {
  if (!aktif) return;
  try { siapkanAudio(); ting(0); ting(0.6); } catch {}
}
document.addEventListener('click', () => { if (aktif) siapkanAudio(); }, { once: true });

function perbaruiJudul() {
  $('#hitung').textContent = 'Belum dibalas: ' + jumlahBaru;
  $('#hitung').classList.toggle('ada', jumlahBaru > 0);
  if (!kedip) document.title = jumlahBaru > 0 ? '(' + jumlahBaru + ') ' + judul : judul;
}
function mulaiKedip() {
  if (kedip) return;
  let on = false;
  kedip = setInterval(() => {
    document.title = on ? ((jumlahBaru > 0 ? '(' + jumlahBaru + ') ' : '') + judul) : 'Konsultasi baru!';
    on = !on;
  }, 1000);
}
function stopKedip() {
  if (kedip) { clearInterval(kedip); kedip = null; }
  perbaruiJudul();
}
window.addEventListener('focus', stopKedip);
document.addEventListener('visibilitychange', () => { if (!document.hidden) stopKedip(); });

function beriTahu(baru) {
  const kodeKode = baru.map((t) => '#' + t.kode).join(', ');
  idPertama = baru[0].id;
  $('#toastTeks').textContent = baru.length + ' konsultasi baru: ' + kodeKode;
  $('#toast').classList.add('on');
  if (document.hidden || !document.hasFocus()) mulaiKedip();
  bunyi();
  if (aktif && 'Notification' in window && Notification.permission === 'granted') {
    try {
      const n = new Notification('Konsultasi baru', { body: baru.length + ' konsultasi baru: ' + kodeKode });
      n.onclick = () => { window.focus(); n.close(); };
    } catch {}
  }
}
$('#toastTutup').onclick = () => $('#toast').classList.remove('on');
$('#toastBuka').onclick = () => {
  if (idPertama) { current = idPertama; location.hash = idPertama; refresh(); }
  $('#toast').classList.remove('on');
};

function perbaruiTombol() {
  $('#notif').textContent = aktif ? 'Bunyi dan pemberitahuan aktif' : 'Aktifkan bunyi dan pemberitahuan';
  $('#notif').setAttribute('aria-pressed', String(aktif));
}
$('#notif').onclick = async () => {
  if (aktif) { aktif = false; simpan('0'); perbaruiTombol(); return; }
  aktif = true; simpan('1'); siapkanAudio();
  if ('Notification' in window && Notification.permission === 'default') {
    try { await Notification.requestPermission(); } catch {}
  }
  perbaruiTombol(); bunyi();
};

// ---------- daftar dan detail ----------
async function loadList() {
  const r = await api('admin_list');
  if (!r.ok) return;
  const list = await r.json();

  const baru = list.filter((t) => t.status === 'baru');
  if (dikenal !== null) {
    const fresh = baru.filter((t) => !dikenal.has(t.id));
    if (fresh.length) beriTahu(fresh);
  }
  dikenal = new Set(baru.map((t) => t.id));
  jumlahBaru = baru.length;
  perbaruiJudul();

  $('#list').replaceChildren(...list.map((t) => {
    const d = document.createElement('div');
    d.className = 'item' + (t.id === current ? ' on' : '');
    const a = document.createElement('b'); a.textContent = '#' + t.kode + ' · ' + label[t.status];
    const b = document.createElement('small'); b.textContent = t.kategori + ' · ' + fmt(t.dibuat);
    const c = document.createElement('small'); c.textContent = t.cuplikan;
    d.append(a, b, c);
    d.onclick = () => { current = t.id; location.hash = t.id; refresh(); };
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
  const i = document.createElement('textarea'); i.rows = 4; i.placeholder = 'Tulis balasan'; i.required = true; i.maxLength = 2000;
  const s = document.createElement('button'); s.textContent = 'Balas';
  f.append(i, s);
  f.onsubmit = async (e) => { e.preventDefault(); await post('admin_balas', t.id, { teks: i.value }); refresh(); };
  box.append(f);
}

function refresh() { loadList(); loadDetail(); }
window.onhashchange = () => { current = location.hash.slice(1); refresh(); };
perbaruiTombol();
refresh();
setInterval(loadList, 10000);
</script></body></html>
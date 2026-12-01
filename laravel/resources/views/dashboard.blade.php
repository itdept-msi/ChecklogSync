<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Checklog Sync Manager</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f5f7fb;color:#172033;font:14px Segoe UI,Arial,sans-serif}
        main{max-width:1120px;margin:40px auto;padding:0 22px}header,.head{display:flex;justify-content:space-between;align-items:center;gap:16px}
        h1{font-size:28px;margin:4px 0}h2{font-size:18px;margin:0 0 12px}.muted{color:#64748b}
        .eyebrow{font-size:11px;letter-spacing:.12em;font-weight:700;color:#64748b}
        .grid{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin:24px 0}
        .panel{background:white;border:1px solid #e5eaf2;border-radius:14px;padding:22px;box-shadow:0 3px 14px #0f172a08}
        .badge{background:#e2e8f0;border-radius:99px;padding:8px 12px;font-size:12px;font-weight:700}
        button{border:0;border-radius:9px;padding:11px 16px;background:#2563eb;color:white;font-weight:700;cursor:pointer}
        button:disabled{background:#94a3b8;cursor:not-allowed}.table-wrap{overflow:auto}
        table{width:100%;border-collapse:collapse;font-size:13px}th,td{text-align:left;padding:12px 10px;border-bottom:1px solid #edf0f5;vertical-align:top}
        th{color:#64748b}footer{padding:22px 0;color:#94a3b8;font-size:12px}
        @media(max-width:700px){.grid{grid-template-columns:1fr}header{align-items:flex-start;flex-direction:column}}
    </style>
</head>
<body>
<main>
    <header>
        <div><p class="eyebrow">LOCAL APPLICATION</p><h1>Checklog Sync Manager</h1><p class="muted">Pemantauan sinkronisasi WDMS ke SecurityApp</p></div>
        <span class="badge" id="status">Memeriksa...</span>
    </header>
    <section class="grid">
        <article class="panel"><h2>Status konfigurasi</h2><p id="statusText" class="muted">Memuat...</p><ul id="issues"></ul></article>
        <article class="panel"><h2>Sinkronisasi manual</h2><p class="muted">Mesin sinkronisasi akan diaktifkan setelah script lama diintegrasikan.</p><button id="sync" disabled>Jalankan Sinkronisasi</button><p id="message" class="muted"></p></article>
    </section>
    <section class="panel">
        <div class="head"><div><h2>Riwayat sinkronisasi</h2><p class="muted">50 proses terakhir</p></div><button id="refresh">Muat ulang</button></div>
        <div class="table-wrap"><table><thead><tr><th>Mulai</th><th>Status</th><th>Ditemukan</th><th>Terkirim</th><th>Gagal</th><th>Keterangan</th></tr></thead><tbody id="rows"></tbody></table></div>
    </section>
    <footer>Checklog Sync Manager · Laravel</footer>
</main>
<script>
async function refresh(){
 const [s,l]=await Promise.all([fetch('/api/status').then(r=>r.json()),fetch('/api/logs').then(r=>r.json())]);
 document.getElementById('status').textContent=s.ready?'Konfigurasi siap':'Belum dikonfigurasi';
 document.getElementById('statusText').textContent=s.ready?'Konfigurasi dasar tersedia.':'Lengkapi konfigurasi berikut.';
 const ul=document.getElementById('issues');ul.replaceChildren();
 (s.configuration_issues||[]).forEach(x=>{const li=document.createElement('li');li.textContent=x;ul.append(li)});
 const body=document.getElementById('rows');body.replaceChildren();
 if(!l.items.length){const tr=document.createElement('tr'),td=document.createElement('td');td.colSpan=6;td.textContent='Belum ada riwayat.';tr.append(td);body.append(tr)}
 l.items.forEach(x=>{const tr=document.createElement('tr');[x.started_at,x.status,x.found,x.sent,x.failed,x.message||''].forEach(v=>{const td=document.createElement('td');td.textContent=v??'';tr.append(td)});body.append(tr)});
}
document.getElementById('refresh').addEventListener('click',refresh);
document.getElementById('sync').addEventListener('click',async()=>{const r=await fetch('/api/sync',{method:'POST'});const d=await r.json();document.getElementById('message').textContent=d.message||d.detail||'Selesai';refresh()});
refresh();
</script>
</body>
</html>

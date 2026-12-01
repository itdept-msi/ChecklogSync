<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Checklog Sync Manager</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f5f7fb;color:#172033;font:14px Segoe UI,Arial,sans-serif}
        main{max-width:1120px;margin:40px auto;padding:0 22px}header,.head{display:flex;justify-content:space-between;align-items:center;gap:16px}
        h1{font-size:28px;margin:4px 0}h2{font-size:18px;margin:0 0 8px}.muted{color:#64748b}
        .eyebrow{font-size:11px;letter-spacing:.12em;font-weight:700;color:#64748b}
        .grid{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin:24px 0}
        .panel{background:white;border:1px solid #e5eaf2;border-radius:14px;padding:22px;box-shadow:0 3px 14px #0f172a08;margin-bottom:18px}
        .badge{background:#e2e8f0;border-radius:99px;padding:8px 12px;font-size:12px;font-weight:700}
        button{border:0;border-radius:9px;padding:11px 16px;background:#2563eb;color:white;font-weight:700;cursor:pointer}
        button.secondary{background:#e2e8f0;color:#172033}button:disabled{background:#94a3b8;cursor:not-allowed}
        .table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;font-size:13px}
        th,td{text-align:left;padding:12px 10px;border-bottom:1px solid #edf0f5;vertical-align:middle}th{color:#64748b;font-weight:700}
        footer{padding:22px 0;color:#94a3b8;font-size:12px}
        label{display:block;font-weight:600;margin-bottom:7px}
        input[type=time],input[type=text]{width:100%;min-width:130px;padding:11px;border:1px solid #cbd5e1;border-radius:9px;font:inherit;background:white}
        .toggle{display:flex;align-items:center;gap:10px;margin:14px 0 18px}.toggle input{width:18px;height:18px}
        .actions{display:flex;gap:10px;align-items:center;margin-top:18px;flex-wrap:wrap}
        .notice{padding:12px 14px;background:#eff6ff;border-radius:9px;color:#1e40af;margin-top:14px}
        #saveMessage{min-height:20px}.next-times{display:flex;gap:10px;flex-wrap:wrap;margin-top:12px}
        .time-chip{background:#f1f5f9;border-radius:8px;padding:10px 14px;font-weight:600}
        .time-chip strong{font-size:16px;display:block;margin-bottom:3px}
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
        <article class="panel"><h2>Sinkronisasi manual</h2><p class="muted">Jalankan proses secara manual setelah integrasi mesin sinkronisasi selesai.</p><button id="sync" disabled>Jalankan Sinkronisasi</button><p id="message" class="muted"></p></article>
    </section>
    <section class="panel">
        <h2>Pengaturan Jadwal Otomatis</h2>
        <p class="muted">Ubah waktu dan keterangan untuk setiap proses sinkronisasi. Zona waktu mengikuti Asia/Jakarta.</p>
        <label class="toggle"><input type="checkbox" id="scheduleEnabled" checked> Aktifkan sinkronisasi otomatis</label>
        <div class="table-wrap">
            <table>
                <thead><tr><th style="width:70px">No.</th><th style="width:220px">Waktu</th><th>Keterangan</th></tr></thead>
                <tbody id="scheduleRows">
                    <tr><td>1</td><td><input type="time" id="time1" value="07:30" required></td><td><input type="text" id="description1" value="Sinkronisasi pertama" maxlength="100" required></td></tr>
                    <tr><td>2</td><td><input type="time" id="time2" value="15:30" required></td><td><input type="text" id="description2" value="Sinkronisasi kedua" maxlength="100" required></td></tr>
                    <tr><td>3</td><td><input type="time" id="time3" value="23:30" required></td><td><input type="text" id="description3" value="Sinkronisasi ketiga" maxlength="100" required></td></tr>
                </tbody>
            </table>
        </div>
        <div class="notice">Ketiga jadwal dijalankan setiap hari sesuai waktu yang tersimpan (WIB). Waktu harus berbeda satu sama lain.</div>
        <div class="actions"><button id="saveSchedule">Simpan Jadwal</button><button class="secondary" id="reloadSchedule">Muat Ulang</button></div>
        <p id="saveMessage" class="muted" role="status"></p>
        <div><strong>Jadwal tersimpan</strong><div class="next-times" id="schedulePreview"></div></div>
    </section>
    <section class="panel">
        <div class="head"><div><h2>Riwayat sinkronisasi</h2><p class="muted">50 proses terakhir</p></div><button id="refresh">Muat ulang</button></div>
        <div class="table-wrap"><table><thead><tr><th>Mulai</th><th>Status</th><th>Ditemukan</th><th>Terkirim</th><th>Gagal</th><th>Keterangan</th></tr></thead><tbody id="rows"></tbody></table></div>
    </section>
    <footer>Checklog Sync Manager · Laravel</footer>
</main>
<script>
const byId = id => document.getElementById(id);
const defaultSchedules = [
 {time:'07:30',description:'Sinkronisasi pertama'},
 {time:'15:30',description:'Sinkronisasi kedua'},
 {time:'23:30',description:'Sinkronisasi ketiga'}
];
function normalizeSchedules(items){
 return (items||defaultSchedules).map((item,index)=>typeof item==='string'
  ? {time:item,description:defaultSchedules[index]?.description||'Sinkronisasi'}
  : {time:item.time||'',description:item.description||''});
}
function showSchedule(items){
 const target=byId('schedulePreview');target.replaceChildren();
 normalizeSchedules(items).forEach(item=>{
  const chip=document.createElement('span');chip.className='time-chip';
  const time=document.createElement('strong');time.textContent=item.time;
  const description=document.createElement('span');description.textContent=item.description;
  chip.append(time,description);target.append(chip);
 });
}
async function loadSchedule(){
 const response=await fetch('/api/settings/schedule');if(!response.ok)throw new Error('Tidak dapat membaca pengaturan jadwal.');
 const data=await response.json();byId('scheduleEnabled').checked=data.enabled;
 normalizeSchedules(data.run_times).forEach((item,index)=>{
  byId('time'+(index+1)).value=item.time;
  byId('description'+(index+1)).value=item.description;
 });
 showSchedule(data.run_times);
}
async function refresh(){
 const [s,l]=await Promise.all([fetch('/api/status').then(r=>r.json()),fetch('/api/logs').then(r=>r.json())]);
 byId('status').textContent=s.ready?'Konfigurasi siap':'Belum dikonfigurasi';
 byId('statusText').textContent=s.ready?'Konfigurasi dasar tersedia.':'Lengkapi konfigurasi berikut.';
 const ul=byId('issues');ul.replaceChildren();
 (s.configuration_issues||[]).forEach(x=>{const li=document.createElement('li');li.textContent=x;ul.append(li)});
 const body=byId('rows');body.replaceChildren();
 if(!l.items.length){const tr=document.createElement('tr'),td=document.createElement('td');td.colSpan=6;td.textContent='Belum ada riwayat.';tr.append(td);body.append(tr)}
 l.items.forEach(x=>{const tr=document.createElement('tr');[x.started_at,x.status,x.found,x.sent,x.failed,x.message||''].forEach(v=>{const td=document.createElement('td');td.textContent=v??'';tr.append(td)});body.append(tr)});
}
byId('saveSchedule').addEventListener('click',async()=>{
 const schedules=[1,2,3].map(index=>({time:byId('time'+index).value,description:byId('description'+index).value.trim()}));
 const message=byId('saveMessage');message.textContent='Menyimpan...';
 try{
  const response=await fetch('/api/settings/schedule',{method:'PUT',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({enabled:byId('scheduleEnabled').checked,run_times:schedules})});
  const data=await response.json();if(!response.ok)throw new Error(data.message||Object.values(data.errors||{}).flat().join(' ')||'Gagal menyimpan pengaturan.');
  message.textContent=data.message;showSchedule(data.run_times);
 }catch(error){message.textContent=error.message;}
});
byId('reloadSchedule').addEventListener('click',()=>loadSchedule().then(()=>byId('saveMessage').textContent='Pengaturan dimuat ulang.').catch(e=>byId('saveMessage').textContent=e.message));
byId('refresh').addEventListener('click',refresh);
byId('sync').addEventListener('click',async()=>{const r=await fetch('/api/sync',{method:'POST'});const d=await r.json();byId('message').textContent=d.message||d.detail||'Selesai';refresh()});
Promise.all([loadSchedule(),refresh()]).catch(error=>byId('saveMessage').textContent=error.message);
</script>
</body>
</html>
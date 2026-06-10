<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
requireLogin();
migraFornitori(getDb());
$csrf = csrfToken();
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= csrfMeta() ?>
<title>Anagrafica Fornitori — SEPA CBI · Connexia</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --green:#FF6B35;--green2:#FF8C61;--green3:#fff8f5;--green-dark:#E55A28;
  --red:#c62828;--amber:#e65100;
  --navy:#004E89;--gray:#f8fafc;--border:#e2e8f0;
  --white:#fff;--shadow:0 2px 12px rgba(0,0,0,.08);
}
html{font-family:'Poppins',sans-serif;background:var(--gray);color:var(--navy);font-size:14px}

/* ── TOPBAR ──────────────────────────────────────────────────────── */
.topbar{background:var(--white);border-bottom:1px solid var(--border);
  display:flex;align-items:center;padding:0 24px;height:60px;gap:20px;
  position:sticky;top:0;z-index:100;box-shadow:0 1px 4px rgba(0,0,0,.06)}
.topbar img{height:36px;width:auto}
.topbar-logo-txt{font-size:18px;font-weight:700;color:var(--green);letter-spacing:.08em;display:none}
.topbar-title{font-size:13px;color:#888;border-left:1px solid var(--border);
  padding-left:16px;margin-left:4px}
.topbar-nav{margin-left:auto;display:flex;align-items:center;gap:8px}
.topbar-nav a{text-decoration:none;font-size:13px;font-weight:600;
  padding:7px 14px;border-radius:5px;color:var(--green);
  border:1px solid transparent;transition:all .15s}
.topbar-nav a:hover{background:var(--green3);border-color:#a5d6a7}
.topbar-nav a.logout{color:#888;border-color:var(--border)}
.topbar-nav a.logout:hover{color:var(--red);border-color:#ef9a9a;background:#ffebee}
.green-bar{height:3px;background:linear-gradient(90deg,var(--green-dark),var(--green2))}

/* ── PAGE ────────────────────────────────────────────────────────── */
.page{max-width:1200px;margin:0 auto;padding:28px 20px 60px}

/* ── PAGE HEADER ─────────────────────────────────────────────────── */
.page-header{display:flex;align-items:center;justify-content:space-between;
  margin-bottom:24px;flex-wrap:wrap;gap:12px}
.page-header h1{font-size:20px;font-weight:700;color:var(--green-dark)}
.page-header p{font-size:12px;color:#888;margin-top:3px}
.btn-actions{display:flex;gap:8px;flex-wrap:wrap}

/* ── BUTTON ──────────────────────────────────────────────────────── */
.btn{padding:9px 18px;border-radius:6px;font-family:inherit;font-size:13px;
  font-weight:600;cursor:pointer;border:none;transition:all .15s;
  display:inline-flex;align-items:center;gap:6px;text-decoration:none}
.btn-primary{background:var(--green);color:var(--white)}
.btn-primary:hover{background:var(--green2)}
.btn-outline{background:var(--white);color:var(--green);border:1px solid var(--green)}
.btn-outline:hover{background:var(--green3)}
.btn-danger{background:var(--red);color:var(--white)}
.btn-danger:hover{background:#b71c1c}
.btn-sm{padding:5px 10px;font-size:12px}

/* ── STATS BAR ───────────────────────────────────────────────────── */
.stats-bar{display:flex;gap:12px;margin-bottom:20px;flex-wrap:wrap}
.stat-pill{background:var(--white);border:1px solid var(--border);border-radius:8px;
  padding:12px 20px;display:flex;align-items:center;gap:12px;flex:1;min-width:140px}
.stat-pill .icon{font-size:22px}
.stat-pill .val{font-size:22px;font-weight:700;color:var(--green-dark);line-height:1}
.stat-pill .lbl{font-size:11px;color:#888;margin-top:2px}

/* ── TOOLBAR ─────────────────────────────────────────────────────── */
.toolbar{background:var(--white);border:1px solid var(--border);border-radius:8px;
  padding:14px 18px;display:flex;align-items:center;gap:12px;
  margin-bottom:16px;flex-wrap:wrap}
.search-wrap{flex:1;min-width:200px;position:relative}
.search-wrap input{width:100%;padding:9px 12px 9px 34px !important;border:1px solid var(--border);
  border-radius:6px;font-family:inherit;font-size:13px;outline:none;transition:border-color .15s}
.search-wrap input:focus{border-color:var(--green)}
.search-icon{position:absolute;left:10px;top:50%;transform:translateY(-50%);
  color:#aaa;font-size:16px;pointer-events:none;line-height:1;user-select:none;margin-right:8px}
.filter-label{font-size:12px;color:#888}

/* ── TABLE ───────────────────────────────────────────────────────── */
.tbl-card{background:var(--white);border:1px solid var(--border);
  border-radius:8px;overflow:hidden;box-shadow:var(--shadow)}
.tbl-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:13px}
thead tr{background:var(--green-dark)}
th{padding:11px 14px;text-align:left;font-size:11px;font-weight:600;
  color:var(--white);letter-spacing:.06em;text-transform:uppercase;
  white-space:nowrap}
tbody tr{border-bottom:1px solid #f0f0f0;transition:background .1s}
tbody tr:last-child{border-bottom:none}
tbody tr:hover{background:#f7fdf7}
td{padding:10px 14px;vertical-align:middle}
td.td-matr{font-family:monospace;font-weight:600;color:var(--green-dark);width:90px}
td.td-iban{font-family:monospace;font-size:12px;color:#555;white-space:nowrap}
td.td-rs{font-weight:600}
td.td-badge{width:80px}
td.td-azioni{width:100px;white-space:nowrap}
.badge{display:inline-block;padding:2px 8px;border-radius:12px;
  font-size:11px;font-weight:600}
.badge-boni{background:#fff3e0;color:#e65100}
.tbl-empty{text-align:center;padding:48px;color:#aaa;font-size:15px}

/* ── PAGINAZIONE ─────────────────────────────────────────────────── */
.pagination{display:flex;align-items:center;justify-content:space-between;
  padding:12px 18px;border-top:1px solid var(--border);font-size:12px;color:#888}
.pagination .pg-btns{display:flex;gap:4px}
.pg-btn{padding:5px 10px;border:1px solid var(--border);border-radius:4px;
  background:var(--white);cursor:pointer;font-size:12px;transition:all .15s}
.pg-btn:hover{border-color:var(--green);color:var(--green)}
.pg-btn.active{background:var(--green);color:var(--white);border-color:var(--green)}
.pg-btn:disabled{opacity:.4;cursor:not-allowed}

/* ── MODAL ───────────────────────────────────────────────────────── */
.modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);
  display:none;align-items:center;justify-content:center;z-index:1000;padding:20px}
.modal-overlay.open{display:flex}
.modal{background:var(--white);border-radius:10px;width:100%;max-width:580px;
  max-height:90vh;display:flex;flex-direction:column;box-shadow:0 8px 40px rgba(0,0,0,.2)}
.modal-head{padding:18px 24px;border-bottom:1px solid var(--border);
  display:flex;align-items:center;justify-content:space-between}
.modal-head h2{font-size:16px;font-weight:700;color:var(--green-dark)}
.modal-close{background:none;border:none;font-size:20px;cursor:pointer;
  color:#aaa;line-height:1;padding:0 4px;transition:color .15s}
.modal-close:hover{color:var(--red)}
.modal-body{padding:24px;overflow-y:auto;flex:1}
.modal-foot{padding:14px 24px;border-top:1px solid var(--border);
  display:flex;justify-content:flex-end;gap:10px}
.green-strip{height:3px;background:linear-gradient(90deg,var(--green-dark),var(--green2));
  border-radius:10px 10px 0 0}

/* ── FORM MODAL ──────────────────────────────────────────────────── */
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.form-grid .full{grid-column:1/-1}
.field{display:flex;flex-direction:column;gap:5px}
label.fl{font-size:11px;font-weight:600;color:#666;text-transform:uppercase;letter-spacing:.06em}
label.fl .req{color:var(--red)}
input[type=text],input[type=email],select,textarea{
  padding:9px 12px;border:1px solid var(--border);border-radius:5px;
  font-family:inherit;font-size:13px;width:100%;outline:none;transition:border-color .15s}
input:focus,select:focus,textarea:focus{border-color:var(--green)}
textarea{min-height:60px;resize:vertical}
.hint-txt{font-size:11px;color:#aaa;font-style:italic}
.field-iban input{font-family:monospace;letter-spacing:.05em}

/* ── ALERT (modale) ──────────────────────────────────────────────── */
.alert{padding:10px 14px;border-radius:6px;font-size:13px;margin-bottom:14px;
  display:none;align-items:flex-start;gap:8px}
.alert.show{display:flex}
.alert-ok  {background:var(--green3);border:1px solid #a5d6a7;color:var(--green-dark)}
.alert-err {background:#ffebee;border:1px solid #ef9a9a;color:var(--red)}
.alert-warn{background:#fff3e0;border:1px solid #ffcc80;color:var(--amber)}

/* ── LOADING ─────────────────────────────────────────────────────── */
.spinner{display:inline-block;width:18px;height:18px;
  border:2px solid rgba(255,255,255,.4);border-top-color:#fff;
  border-radius:50%;animation:spin .7s linear infinite;vertical-align:middle}
@keyframes spin{to{transform:rotate(360deg)}}
.loading-row td{text-align:center;padding:32px;color:#aaa}

/* ── MOBILE ───────────────────────────────────────────────────────── */
@media(max-width:640px){
  .topbar{height:auto;min-height:52px;padding:6px 14px;flex-wrap:wrap;gap:6px}
  .topbar img{height:28px}
  .topbar-title{display:none}
  .topbar-nav a{padding:5px 9px;font-size:11px}
  .page{padding:14px 12px 40px}
  .page-header{flex-direction:column;align-items:flex-start;gap:10px}
  .btn-actions{width:100%;justify-content:flex-end}
  .page-header h1{font-size:17px}
  .stat-pill{min-width:0;flex:1 1 calc(50% - 6px);padding:10px 12px}
  .toolbar{padding:10px 12px;gap:8px}
  .search-wrap{min-width:0;width:100%}
  .pagination{flex-direction:column;align-items:flex-start;gap:8px;padding:10px 14px}
  .form-grid{grid-template-columns:1fr}
  .form-grid .full{grid-column:1}
  .modal-body{padding:16px}
  .modal-foot{padding:12px 16px}
  .tbl-card{overflow:visible;border-radius:0;border-left:none;border-right:none;box-shadow:none}
  .tbl-wrap{overflow:visible;border:none;border-radius:0}
  table#main-table,table#main-table tbody{display:block}
  table#main-table thead{display:none}
  table#main-table tr{
    display:grid;
    grid-template-areas:"rs rs badge" "iban iban azioni" "matr grp grp";
    grid-template-columns:auto 1fr auto;
    gap:5px 10px;border:1px solid var(--border);border-radius:8px;
    margin-bottom:8px;padding:12px;background:var(--white);box-shadow:0 1px 4px rgba(0,0,0,.05)
  }
  table#main-table tr.loading-row{display:block;text-align:center;padding:24px}
  table#main-table td{border-bottom:none;padding:0;display:block;min-width:0}
  table#main-table td.td-rs{grid-area:rs;font-size:14px;font-weight:700;color:var(--navy)}
  table#main-table td.td-iban{grid-area:iban;font-size:11px;white-space:normal;word-break:break-all;color:#555}
  table#main-table td.td-iban::before{content:"IBAN ";font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#aaa}
  table#main-table td.td-matr{grid-area:matr;font-size:11px;width:auto;color:var(--green-dark)}
  table#main-table td.td-matr::before{content:"COD ";font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#aaa}
  table#main-table td.td-badge{grid-area:badge;width:auto;text-align:right}
  table#main-table td.td-azioni{grid-area:azioni;width:auto;display:flex;gap:6px;align-items:center;justify-content:flex-end;white-space:nowrap}
  table#main-table td:nth-child(5){grid-area:grp;font-size:11px;color:#aaa}
  table#main-table td:nth-child(5)::before{content:"📁 "}
  table#main-table td:nth-child(4),table#main-table td:nth-child(7){display:none}
}
</style>
</head>
<body>
<?php
$assetPath = str_contains($_SERVER['SCRIPT_NAME'], '/public/') ? '../' : '';
?>


<div class="green-bar"></div>

<!-- TOPBAR -->
<div class="topbar">
  <img src="<?= $assetPath ?>assets/images/logo_connexia.png"
       alt="Connexia"
       onerror="this.style.display='none';document.getElementById('ltxt').style.display='block'">
  <div id="ltxt" class="topbar-logo-txt">CONNEXIA</div>
  <span class="topbar-title">Anagrafica Fornitori</span>
  <nav class="topbar-nav">
    <a href="index.php">⬅ Genera XML</a>
    <a href="anagrafica.php">👥 Dipendenti</a>
    <?php if (isAdmin()): ?>
    <a href="utenti.php">🔐 Utenti</a>
    <a href="log.php">📜 Log</a>
    <?php endif; ?>
    <a href="cambia_password.php">🔑 Password</a>
    <a href="logout.php" class="logout">Esci</a>
  </nav>
</div>

<div class="page">

  <!-- PAGE HEADER -->
  <div class="page-header">
    <div>
      <h1>🏢 Gestione Fornitori</h1>
      <p>Aggiungi, modifica ed elimina i fornitori · I dati vengono usati per la generazione XML SEPA Bonifici</p>
    </div>
    <div class="btn-actions">
      <button class="btn btn-primary" onclick="openAddModal()">+ Aggiungi Fornitore</button>
    </div>
  </div>

  <!-- STATS -->
  <div class="stats-bar">
    <div class="stat-pill">
      <div class="icon">🏢</div>
      <div><div class="val" id="stat-totale">—</div><div class="lbl">Fornitori</div></div>
    </div>
    <div class="stat-pill">
      <div class="icon">✅</div>
      <div><div class="val" id="stat-boni">—</div><div class="lbl">Tipo BONI</div></div>
    </div>
  </div>

  <!-- TOOLBAR -->
  <div class="toolbar">
    <div class="search-wrap">
      <span class="search-icon">🔍</span>
      <input type="text" id="search-input" placeholder="Cerca per ragione sociale, IBAN, codice…"
             oninput="debouncedSearch()" autocomplete="off">
    </div>
    <select id="gruppo-filter" onchange="caricaTabella(1, document.getElementById('search-input').value.trim())"
            style="padding:9px 12px;border:1px solid var(--border);border-radius:6px;
                   font-family:inherit;font-size:13px;outline:none;transition:border-color .15s;
                   min-width:160px;background:var(--white);color:var(--navy)">
      <option value="">Tutti i gruppi</option>
    </select>
    <span class="filter-label" id="result-count"></span>
  </div>

  <!-- TABLE -->
  <div class="tbl-card">
    <div class="tbl-wrap">
      <table id="main-table">
        <thead>
          <tr>
            <th>Codice</th>
            <th>Ragione Sociale</th>
            <th>IBAN</th>
            <th>BIC</th>
            <th>Gruppo</th>
            <th>Tipo</th>
            <th>Aggiornato</th>
            <th>Azioni</th>
          </tr>
        </thead>
        <tbody id="table-body">
          <tr class="loading-row"><td colspan="8">⏳ Caricamento…</td></tr>
        </tbody>
      </table>
    </div>
    <div class="pagination" id="pagination" style="display:none">
      <span id="pg-info"></span>
      <div class="pg-btns" id="pg-btns"></div>
    </div>
  </div>
</div>

<!-- ══ MODAL: Aggiungi / Modifica ════════════════════════════════ -->
<div class="modal-overlay" id="modal-form">
  <div class="modal">
    <div class="green-strip"></div>
    <div class="modal-head">
      <h2 id="modal-form-title">Aggiungi Fornitore</h2>
      <button class="modal-close" onclick="closeModal('modal-form')">✕</button>
    </div>
    <div class="modal-body">
      <div class="alert alert-err"  id="form-err"></div>
      <div class="alert alert-warn" id="form-warn"></div>

      <div class="form-grid">
        <input type="hidden" id="f-old-iban">

        <div class="field">
          <label class="fl">Codice Fornitore <span class="req">*</span></label>
          <input type="text" id="f-matr" placeholder="es. F001" maxlength="20">
          <span class="hint-txt">Codice univoco identificativo del fornitore</span>
        </div>
        <div class="field">
          <label class="fl">Cod. Prodotto</label>
          <select id="f-cp">
            <option value="BONI" selected>BONI — Bonifici</option>
            <option value="STIP">STIP — Stipendi</option>
          </select>
        </div>

        <div class="field full field-iban">
          <label class="fl">IBAN <span class="req">*</span></label>
          <input type="text" id="f-iban" placeholder="IT60X0000000000000000000000" maxlength="34">
          <span class="hint-txt">Senza spazi — verrà convertito in maiuscolo automaticamente</span>
        </div>

        <div class="field full">
          <label class="fl">Ragione Sociale <span class="req">*</span></label>
          <input type="text" id="f-rs" placeholder="FORNITORE SRL" maxlength="70">
        </div>
        <div class="field full">
          <label class="fl">Ragione Sociale 2</label>
          <input type="text" id="f-rs2" placeholder="Eventuale seconda riga" maxlength="70">
        </div>

        <div class="field">
          <label class="fl">BIC / SWIFT</label>
          <input type="text" id="f-bic" placeholder="es. UNCRITMM" maxlength="11">
        </div>
        <div class="field">
          <label class="fl">Gruppo</label>
          <input type="text" id="f-gruppo" placeholder="es. CANTIERE NORD" maxlength="35">
        </div>

        <div class="field">
          <label class="fl">Tipo Anag.</label>
          <select id="f-ta">
            <option value="A">A — Azienda</option>
            <option value="E">E — Esterno</option>
            <option value="I">I — Interno</option>
          </select>
        </div>
        <div class="field">
          <label class="fl">Mod. Pagamento</label>
          <select id="f-mp">
            <option value="0">0 — Bonifico standard</option>
            <option value="1">1 — Urgente</option>
          </select>
        </div>

        <div class="field full">
          <label class="fl">Note</label>
          <textarea id="f-note" placeholder="Facoltativo" maxlength="500"></textarea>
        </div>
      </div>
    </div>
    <div class="modal-foot">
      <button class="btn btn-outline" onclick="closeModal('modal-form')">Annulla</button>
      <button class="btn btn-primary" id="btn-salva" onclick="salvaFornitore()">💾 Salva</button>
    </div>
  </div>
</div>

<!-- ══ MODAL: Elimina ════════════════════════════════════════════ -->
<div class="modal-overlay" id="modal-delete">
  <div class="modal" style="max-width:420px">
    <div class="green-strip" style="background:linear-gradient(90deg,#b71c1c,var(--red))"></div>
    <div class="modal-head">
      <h2 style="color:var(--red)">🗑 Elimina Fornitore</h2>
      <button class="modal-close" onclick="closeModal('modal-delete')">✕</button>
    </div>
    <div class="modal-body">
      <p style="margin-bottom:12px">Stai per eliminare:</p>
      <div style="background:#fff5f5;border:1px solid #ffcdd2;border-radius:6px;padding:14px;margin-bottom:14px">
        <strong id="del-nome"></strong><br>
        <span style="font-family:monospace;font-size:12px;color:#888" id="del-iban"></span>
      </div>
      <p style="color:var(--red);font-size:13px">⚠️ Operazione irreversibile.</p>
      <input type="hidden" id="del-iban-value">
    </div>
    <div class="modal-foot">
      <button class="btn btn-outline" onclick="closeModal('modal-delete')">Annulla</button>
      <button class="btn btn-danger" id="btn-elimina" onclick="eliminaFornitore()">🗑 Elimina</button>
    </div>
  </div>
</div>

<!-- ══ TOAST ══════════════════════════════════════════════════════ -->
<div id="toast" style="position:fixed;bottom:28px;right:28px;background:var(--green-dark);
  color:#fff;padding:12px 20px;border-radius:8px;font-size:13px;font-weight:600;
  box-shadow:0 4px 16px rgba(0,0,0,.2);display:none;z-index:9999;max-width:340px">
</div>

<script>
const CSRF = document.querySelector('meta[name="csrf-token"]').content;
let currentPage = 1;
let lastQuery   = '';
let debounceTimer = null;

async function apiGet(params) {
  const url = 'api.php?' + new URLSearchParams(params);
  const r = await fetch(url, { credentials: 'same-origin' });
  if (!r.ok) throw new Error(await r.text());
  return r.json();
}
async function apiPost(action, data = {}) {
  const fd = new FormData();
  fd.append('action', action);
  fd.append('csrf_token', CSRF);
  for (const [k, v] of Object.entries(data)) fd.append(k, v);
  const r = await fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' });
  return r.json();
}

async function caricaTabella(page = 1, q = '') {
  currentPage = page;
  lastQuery   = q;
  const gruppo = document.getElementById('gruppo-filter')?.value || '';
  const tbody  = document.getElementById('table-body');
  tbody.innerHTML = '<tr class="loading-row"><td colspan="8">⏳ Caricamento…</td></tr>';
  try {
    const params = { action: 'lista_fornitori', q, page };
    if (gruppo) params.gruppo = gruppo;
    const data = await apiGet(params);
    renderTabella(data);
  } catch(e) {
    tbody.innerHTML = `<tr class="loading-row"><td colspan="8" style="color:var(--red)">❌ ${escH(e.message)}</td></tr>`;
  }
}

async function caricaGruppiFilter() {
  try {
    const data = await apiGet({ action: 'gruppi_fornitori' });
    const sel  = document.getElementById('gruppo-filter');
    (data.gruppi || []).forEach(g => {
      const opt = document.createElement('option');
      opt.value = g; opt.textContent = g;
      sel.appendChild(opt);
    });
  } catch(e) {}
}

function renderTabella(data) {
  const tbody = document.getElementById('table-body');
  const rows  = data.dipendenti || [];
  if (rows.length === 0) {
    tbody.innerHTML = '<tr><td colspan="8" class="tbl-empty">Nessun fornitore trovato</td></tr>';
    document.getElementById('pagination').style.display = 'none';
    document.getElementById('result-count').textContent = 'Nessun risultato';
    return;
  }
  tbody.innerHTML = rows.map(d => `
    <tr>
      <td class="td-matr">${escH(d.matr)}</td>
      <td class="td-rs">${escH(d.ragione_sociale)}
        ${d.ragione_sociale_2 ? '<br><span style="font-size:11px;color:#aaa">' + escH(d.ragione_sociale_2) + '</span>' : ''}
      </td>
      <td class="td-iban">${escH(d.iban)}</td>
      <td>${escH(d.bic || '—')}</td>
      <td>${escH(d.gruppo || '—')}</td>
      <td class="td-badge"><span class="badge badge-boni">${escH(d.cod_prodotto)}</span></td>
      <td style="font-size:11px;color:#aaa">${escH(d.aggiornato || '')}</td>
      <td class="td-azioni">
        <button class="btn btn-outline btn-sm" onclick="openEditModal(${escH(JSON.stringify(d))})">✏️</button>
        <button class="btn btn-sm" style="border:1px solid #ef9a9a;color:var(--red);background:#fff"
                onclick="openDeleteModal(${escH(JSON.stringify(d))})">🗑</button>
      </td>
    </tr>`).join('');

  const tot   = data.totale;
  const pages = Math.ceil(tot / data.per_pagina);
  document.getElementById('result-count').textContent = tot + ' fornitori';
  const pg = document.getElementById('pagination');
  if (pages > 1) {
    pg.style.display = 'flex';
    document.getElementById('pg-info').textContent = `Pagina ${data.pagina} di ${pages} · ${tot} risultati`;
    const btns = document.getElementById('pg-btns');
    btns.innerHTML = '';
    for (let i = 1; i <= pages; i++) {
      const b = document.createElement('button');
      b.className  = 'pg-btn' + (i === data.pagina ? ' active' : '');
      b.textContent = i;
      b.onclick    = () => caricaTabella(i, lastQuery);
      btns.appendChild(b);
    }
  } else {
    pg.style.display = 'none';
  }
}

async function caricaStats() {
  try {
    const s = await apiGet({ action: 'stats_fornitori' });
    document.getElementById('stat-totale').textContent = s.totale ?? '—';
    document.getElementById('stat-boni').textContent   = s.boni   ?? '—';
  } catch(e) {}
}

function debouncedSearch() {
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => {
    caricaTabella(1, document.getElementById('search-input').value.trim());
  }, 350);
}

function openModal(id)  { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

document.querySelectorAll('.modal-overlay').forEach(el => {
  el.addEventListener('click', e => { if (e.target === el) closeModal(el.id); });
});

function openAddModal() {
  document.getElementById('modal-form-title').textContent = 'Aggiungi Fornitore';
  document.getElementById('f-old-iban').value = '';
  ['f-iban','f-matr','f-rs','f-rs2','f-bic','f-gruppo','f-note'].forEach(id => {
    document.getElementById(id).value = '';
  });
  document.getElementById('f-cp').value = 'BONI';
  document.getElementById('f-ta').value = 'A';
  document.getElementById('f-mp').value = '0';
  hideAlert('form-err'); hideAlert('form-warn');
  document.getElementById('btn-salva').disabled = false;
  openModal('modal-form');
  document.getElementById('f-matr').focus();
}

function openEditModal(d) {
  document.getElementById('modal-form-title').textContent = 'Modifica Fornitore';
  document.getElementById('f-old-iban').value = d.iban;
  document.getElementById('f-iban').value     = d.iban;
  document.getElementById('f-matr').value     = d.matr;
  document.getElementById('f-rs').value       = d.ragione_sociale;
  document.getElementById('f-rs2').value      = d.ragione_sociale_2 || '';
  document.getElementById('f-bic').value      = d.bic || '';
  document.getElementById('f-gruppo').value   = d.gruppo || '';
  document.getElementById('f-note').value     = d.note || '';
  document.getElementById('f-cp').value       = d.cod_prodotto || 'BONI';
  document.getElementById('f-ta').value       = d.tipo_anag || 'A';
  document.getElementById('f-mp').value       = d.mod_pagamento || '0';
  hideAlert('form-err'); hideAlert('form-warn');
  document.getElementById('btn-salva').disabled = false;
  openModal('modal-form');
  document.getElementById('f-rs').focus();
}

async function salvaFornitore() {
  const btn     = document.getElementById('btn-salva');
  const oldIban = document.getElementById('f-old-iban').value;
  const isEdit  = oldIban !== '';
  const action  = isEdit ? 'aggiorna_fornitore' : 'aggiungi_fornitore';

  const payload = {
    iban:              document.getElementById('f-iban').value.trim(),
    matr:              document.getElementById('f-matr').value.trim(),
    ragione_sociale:   document.getElementById('f-rs').value.trim(),
    ragione_sociale_2: document.getElementById('f-rs2').value.trim(),
    cod_prodotto:      document.getElementById('f-cp').value,
    tipo_anag:         document.getElementById('f-ta').value,
    gruppo:            document.getElementById('f-gruppo').value.trim(),
    bic:               document.getElementById('f-bic').value.trim(),
    mod_pagamento:     document.getElementById('f-mp').value,
    note:              document.getElementById('f-note').value.trim(),
  };
  if (isEdit) payload.old_iban = oldIban;

  btn.disabled = true;
  btn.innerHTML = '<span class="spinner"></span> Salvataggio…';
  hideAlert('form-err'); hideAlert('form-warn');

  try {
    const res = await apiPost(action, payload);
    if (!res.ok) {
      showAlert('form-err', '❌ ' + res.error);
    } else {
      if (res.avviso) showAlert('form-warn', res.avviso);
      closeModal('modal-form');
      toast('✅ ' + res.messaggio);
      caricaTabella(currentPage, lastQuery);
      caricaStats();
    }
  } catch(e) {
    showAlert('form-err', '❌ Errore di rete: ' + e.message);
  }
  btn.disabled = false;
  btn.innerHTML = '💾 Salva';
}

function openDeleteModal(d) {
  document.getElementById('del-nome').textContent  = d.ragione_sociale;
  document.getElementById('del-iban').textContent  = d.iban;
  document.getElementById('del-iban-value').value  = d.iban;
  document.getElementById('btn-elimina').disabled  = false;
  openModal('modal-delete');
}

async function eliminaFornitore() {
  const btn  = document.getElementById('btn-elimina');
  const iban = document.getElementById('del-iban-value').value;
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner"></span>';
  try {
    const res = await apiPost('elimina_fornitore', { iban });
    closeModal('modal-delete');
    if (res.ok) {
      toast('🗑 ' + res.messaggio);
      caricaTabella(currentPage, lastQuery);
      caricaStats();
    } else {
      toast('❌ ' + res.error, true);
    }
  } catch(e) { toast('❌ Errore: ' + e.message, true); }
  btn.disabled = false;
  btn.innerHTML = '🗑 Elimina';
}

function showAlert(id, msg) {
  const el = document.getElementById(id);
  el.textContent = msg; el.classList.add('show');
}
function hideAlert(id) {
  const el = document.getElementById(id);
  if (el) { el.textContent = ''; el.classList.remove('show'); }
}
function toast(msg, isErr = false) {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.style.background = isErr ? 'var(--red)' : 'var(--green-dark)';
  t.style.display = 'block';
  setTimeout(() => t.style.display = 'none', 3500);
}
function escH(s) {
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;')
    .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

caricaGruppiFilter();
caricaTabella(1, '');
caricaStats();
</script>
</body>
</html>

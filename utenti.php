<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
requireAdmin();

$userEmail = $_SESSION['user_email'] ?? '';
$csrf      = csrfToken();
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= csrfMeta() ?>
<title>Gestione Utenti — SEPA CBI · Connexia</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --green:#FF6B35;--green2:#FF8C61;--green3:#fff8f5;--green-dark:#E55A28;
  --red:#c62828;--amber:#e65100;--gray:#f8fafc;--border:#e2e8f0;
  --white:#fff;--shadow:0 2px 12px rgba(0,0,0,.08)
}
html{font-family:'Poppins',sans-serif;background:var(--gray);color:#1a1a2e;font-size:14px}

.green-bar{height:3px;background:linear-gradient(90deg,var(--green-dark),var(--green2))}

/* ── TOPBAR ──────────────────────────────────────────────────────── */
.topbar{background:var(--white);border-bottom:1px solid var(--border);
  display:flex;align-items:center;padding:0 24px;height:60px;gap:16px;
  position:sticky;top:0;z-index:100;box-shadow:0 1px 4px rgba(0,0,0,.06)}
.topbar img{height:36px;width:auto}
.topbar-logo-txt{font-size:18px;font-weight:700;color:var(--green);letter-spacing:.08em;display:none}
.topbar-title{font-size:13px;color:#888;border-left:1px solid var(--border);padding-left:16px;margin-left:4px}
.topbar-nav{margin-left:auto;display:flex;align-items:center;gap:8px}
.topbar-nav a{text-decoration:none;font-size:13px;font-weight:600;padding:7px 14px;
  border-radius:5px;color:var(--green);border:1px solid transparent;transition:all .15s}
.topbar-nav a:hover{background:var(--green3);border-color:#a5d6a7}
.topbar-nav a.logout{color:#888;border-color:var(--border)}
.topbar-nav a.logout:hover{color:var(--red);border-color:#ef9a9a;background:#ffebee}

/* ── PAGE ────────────────────────────────────────────────────────── */
.page{max-width:860px;margin:0 auto;padding:28px 20px 60px}
.page-header{display:flex;align-items:center;justify-content:space-between;
  margin-bottom:24px;flex-wrap:wrap;gap:12px}
.page-header h1{font-size:20px;font-weight:700;color:var(--green-dark)}
.page-header p{font-size:12px;color:#888;margin-top:3px}

/* ── BUTTON ──────────────────────────────────────────────────────── */
.btn{padding:9px 18px;border-radius:6px;font-family:inherit;font-size:13px;
  font-weight:600;cursor:pointer;border:none;transition:all .15s;
  display:inline-flex;align-items:center;gap:6px}
.btn-primary{background:var(--green);color:var(--white)}
.btn-primary:hover{background:var(--green2)}
.btn-sm{padding:5px 10px;font-size:12px}
.btn-danger{background:var(--red);color:var(--white)}
.btn-danger:hover{background:#b71c1c}
.btn-outline{background:var(--white);color:var(--green);border:1px solid var(--green)}
.btn-outline:hover{background:var(--green3)}
.btn-amber{background:var(--amber);color:var(--white)}
.btn-amber:hover{background:#bf360c}

/* ── TABLE ───────────────────────────────────────────────────────── */
.card{background:var(--white);border:1px solid var(--border);border-radius:10px;
  overflow:hidden;box-shadow:var(--shadow)}
table{width:100%;border-collapse:collapse}
thead th{background:#f8f9fa;border-bottom:2px solid var(--border);
  padding:11px 16px;text-align:left;font-size:11px;font-weight:700;
  color:#666;text-transform:uppercase;letter-spacing:.06em;white-space:nowrap}
tbody tr{border-bottom:1px solid var(--border);transition:background .1s}
tbody tr:last-child{border-bottom:none}
tbody tr:hover{background:#fafbfc}
td{padding:12px 16px;font-size:13px;vertical-align:middle}

.badge{display:inline-block;padding:2px 9px;border-radius:10px;font-size:11px;font-weight:700;letter-spacing:.04em}
.badge-admin{background:#e3f2fd;color:#1565c0}
.badge-op{background:#f3e5f5;color:#6a1b9a}
.badge-on{background:#e8f5e9;color:#2e7b32}
.badge-off{background:#ffebee;color:#c62828}

.actions{display:flex;gap:6px;flex-wrap:wrap}

/* ── MODAL ───────────────────────────────────────────────────────── */
.modal-bg{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);
  z-index:500;align-items:center;justify-content:center;padding:20px}
.modal-bg.open{display:flex}
.modal{background:var(--white);border-radius:10px;padding:28px 32px;
  width:100%;max-width:440px;box-shadow:0 8px 40px rgba(0,0,0,.18)}
.modal h2{font-size:16px;font-weight:700;color:var(--green-dark);margin-bottom:6px}
.modal .subtitle{font-size:12px;color:#888;margin-bottom:24px}
.field{display:flex;flex-direction:column;gap:6px;margin-bottom:18px}
.field label{font-size:11px;font-weight:700;color:#666;text-transform:uppercase;letter-spacing:.06em}
.field input{padding:10px 13px;border:1px solid var(--border);border-radius:6px;
  font-family:inherit;font-size:14px;outline:none;transition:border-color .15s}
.field input:focus{border-color:var(--green);box-shadow:0 0 0 3px rgba(46,123,50,.1)}
.modal-footer{display:flex;gap:10px;justify-content:flex-end;margin-top:4px}
.btn-cancel{background:none;border:1px solid var(--border);color:#666;
  padding:9px 18px;border-radius:6px;font-family:inherit;font-size:13px;
  font-weight:600;cursor:pointer;transition:all .15s}
.btn-cancel:hover{border-color:#aaa;color:#333}

/* ── PWD BOX ─────────────────────────────────────────────────────── */
.pwd-box{background:#fff8e1;border:2px solid #ffc107;border-radius:8px;
  padding:14px 18px;margin:16px 0;display:none}
.pwd-box code{font-size:17px;letter-spacing:2px;display:block;
  background:#fff;border:1px solid #ffe082;border-radius:4px;
  padding:8px 12px;margin-top:6px;color:#1a1a2e}

/* ── TOAST ───────────────────────────────────────────────────────── */
#toast{position:fixed;bottom:24px;right:24px;z-index:9999;
  background:#323232;color:#fff;padding:12px 20px;border-radius:8px;
  font-size:13px;font-weight:600;opacity:0;transition:opacity .3s;pointer-events:none}
#toast.show{opacity:1}

@media(max-width:600px){
  td:nth-child(3),th:nth-child(3){display:none}
  .topbar-title{display:none}
  .modal{padding:20px}
}
</style>
</head>
<body>
<?php
$assetPath = str_contains($_SERVER['SCRIPT_NAME'], '/public/') ? '../' : '';
?>


<div class="green-bar"></div>

<div class="topbar">
  <img src="<?= $assetPath ?>assets/images/logo_connexia.png"
       alt="Connexia"
       onerror="this.style.display='none';document.getElementById('ltxt').style.display='block'">
  <div id="ltxt" class="topbar-logo-txt">CONNEXIA</div>
  <span class="topbar-title">Gestione Utenti</span>
  <nav class="topbar-nav">
    <a href="index.php">⬅ Home</a>
    <a href="cambia_password.php">🔑 Password</a>
    <a href="logout.php" class="logout">Esci</a>
  </nav>
</div>

<div class="page">
  <div class="page-header">
    <div>
      <h1>🔐 Gestione Utenti</h1>
      <p>Crea operatori, reimposta password, abilita/disabilita accessi</p>
    </div>
    <button class="btn btn-primary" onclick="openModal()">＋ Nuovo operatore</button>
  </div>

  <div class="card">
    <table id="tbl">
      <thead>
        <tr>
          <th>Nome</th>
          <th>Email</th>
          <th>Ruolo</th>
          <th>Stato</th>
          <th>Azioni</th>
        </tr>
      </thead>
      <tbody id="tbody">
        <tr><td colspan="5" style="text-align:center;color:#999;padding:30px">Caricamento…</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- ── Modal: crea operatore ─────────────────────────────────────── -->
<div class="modal-bg" id="modal-crea">
  <div class="modal">
    <h2>＋ Nuovo operatore</h2>
    <p class="subtitle">L'operatore riceverà la password via email.</p>

    <div class="field">
      <label for="m-email">Email <span style="color:#c62828">*</span></label>
      <input type="email" id="m-email" placeholder="nome@azienda.it" autocomplete="off">
    </div>
    <div class="field">
      <label for="m-nome">Nome</label>
      <input type="text" id="m-nome" placeholder="Mario Rossi" maxlength="100">
    </div>

    <!-- Password visibile dopo la creazione (fallback email) -->
    <div class="pwd-box" id="m-pwd-box">
      <strong style="color:#e65100">🔑 Password generata:</strong>
      <code id="m-pwd-val"></code>
      <p style="font-size:11px;color:#888;margin-top:8px">
        Mostrala all'operatore se l'email non è arrivata.
      </p>
    </div>

    <div class="modal-footer">
      <button class="btn-cancel" onclick="closeModal()">Annulla</button>
      <button class="btn btn-primary" id="btn-crea" onclick="creaUtente()">Crea operatore</button>
    </div>
  </div>
</div>

<!-- ── Modal: reset password ─────────────────────────────────────── -->
<div class="modal-bg" id="modal-reset">
  <div class="modal">
    <h2>🔄 Reimposta password</h2>
    <p class="subtitle" id="reset-subtitle">Verrà generata una nuova password e inviata via email.</p>

    <div class="pwd-box" id="r-pwd-box">
      <strong style="color:#e65100">🔑 Nuova password:</strong>
      <code id="r-pwd-val"></code>
      <p style="font-size:11px;color:#888;margin-top:8px">
        Mostrala all'utente se l'email non è arrivata.
      </p>
    </div>

    <div class="modal-footer" id="reset-footer">
      <button class="btn-cancel" onclick="closeModal()">Annulla</button>
      <button class="btn btn-amber" id="btn-reset" onclick="resetPassword()">Reimposta</button>
    </div>
  </div>
</div>

<div id="toast"></div>

<script>
const CSRF = <?= json_encode($csrf) ?>;
let resetTargetId = null;

// ── Carica lista utenti ──────────────────────────────────────────
async function caricaUtenti() {
  const r = await fetch('api_utenti.php?azione=lista');
  const j = await r.json();
  if (!j.ok) { toast('Errore caricamento utenti', 'err'); return; }

  const tbody = document.getElementById('tbody');
  if (!j.utenti.length) {
    tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:#999;padding:30px">Nessun utente.</td></tr>';
    return;
  }

  tbody.innerHTML = j.utenti.map(u => `
    <tr id="row-${u.id}">
      <td><strong>${escH(u.nome)}</strong></td>
      <td>${escH(u.email)}</td>
      <td><span class="badge ${u.ruolo === 'admin' ? 'badge-admin' : 'badge-op'}">${escH(u.ruolo)}</span></td>
      <td><span class="badge ${u.attivo == 1 ? 'badge-on' : 'badge-off'}" id="stato-${u.id}">
        ${u.attivo == 1 ? 'Attivo' : 'Disabilitato'}
      </span></td>
      <td class="actions">
        ${u.ruolo !== 'admin' ? `
          <button class="btn btn-sm btn-outline" onclick="openReset(${u.id}, '${escH(u.email)}')">
            🔄 Reset pwd
          </button>
          <button class="btn btn-sm ${u.attivo == 1 ? 'btn-danger' : 'btn-primary'}"
                  id="btn-toggle-${u.id}"
                  onclick="toggleAttivo(${u.id})">
            ${u.attivo == 1 ? '🚫 Disabilita' : '✅ Abilita'}
          </button>
          <button class="btn btn-sm btn-danger" onclick="eliminaUtente(${u.id}, '${escH(u.email)}')">
            🗑 Elimina
          </button>
        ` : '<span style="color:#aaa;font-size:12px">—</span>'}
      </td>
    </tr>
  `).join('');
}

// ── Escaping HTML ────────────────────────────────────────────────
function escH(s) {
  return String(s)
    .replace(/&/g,'&amp;').replace(/</g,'&lt;')
    .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// ── Toast ────────────────────────────────────────────────────────
function toast(msg, type = 'ok') {
  const el = document.getElementById('toast');
  el.textContent = msg;
  el.style.background = type === 'err' ? '#c62828' : '#2e7b32';
  el.classList.add('show');
  setTimeout(() => el.classList.remove('show'), 3000);
}

// ── Modal helpers ────────────────────────────────────────────────
function openModal() {
  document.getElementById('m-email').value = '';
  document.getElementById('m-nome').value  = '';
  document.getElementById('m-pwd-box').style.display = 'none';
  document.getElementById('btn-crea').disabled = false;
  document.getElementById('btn-crea').textContent = 'Crea operatore';
  document.getElementById('modal-crea').classList.add('open');
  setTimeout(() => document.getElementById('m-email').focus(), 50);
}

function openReset(id, email) {
  resetTargetId = id;
  document.getElementById('reset-subtitle').textContent =
    'Verrà generata una nuova password per ' + email + ' e inviata via email.';
  document.getElementById('r-pwd-box').style.display = 'none';
  document.getElementById('reset-footer').style.display = 'flex';
  document.getElementById('btn-reset').disabled = false;
  document.getElementById('btn-reset').textContent = 'Reimposta';
  document.getElementById('modal-reset').classList.add('open');
}

function closeModal() {
  document.querySelectorAll('.modal-bg').forEach(m => m.classList.remove('open'));
  resetTargetId = null;
}

// Chiudi modal cliccando fuori
document.querySelectorAll('.modal-bg').forEach(bg =>
  bg.addEventListener('click', e => { if (e.target === bg) closeModal(); })
);

// ── Crea utente ──────────────────────────────────────────────────
async function creaUtente() {
  const email = document.getElementById('m-email').value.trim();
  const nome  = document.getElementById('m-nome').value.trim();
  if (!email) { toast('Inserisci un\'email valida', 'err'); return; }

  const btn = document.getElementById('btn-crea');
  btn.disabled = true;
  btn.textContent = 'Creazione…';

  const fd = new FormData();
  fd.append('csrf_token', CSRF);
  fd.append('email', email);
  fd.append('nome', nome);

  const r = await fetch('api_utenti.php?azione=crea', { method: 'POST', body: fd });
  const j = await r.json();

  if (!j.ok) {
    toast(j.error || 'Errore', 'err');
    btn.disabled = false;
    btn.textContent = 'Crea operatore';
    return;
  }

  // Mostra password come backup
  document.getElementById('m-pwd-val').textContent = j.password;
  document.getElementById('m-pwd-box').style.display = 'block';
  btn.textContent = '✅ Creato';
  document.querySelector('#modal-crea .btn-cancel').textContent = 'Chiudi';
  toast('Operatore creato: ' + email);
  caricaUtenti();
}

// ── Toggle attivo ────────────────────────────────────────────────
async function toggleAttivo(id) {
  const fd = new FormData();
  fd.append('csrf_token', CSRF);
  fd.append('id', id);

  try {
    const r = await fetch('api_utenti.php?azione=toggle_attivo', { method: 'POST', body: fd });
    const j = await r.json();
    if (!j.ok) { toast(j.error || 'Errore toggle', 'err'); return; }
    toast(j.attivo == 1 ? '✅ Utente abilitato' : '🚫 Utente disabilitato');
    caricaUtenti();
  } catch(e) {
    toast('Errore di rete. Riprovare.', 'err');
  }
}

// ── Reset password ───────────────────────────────────────────────
async function resetPassword() {
  if (!resetTargetId) return;

  const btn = document.getElementById('btn-reset');
  btn.disabled = true;
  btn.textContent = 'Reimpostazione…';

  const fd = new FormData();
  fd.append('csrf_token', CSRF);
  fd.append('id', resetTargetId);

  const r = await fetch('api_utenti.php?azione=reset_password', { method: 'POST', body: fd });
  const j = await r.json();

  if (!j.ok) {
    toast(j.error || 'Errore', 'err');
    btn.disabled = false;
    btn.textContent = 'Reimposta';
    return;
  }

  document.getElementById('r-pwd-val').textContent = j.password;
  document.getElementById('r-pwd-box').style.display = 'block';
  document.getElementById('reset-footer').style.display = 'none';
  toast('Password reimpostata per ' + j.email);
}

// ── Elimina utente ───────────────────────────────────────────────
async function eliminaUtente(id, email) {
  // Prima conferma
  if (!confirm(`Vuoi eliminare l'utente "${email}"?\n\nQuesta operazione è irreversibile.`)) return;

  // Seconda conferma
  if (!confirm(`Conferma definitiva:\n\nL'utente "${email}" verrà eliminato permanentemente.\n\nProcedere?`)) return;

  const fd = new FormData();
  fd.append('csrf_token', CSRF);
  fd.append('id', id);

  const r = await fetch('api_utenti.php?azione=elimina', { method: 'POST', body: fd });
  const j = await r.json();

  if (!j.ok) {
    toast(j.error || 'Errore durante l\'eliminazione', 'err');
    return;
  }

  document.getElementById('row-' + id)?.remove();
  toast('Utente ' + email + ' eliminato');
}

// ── Init ─────────────────────────────────────────────────────────
caricaUtenti();
</script>
</body>
</html>

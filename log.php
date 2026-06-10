<?php
/**
 * log.php — Consultazione log attività (solo admin)
 */
declare(strict_types=1);
require_once __DIR__ . '/db.php';
requireAdmin();

$pdo = getDb();

// ── Parametri filtro ──────────────────────────────────────────────────────────
$filtroEmail  = substr(strip_tags(trim($_GET['email']  ?? '')), 0, 100);
$filtroAzione = substr(strip_tags(trim($_GET['azione'] ?? '')), 0, 60);
$filtroDal    = preg_replace('/[^0-9\-]/', '', $_GET['dal'] ?? '');
$filtroAl     = preg_replace('/[^0-9\-]/', '', $_GET['al']  ?? '');
$page         = max(1, (int)($_GET['p'] ?? 1));
$perPage      = 50;

// ── Elenco azioni distinte per il select ─────────────────────────────────────
try {
    $azioniDisp = $pdo->query(
        "SELECT DISTINCT azione FROM activity_log ORDER BY azione ASC"
    )->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable) {
    $azioniDisp = [];
}

// ── Elenco email distinte per il select ──────────────────────────────────────
try {
    $emailDisp = $pdo->query(
        "SELECT DISTINCT user_email FROM activity_log
         WHERE user_email != '' ORDER BY user_email ASC"
    )->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable) {
    $emailDisp = [];
}

// ── Query con filtri ──────────────────────────────────────────────────────────
$where  = [];
$params = [];

if ($filtroEmail !== '') {
    $where[]            = 'user_email = :email';
    $params[':email']   = $filtroEmail;
}
if ($filtroAzione !== '') {
    $where[]            = 'azione = :azione';
    $params[':azione']  = $filtroAzione;
}
if ($filtroDal !== '') {
    $where[]            = 'DATE(created_at) >= :dal';
    $params[':dal']     = $filtroDal;
}
if ($filtroAl !== '') {
    $where[]            = 'DATE(created_at) <= :al';
    $params[':al']      = $filtroAl;
}

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Conteggio totale per paginazione
try {
    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM activity_log $whereSQL");
    $stmtCount->execute($params);
    $totale = (int)$stmtCount->fetchColumn();
} catch (Throwable) {
    $totale = 0;
}

$totalePagine = max(1, (int)ceil($totale / $perPage));
$page         = min($page, $totalePagine);
$offset       = ($page - 1) * $perPage;

// Righe pagina corrente
try {
    $stmt = $pdo->prepare(
        "SELECT * FROM activity_log $whereSQL
         ORDER BY created_at DESC, id DESC
         LIMIT :lim OFFSET :off"
    );
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset,  PDO::PARAM_INT);
    $stmt->execute();
    $righe = $stmt->fetchAll();
} catch (Throwable) {
    $righe = [];
}

// ── Helper: classe badge per tipo azione ──────────────────────────────────────
function badgeAzione(string $az): string
{
    if (str_contains($az, 'login_ok'))       return 'badge-green';
    if (str_contains($az, 'login_fallito'))  return 'badge-red';
    if (str_contains($az, 'xml_generato'))   return 'badge-blue';
    if (str_contains($az, 'export'))         return 'badge-teal';
    if (str_contains($az, 'eliminat'))       return 'badge-red';
    if (str_contains($az, 'elimina'))        return 'badge-red';
    if (str_contains($az, 'aggiunto'))       return 'badge-green';
    if (str_contains($az, 'aggiornato'))     return 'badge-amber';
    if (str_contains($az, 'importa'))        return 'badge-blue';
    if (str_contains($az, 'utente'))         return 'badge-purple';
    if (str_contains($az, 'password'))       return 'badge-amber';
    if (str_contains($az, 'profilo'))        return 'badge-teal';
    return 'badge-gray';
}

// ── URL con filtri correnti per paginazione ───────────────────────────────────
function paginaUrl(int $p): string
{
    $q = $_GET;
    $q['p'] = $p;
    return 'log.php?' . http_build_query($q);
}

$userEmail = $_SESSION['user_email'] ?? '';
$hasFiltri = $filtroEmail || $filtroAzione || $filtroDal || $filtroAl;
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= csrfMeta() ?>
<title>Log Attività — SEPA CBI · Connexia</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --green:#FF6B35;--green2:#FF8C61;--green3:#fff8f5;--green-dark:#E55A28;
  --red:#c62828;--amber:#e65100;--navy:#004E89;
  --gray:#f8fafc;--border:#e2e8f0;--white:#fff;
  --shadow:0 2px 12px rgba(0,0,0,.08);
  --mono:'IBM Plex Mono',monospace;
}
html{font-family:'Poppins',sans-serif;background:var(--gray);color:var(--navy);font-size:14px}

.green-bar{height:3px;background:linear-gradient(90deg,var(--green-dark),var(--green2))}

/* ── TOPBAR ── */
.topbar{background:var(--white);border-bottom:1px solid var(--border);
  display:flex;align-items:center;padding:0 24px;height:60px;gap:20px;
  position:sticky;top:0;z-index:100;box-shadow:0 1px 4px rgba(0,0,0,.06)}
.topbar img{height:36px;width:auto}
.topbar-logo-txt{font-size:18px;font-weight:700;color:var(--green);letter-spacing:.08em;display:none}
.topbar-divider{width:1px;height:28px;background:var(--border)}
.topbar-title{font-size:13px;color:#888}
.topbar-nav{margin-left:auto;display:flex;align-items:center;gap:6px}
.topbar-nav a{text-decoration:none;font-size:13px;font-weight:600;
  padding:7px 14px;border-radius:5px;color:var(--green);
  border:1px solid transparent;transition:all .15s}
.topbar-nav a:hover{background:var(--green3);border-color:#a5d6a7}
.topbar-nav a.active{background:var(--green3);border-color:#a5d6a7}
.topbar-nav a.logout{color:#888;border-color:var(--border)}
.topbar-nav a.logout:hover{color:var(--red);border-color:#ef9a9a;background:#ffebee}
.nav-user{font-size:12px;color:#999;padding:0 8px}

/* ── PAGE ── */
.page{max-width:1200px;margin:0 auto;padding:28px 20px 80px}
.page-header{margin-bottom:22px}
.page-header h1{font-size:20px;font-weight:700;color:var(--green-dark)}
.page-header p{font-size:12px;color:#888;margin-top:4px}

/* ── FILTRI ── */
.filtri-card{background:var(--white);border:1px solid var(--border);border-radius:10px;
  padding:16px 20px;margin-bottom:20px;box-shadow:var(--shadow)}
.filtri-form{display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap}
.filtri-field{display:flex;flex-direction:column;gap:5px}
.filtri-field label{font-size:11px;font-weight:700;color:#666;
  text-transform:uppercase;letter-spacing:.04em}
.filtri-field select,
.filtri-field input{padding:8px 11px;border:1px solid var(--border);border-radius:6px;
  font-family:inherit;font-size:13px;color:var(--navy);background:var(--white);min-width:150px}
.filtri-field select:focus,
.filtri-field input:focus{outline:none;border-color:var(--green);
  box-shadow:0 0 0 2px rgba(46,123,50,.12)}
.btn-filtri{padding:8px 16px;border-radius:6px;font-family:inherit;font-size:13px;
  font-weight:600;cursor:pointer;border:none;background:var(--green);
  color:var(--white);transition:background .15s}
.btn-filtri:hover{background:var(--green2)}
.btn-reset{padding:8px 12px;border-radius:6px;font-family:inherit;font-size:13px;
  font-weight:600;cursor:pointer;border:1px solid var(--border);background:var(--white);
  color:#666;transition:all .15s;text-decoration:none;display:inline-flex;align-items:center}
.btn-reset:hover{border-color:#aaa;color:var(--navy)}

/* ── STATS BAR ── */
.stats-bar{display:flex;align-items:center;justify-content:space-between;
  margin-bottom:12px;flex-wrap:wrap;gap:8px}
.stats-txt{font-size:13px;color:#666}
.stats-txt strong{color:var(--navy)}
.pag-info{font-size:12px;color:#888}

/* ── TABELLA ── */
.tbl-wrap{background:var(--white);border:1px solid var(--border);
  border-radius:10px;overflow:hidden;box-shadow:var(--shadow)}
table{width:100%;border-collapse:collapse}
thead th{background:#f8f9fa;border-bottom:2px solid var(--border);
  padding:10px 14px;text-align:left;font-size:11px;font-weight:700;
  color:#666;text-transform:uppercase;letter-spacing:.05em;white-space:nowrap}
tbody tr{border-bottom:1px solid #f0f0f0;transition:background .1s}
tbody tr:last-child{border-bottom:none}
tbody tr:hover{background:#fafcfa}
td{padding:10px 14px;font-size:13px;vertical-align:middle}
.td-date{font-family:var(--mono);font-size:11px;color:#666;white-space:nowrap;min-width:130px}
.td-user{min-width:160px}
.td-user .nome{font-weight:600;color:var(--navy);font-size:13px}
.td-user .email{font-size:11px;color:#888;font-family:var(--mono)}
.td-azione{white-space:nowrap}
.td-dettagli{font-size:12px;color:#444;max-width:340px;word-break:break-word}
.td-ip{font-family:var(--mono);font-size:11px;color:#999;white-space:nowrap}

/* ── BADGE AZIONE ── */
.badge{display:inline-block;font-size:11px;font-weight:700;padding:3px 9px;
  border-radius:4px;letter-spacing:.03em;white-space:nowrap}
.badge-green {background:#e8f5e9;color:#2e7b32;border:1px solid #a5d6a7}
.badge-red   {background:#ffebee;color:#c62828;border:1px solid #ef9a9a}
.badge-blue  {background:#e3f2fd;color:#1565c0;border:1px solid #90caf9}
.badge-teal  {background:#e0f2f1;color:#00695c;border:1px solid #80cbc4}
.badge-amber {background:#fff8e1;color:#e65100;border:1px solid #ffe082}
.badge-purple{background:#f3e5f5;color:#6a1b9a;border:1px solid #ce93d8}
.badge-gray  {background:#f5f5f5;color:#555;border:1px solid #ccc}

/* ── PAGINAZIONE ── */
.pagination{display:flex;align-items:center;justify-content:center;
  gap:4px;margin-top:20px;flex-wrap:wrap}
.pag-btn{padding:7px 13px;border-radius:6px;font-family:inherit;font-size:13px;
  font-weight:600;cursor:pointer;border:1px solid var(--border);
  background:var(--white);color:var(--navy);text-decoration:none;
  transition:all .15s;display:inline-block}
.pag-btn:hover{border-color:var(--green);color:var(--green);background:var(--green3)}
.pag-btn.active{background:var(--green);color:var(--white);border-color:var(--green);cursor:default}
.pag-btn.disabled{color:#ccc;border-color:#eee;cursor:default;pointer-events:none}
.pag-ellipsis{padding:7px 6px;color:#aaa;font-size:13px}

/* ── EMPTY ── */
.empty{text-align:center;padding:50px 20px;color:#888}
.empty-icon{font-size:44px;margin-bottom:12px}
.empty h3{font-size:15px;font-weight:600;color:#555;margin-bottom:6px}

footer{text-align:center;padding:20px;font-size:11px;color:#aaa;
  border-top:1px solid var(--border);margin-top:40px}
</style>
</head>
<body>
<?php
$assetPath = str_contains($_SERVER['SCRIPT_NAME'], '/public/') ? '../' : '';
?>


<div class="green-bar"></div>

<!-- ── TOPBAR ── -->
<div class="topbar">
  <img src="<?= $assetPath ?>assets/images/logo_connexia.png"
       alt="Connexia"
       onerror="this.style.display='none';document.getElementById('logo-txt').style.display='block'">
  <div id="logo-txt" class="topbar-logo-txt">CONNEXIA</div>
  <div class="topbar-divider"></div>
  <span class="topbar-title">SEPA CBI Generator</span>
  <nav class="topbar-nav">
    <a href="index.php">🏠 Wizard</a>
    <a href="anagrafica.php">👥 Dipendenti</a>
    <a href="anagrafica_fornitori.php">🏢 Fornitori</a>
    <a href="utenti.php">🔐 Utenti</a>
    <a href="storico.php">📋 Storico</a>
    <a href="log.php" class="active">📜 Log</a>
    <a href="cambia_password.php">🔑 Password</a>
    <span class="nav-user">👤 <?= h($userEmail) ?></span>
    <a href="logout.php" class="logout">Esci</a>
  </nav>
</div>

<div class="page">

  <div class="page-header">
    <h1>📜 Log Attività</h1>
    <p>Registro completo delle operazioni eseguite — visibile solo agli amministratori.</p>
  </div>

  <!-- ── FILTRI ── -->
  <div class="filtri-card">
    <form method="get" action="log.php" class="filtri-form">
      <input type="hidden" name="p" value="1">

      <div class="filtri-field">
        <label>Utente</label>
        <select name="email" style="min-width:200px">
          <option value="">Tutti gli utenti</option>
          <?php foreach ($emailDisp as $e): ?>
          <option value="<?= h($e) ?>" <?= $filtroEmail === $e ? 'selected' : '' ?>>
            <?= h($e) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="filtri-field">
        <label>Azione</label>
        <select name="azione" style="min-width:190px">
          <option value="">Tutte le azioni</option>
          <?php foreach ($azioniDisp as $az): ?>
          <option value="<?= h($az) ?>" <?= $filtroAzione === $az ? 'selected' : '' ?>>
            <?= h($az) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="filtri-field">
        <label>Dal</label>
        <input type="date" name="dal" value="<?= h($filtroDal) ?>">
      </div>

      <div class="filtri-field">
        <label>Al</label>
        <input type="date" name="al" value="<?= h($filtroAl) ?>">
      </div>

      <button type="submit" class="btn-filtri">🔍 Filtra</button>

      <?php if ($hasFiltri): ?>
      <a href="log.php" class="btn-reset">✕ Azzera</a>
      <?php endif; ?>
    </form>
  </div>

  <!-- ── STATS ── -->
  <div class="stats-bar">
    <div class="stats-txt">
      <?php if ($totale === 0): ?>
        Nessun evento trovato
      <?php else: ?>
        <strong><?= number_format($totale, 0, ',', '.') ?></strong>
        event<?= $totale === 1 ? 'o' : 'i' ?> trovat<?= $totale === 1 ? 'o' : 'i' ?>
      <?php endif; ?>
    </div>
    <?php if ($totalePagine > 1): ?>
    <div class="pag-info">
      Pagina <strong><?= $page ?></strong> di <strong><?= $totalePagine ?></strong>
    </div>
    <?php endif; ?>
  </div>

  <!-- ── TABELLA ── -->
  <?php if (empty($righe)): ?>
  <div class="empty">
    <div class="empty-icon">📭</div>
    <h3><?= $hasFiltri ? 'Nessun risultato per i filtri selezionati' : 'Nessun evento registrato' ?></h3>
    <?php if ($hasFiltri): ?>
    <p>Prova a modificare o azzerare i filtri.</p>
    <?php endif; ?>
  </div>
  <?php else: ?>

  <div class="tbl-wrap">
    <table>
      <thead>
        <tr>
          <th>Data / Ora</th>
          <th>Utente</th>
          <th>Azione</th>
          <th>Dettagli</th>
          <th>IP</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($righe as $r): ?>
        <tr>
          <td class="td-date">
            <?= h(date('d/m/Y', strtotime($r['created_at']))) ?><br>
            <span style="color:#aaa"><?= h(date('H:i:s', strtotime($r['created_at']))) ?></span>
          </td>
          <td class="td-user">
            <?php if ($r['user_nome'] !== ''): ?>
            <div class="nome"><?= h($r['user_nome']) ?></div>
            <?php endif; ?>
            <div class="email"><?= h($r['user_email'] ?: '—') ?></div>
          </td>
          <td class="td-azione">
            <span class="badge <?= badgeAzione($r['azione']) ?>">
              <?= h($r['azione']) ?>
            </span>
          </td>
          <td class="td-dettagli"><?= h($r['dettagli']) ?></td>
          <td class="td-ip"><?= h($r['ip'] ?: '—') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <!-- ── PAGINAZIONE ── -->
  <?php if ($totalePagine > 1): ?>
  <div class="pagination">
    <?php if ($page > 1): ?>
      <a class="pag-btn" href="<?= h(paginaUrl(1)) ?>">«</a>
      <a class="pag-btn" href="<?= h(paginaUrl($page - 1)) ?>">‹</a>
    <?php else: ?>
      <span class="pag-btn disabled">«</span>
      <span class="pag-btn disabled">‹</span>
    <?php endif; ?>

    <?php
    // Mostra al massimo 7 pagine: prima, ultima, corrente ±2, con ellissi
    $pags = array_unique(array_filter([
        1, 2,
        $page - 2, $page - 1, $page, $page + 1, $page + 2,
        $totalePagine - 1, $totalePagine,
    ], fn($p) => $p >= 1 && $p <= $totalePagine));
    sort($pags);
    $prev = 0;
    foreach ($pags as $p2):
        if ($prev && $p2 - $prev > 1): ?>
        <span class="pag-ellipsis">…</span>
    <?php endif;
        if ($p2 === $page): ?>
        <span class="pag-btn active"><?= $p2 ?></span>
    <?php else: ?>
        <a class="pag-btn" href="<?= h(paginaUrl($p2)) ?>"><?= $p2 ?></a>
    <?php endif;
        $prev = $p2;
    endforeach; ?>

    <?php if ($page < $totalePagine): ?>
      <a class="pag-btn" href="<?= h(paginaUrl($page + 1)) ?>">›</a>
      <a class="pag-btn" href="<?= h(paginaUrl($totalePagine)) ?>">»</a>
    <?php else: ?>
      <span class="pag-btn disabled">›</span>
      <span class="pag-btn disabled">»</span>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php endif; ?>

</div><!-- /page -->

<footer>
  <span>SEPA CBI Generator · CBIPaymentRequest 00.04.01</span>
  <span>Connexia — Elaborazione dati su server locale · Nessun dato trasmesso a terzi</span>
</footer>

</body>
</html>

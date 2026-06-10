<?php
/**
 * storico.php — Storico distinte pagamento
 *
 * Visualizza le distinte SEPA generate in precedenza con i relativi importi,
 * filtrabili per mese, tipo (STIP/BONI) e ragione sociale azienda.
 */
declare(strict_types=1);
require_once __DIR__ . '/db.php';
requireLogin();

$pdo = getDb();
migraStoricoImporti($pdo);

// Svuota log errori (solo admin, solo via GET)
if (isAdmin() && ($_GET['clear_log'] ?? '') === '1') {
    @file_put_contents(__DIR__ . '/tmp/storico_errors.log', '');
    header('Location: storico.php');
    exit;
}

// ── Filtri GET ────────────────────────────────────────────────────────────────
$filtroDal  = preg_replace('/[^0-9\-]/', '', $_GET['dal'] ?? '');
$filtroAl   = preg_replace('/[^0-9\-]/', '', $_GET['al']  ?? '');
$filtroTipo = in_array($_GET['tipo'] ?? '', ['STIP', 'BONI']) ? $_GET['tipo'] : '';
$filtroAz   = substr(strip_tags(trim($_GET['az'] ?? '')), 0, 70);

// ── Mesi disponibili per il select ───────────────────────────────────────────
try {
    $mesiDisp = $pdo->query(
        "SELECT DISTINCT mese FROM storico_distinte ORDER BY mese DESC"
    )->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable) {
    $mesiDisp = [];
}

// ── Aziende: unione profili_aziendali + ragioni già nello storico ─────────────
// Mostra i profili salvati + eventuali aziende di distinte storiche
// (caso: profilo eliminato ma distinte ancora presenti)
$aziendeList = [];
try {
    $fromProfili = $pdo->query(
        "SELECT ragione_sociale FROM profili_aziendali
         WHERE ragione_sociale != ''
         ORDER BY ragione_sociale ASC"
    )->fetchAll(PDO::FETCH_COLUMN);

    $fromStorico = $pdo->query(
        "SELECT DISTINCT ragione_sociale_az FROM storico_distinte
         WHERE ragione_sociale_az != ''
         ORDER BY ragione_sociale_az ASC"
    )->fetchAll(PDO::FETCH_COLUMN);

    $aziendeList = array_values(array_unique(array_merge($fromProfili, $fromStorico)));
    sort($aziendeList);
} catch (Throwable) {}

// ── Query distinte ────────────────────────────────────────────────────────────
$where  = [];
$params = [];
if ($filtroDal !== '') {
    $where[]         = 'mese >= :dal';
    $params[':dal']  = $filtroDal;
}
if ($filtroAl !== '') {
    $where[]         = 'mese <= :al';
    $params[':al']   = $filtroAl;
}
if ($filtroTipo !== '') {
    $where[]          = 'tipo = :tipo';
    $params[':tipo']  = $filtroTipo;
}
if ($filtroAz !== '') {
    $where[]          = 'ragione_sociale_az = :az';
    $params[':az']    = $filtroAz;
}

$sql = 'SELECT * FROM storico_distinte';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY data_esecuzione DESC, id DESC';

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $distinte = $stmt->fetchAll();
} catch (Throwable) {
    $distinte = [];
}

// ── Carica tutte le righe delle distinte trovate in un'unica query ────────────
$righePerDistinta = [];
if (!empty($distinte)) {
    $ids          = array_column($distinte, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    try {
        $stmtR = $pdo->prepare(
            "SELECT * FROM storico_righe
             WHERE distinta_id IN ($placeholders)
             ORDER BY distinta_id, CAST(matr AS UNSIGNED), matr"
        );
        $stmtR->execute($ids);
        foreach ($stmtR->fetchAll() as $r) {
            $righePerDistinta[(int)$r['distinta_id']][] = $r;
        }
    } catch (Throwable) {}
}

// ── Legge eventuali errori di salvataggio dal log (solo admin) ───────────────
$erroriStorico = '';
if (isAdmin()) {
    $logFile = __DIR__ . '/tmp/storico_errors.log';
    if (file_exists($logFile) && filesize($logFile) > 0) {
        $lines = array_slice(file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), -5);
        $erroriStorico = implode("\n", $lines);
    }
}

// ── Helper: nome mese in italiano ────────────────────────────────────────────
function meseItaliano(string $mese): string
{
    static $nomi = [
        '01' => 'Gennaio',  '02' => 'Febbraio', '03' => 'Marzo',
        '04' => 'Aprile',   '05' => 'Maggio',   '06' => 'Giugno',
        '07' => 'Luglio',   '08' => 'Agosto',   '09' => 'Settembre',
        '10' => 'Ottobre',  '11' => 'Novembre', '12' => 'Dicembre',
    ];
    $parts = explode('-', $mese);
    $y = $parts[0] ?? '';
    $m = $parts[1] ?? '';
    return ($nomi[$m] ?? $m) . ' ' . $y;
}

function formatEurPhp(float $v): string
{
    return number_format($v, 2, ',', '.');
}

// ── Azione AJAX: elimina distinta ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'elimina_distinta') {
    header('Content-Type: application/json; charset=utf-8');
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verifyCsrf($token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Token CSRF non valido.']);
        exit;
    }
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'ID distinta non valido.']);
        exit;
    }
    try {
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM storico_righe WHERE distinta_id = ?")->execute([$id]);
        $stmt = $pdo->prepare("DELETE FROM storico_distinte WHERE id = ?");
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Distinta non trovata.']);
            exit;
        }
        $pdo->commit();
        logActivity('elimina_distinta', "ID $id");
        echo json_encode(['ok' => true]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Errore interno: ' . $e->getMessage()]);
    }
    exit;
}

$userEmail = $_SESSION['user_email'] ?? 'Utente';
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= csrfMeta() ?>
<title>Storico Pagamenti — SEPA CBI · Connexia</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --green:#FF6B35;--green2:#FF8C61;--green3:#fff8f5;--green-dark:#E55A28;
  --red:#c62828;--amber:#e65100;
  --navy:#004E89;--gray:#f8fafc;--border:#e2e8f0;
  --white:#fff;--mono:'IBM Plex Mono',monospace;
  --shadow:0 2px 12px rgba(0,0,0,.08);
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
.page{max-width:1100px;margin:0 auto;padding:28px 20px 80px}

/* ── PAGE HEADER ── */
.page-header{margin-bottom:24px}
.page-header h1{font-size:20px;font-weight:700;color:var(--green-dark)}
.page-header p{font-size:12px;color:#888;margin-top:4px}

/* ── FILTRI ── */
.filtri-card{background:var(--white);border:1px solid var(--border);border-radius:10px;
  padding:18px 22px;margin-bottom:24px;box-shadow:var(--shadow)}
.filtri-form{display:flex;align-items:flex-end;gap:14px;flex-wrap:wrap}
.filtri-field{display:flex;flex-direction:column;gap:5px}
.filtri-field label{font-size:11px;font-weight:600;color:#666;text-transform:uppercase;letter-spacing:.04em}
.filtri-field select,
.filtri-field input{padding:8px 12px;border:1px solid var(--border);border-radius:6px;
  font-family:inherit;font-size:13px;color:var(--navy);background:var(--white);min-width:160px}
.filtri-field select:focus,
.filtri-field input:focus{outline:none;border-color:var(--green);box-shadow:0 0 0 2px rgba(46,123,50,.15)}
.btn-filtri{padding:9px 18px;border-radius:6px;font-family:inherit;font-size:13px;
  font-weight:600;cursor:pointer;border:none;background:var(--green);color:var(--white);
  transition:background .15s;align-self:flex-end}
.btn-filtri:hover{background:var(--green2)}
.btn-reset{padding:9px 14px;border-radius:6px;font-family:inherit;font-size:13px;
  font-weight:600;cursor:pointer;border:1px solid var(--border);background:var(--white);
  color:#666;transition:all .15s;align-self:flex-end;text-decoration:none;display:inline-flex;align-items:center}
.btn-reset:hover{border-color:#aaa;color:var(--navy)}

/* ── BADGE TIPO ── */
.badge{display:inline-block;font-size:11px;font-weight:700;padding:2px 8px;border-radius:4px;letter-spacing:.03em}
.badge-stip{background:#e8f5e9;color:#2e7b32;border:1px solid #a5d6a7}
.badge-boni{background:#e3f2fd;color:#1565c0;border:1px solid #90caf9}

/* ── LISTA DISTINTE ── */
.risultati-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:12px}
.risultati-count{font-size:13px;color:#666}
.risultati-count strong{color:var(--navy)}

.distinta-card{background:var(--white);border:1px solid var(--border);border-radius:10px;
  margin-bottom:12px;box-shadow:0 1px 4px rgba(0,0,0,.05);overflow:hidden;transition:box-shadow .15s}
.distinta-card:hover{box-shadow:var(--shadow)}

.distinta-header{display:flex;align-items:center;gap:16px;padding:16px 20px;
  cursor:pointer;user-select:none;transition:background .12s}
.distinta-header:hover{background:#f8faf8}
.distinta-toggle{font-size:16px;color:var(--green);transition:transform .2s;flex-shrink:0;width:20px;text-align:center}
.distinta-toggle.open{transform:rotate(90deg)}

.distinta-info{flex:1;display:flex;align-items:center;gap:20px;flex-wrap:wrap}
.distinta-mese{font-size:14px;font-weight:700;color:var(--navy);min-width:130px}
.distinta-az{font-size:13px;color:#444;font-weight:600;flex:1;min-width:160px}
.distinta-stats{display:flex;gap:20px;align-items:center;margin-left:auto}
.distinta-stat{text-align:right}
.distinta-stat .val{font-size:15px;font-weight:700;color:var(--navy)}
.distinta-stat .lbl{font-size:10px;color:#888;text-transform:uppercase;letter-spacing:.04em}
.distinta-meta{font-size:11px;color:#999;padding-top:2px}

/* ── DETTAGLIO RIGHE ── */
.distinta-body{display:none;border-top:1px solid var(--border);padding:0}
.distinta-body.open{display:block}
.distinta-body-inner{padding:16px 20px}
.distinta-info-row{display:flex;gap:24px;flex-wrap:wrap;margin-bottom:14px;
  font-size:12px;color:#666;padding:10px 14px;background:var(--gray);border-radius:6px}
.distinta-info-row span strong{color:var(--navy)}

.righe-tbl{width:100%;border-collapse:collapse;font-size:13px}
.righe-tbl th{text-align:left;padding:8px 10px;font-size:11px;font-weight:700;
  color:#666;text-transform:uppercase;letter-spacing:.04em;border-bottom:2px solid var(--border);
  white-space:nowrap}
.righe-tbl td{padding:8px 10px;border-bottom:1px solid #f0f0f0;vertical-align:middle}
.righe-tbl tr:last-child td{border-bottom:none}
.righe-tbl tr:hover td{background:#fafcfa}
.righe-tbl .matr{font-family:var(--mono);font-size:12px;color:#555;width:80px}
.righe-tbl .importo{text-align:right;font-weight:700;font-family:var(--mono);
  color:var(--green-dark);width:120px}
.righe-tbl .causale-col{font-size:12px;color:#555;max-width:200px}
.righe-tfoot td{padding:10px;font-weight:700;border-top:2px solid var(--border);
  background:#f8faf8;text-align:right;font-family:var(--mono);color:var(--green-dark)}
.righe-tfoot .tot-label{text-align:left;font-family:inherit;color:var(--navy);font-size:12px}

/* ── EXPORT BUTTONS ── */
.btn-export{display:inline-flex;align-items:center;gap:5px;padding:7px 14px;
  border-radius:6px;font-family:inherit;font-size:12px;font-weight:600;
  cursor:pointer;border:1px solid;text-decoration:none;transition:all .15s}
.btn-excel{background:#fff;color:#217346;border-color:#217346}
.btn-excel:hover{background:#e8f5e9}
.btn-pdf{background:#fff;color:#c62828;border-color:#c62828}
.btn-pdf:hover{background:#ffebee}
.export-group{display:flex;gap:8px}
.btn-export-sm{padding:5px 10px;font-size:11px;gap:3px}
.distinta-export{display:flex;gap:6px;flex-shrink:0;margin-left:12px}

/* ── TASTO ELIMINA ── */
.btn-delete{display:inline-flex;align-items:center;gap:3px;padding:5px 10px;
  border-radius:6px;font-family:inherit;font-size:11px;font-weight:600;
  cursor:pointer;border:1px solid #e57373;background:#fff;color:#c62828;
  transition:all .15s;line-height:1}
.btn-delete:hover{background:#ffebee;border-color:#c62828}

/* ── TASTO RIUSA ── */
.btn-riusa{display:inline-flex;align-items:center;gap:3px;padding:5px 10px;
  border-radius:6px;font-family:inherit;font-size:11px;font-weight:600;
  cursor:pointer;border:1px solid #a5d6a7;background:#fff;color:var(--green);
  transition:all .15s;line-height:1}
.btn-riusa:hover{background:var(--green3);border-color:var(--green)}

/* ── MODALE CONFERMA ELIMINAZIONE ── */
.del-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);
  z-index:1000;align-items:center;justify-content:center}
.del-overlay.open{display:flex}
.del-modal{background:#fff;border-radius:12px;padding:30px 28px;max-width:440px;width:90%;
  box-shadow:0 8px 40px rgba(0,0,0,.18);animation:fadeUp .18s ease}
@keyframes fadeUp{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}
.del-modal h3{font-size:17px;font-weight:700;color:#c62828;margin-bottom:6px}
.del-modal p{font-size:13px;color:#444;line-height:1.55;margin-bottom:4px}
.del-distinta-info{background:#fff3e0;border:1px solid #ffb74d;border-radius:7px;
  padding:11px 14px;margin:14px 0;font-size:12px;color:#555;line-height:1.7}
.del-distinta-info strong{color:var(--navy)}
.del-check-row{display:flex;align-items:flex-start;gap:10px;
  margin:16px 0 20px;padding:12px 14px;background:#ffebee;border-radius:7px;
  border:1px solid #ef9a9a;cursor:pointer}
.del-check-row input[type=checkbox]{margin-top:2px;width:16px;height:16px;
  accent-color:#c62828;cursor:pointer;flex-shrink:0}
.del-check-row label{font-size:13px;color:#c62828;font-weight:600;cursor:pointer;line-height:1.4}
.del-actions{display:flex;gap:10px;justify-content:flex-end}
.btn-annulla{padding:9px 18px;border-radius:6px;font-family:inherit;font-size:13px;
  font-weight:600;cursor:pointer;border:1px solid var(--border);background:#fff;color:#555;transition:all .15s}
.btn-annulla:hover{border-color:#aaa;color:var(--navy)}
.btn-conferma-del{padding:9px 20px;border-radius:6px;font-family:inherit;font-size:13px;
  font-weight:700;cursor:pointer;border:none;background:#c62828;color:#fff;
  transition:background .15s;opacity:.4;pointer-events:none}
.btn-conferma-del.active{opacity:1;pointer-events:auto}
.btn-conferma-del.active:hover{background:#b71c1c}

/* ── EMPTY STATE ── */
.empty-state{text-align:center;padding:60px 20px;color:#888}
.empty-icon{font-size:48px;margin-bottom:16px}
.empty-state h3{font-size:16px;font-weight:600;color:#555;margin-bottom:8px}
.empty-state p{font-size:13px}

/* ── FOOTER ── */
footer{text-align:center;padding:24px 20px;font-size:11px;color:#aaa;border-top:1px solid var(--border);margin-top:40px}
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
    <?php if (isAdmin()): ?>
    <a href="utenti.php">🔐 Utenti</a>
    <a href="log.php">📜 Log</a>
    <?php endif; ?>
    <a href="storico.php" class="active">📋 Storico</a>
    <a href="cambia_password.php">🔑 Password</a>
    <span class="nav-user">👤 <?= h($userEmail) ?></span>
    <a href="logout.php" class="logout">Esci</a>
  </nav>
</div>

<div class="page">

  <div class="page-header">
    <h1>📋 Storico Pagamenti</h1>
    <p>Visualizza le distinte SEPA generate — filtra per mese, tipo o azienda.</p>
  </div>

  <?php if ($erroriStorico !== ''): ?>
  <div style="background:#fff3e0;border:1px solid #ffb74d;border-radius:8px;padding:14px 18px;margin-bottom:20px;font-size:12px">
    <strong style="color:#e65100">⚠️ Errori recenti nel salvataggio storico (visibile solo agli admin):</strong>
    <pre style="margin-top:8px;font-size:11px;color:#555;white-space:pre-wrap;word-break:break-all"><?= h($erroriStorico) ?></pre>
    <a href="storico.php?clear_log=1" style="font-size:11px;color:#e65100">Cancella log</a>
  </div>
  <?php endif; ?>

  <!-- ── FILTRI ── -->
  <div class="filtri-card">
    <form method="get" action="storico.php" class="filtri-form">
      <div class="filtri-field">
        <label>Dal mese</label>
        <select name="dal">
          <option value="">Inizio</option>
          <?php foreach (array_reverse($mesiDisp) as $m): ?>
          <option value="<?= h($m) ?>" <?= $filtroDal === $m ? 'selected' : '' ?>>
            <?= h(meseItaliano($m)) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="filtri-field">
        <label>Al mese</label>
        <select name="al">
          <option value="">Fine</option>
          <?php foreach ($mesiDisp as $m): ?>
          <option value="<?= h($m) ?>" <?= $filtroAl === $m ? 'selected' : '' ?>>
            <?= h(meseItaliano($m)) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="filtri-field">
        <label>Tipo</label>
        <select name="tipo">
          <option value="" <?= $filtroTipo === '' ? 'selected' : '' ?>>Tutti</option>
          <option value="STIP" <?= $filtroTipo === 'STIP' ? 'selected' : '' ?>>👥 Stipendi</option>
          <option value="BONI" <?= $filtroTipo === 'BONI' ? 'selected' : '' ?>>🏢 Bonifici</option>
        </select>
      </div>
      <div class="filtri-field">
        <label>Azienda</label>
        <select name="az" style="min-width:220px">
          <option value="">Tutte le aziende</option>
          <?php foreach ($aziendeList as $az): ?>
          <option value="<?= h($az) ?>" <?= $filtroAz === $az ? 'selected' : '' ?>>
            <?= h($az) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn-filtri">🔍 Filtra</button>
      <?php if ($filtroDal !== '' || $filtroAl !== '' || $filtroTipo !== '' || $filtroAz !== ''): ?>
      <a href="storico.php" class="btn-reset">✕ Azzera</a>
      <?php endif; ?>
    </form>
  </div>

  <!-- ── RISULTATI ── -->
  <div class="risultati-header">
    <div class="risultati-count">
      <?php if (empty($distinte)): ?>
        Nessuna distinta trovata
      <?php else: ?>
        <strong><?= count($distinte) ?></strong>
        distint<?= count($distinte) === 1 ? 'a' : 'e' ?> trovat<?= count($distinte) === 1 ? 'a' : 'e' ?>
      <?php endif; ?>
    </div>
  </div>

  <?php if (empty($distinte)): ?>
  <div class="empty-state">
    <div class="empty-icon">📭</div>
    <h3><?= ($filtroDal || $filtroAl || $filtroTipo || $filtroAz) ? 'Nessun risultato per i filtri selezionati' : 'Nessuna distinta ancora salvata' ?></h3>
    <p><?= ($filtroDal || $filtroAl || $filtroTipo || $filtroAz)
        ? 'Prova a modificare o azzerare i filtri.'
        : 'Le distinte verranno salvate automaticamente dopo ogni generazione XML.' ?></p>
  </div>
  <?php else: ?>

  <?php foreach ($distinte as $d):
    $did   = (int)$d['id'];
    $righe = $righePerDistinta[$did] ?? [];
    $isBoni = $d['tipo'] === 'BONI';
    $dataFmt = date('d/m/Y', strtotime($d['data_esecuzione']));
    $createdFmt = date('d/m/Y H:i', strtotime($d['created_at']));
  ?>
  <div class="distinta-card">
    <div class="distinta-header" onclick="toggleDistinta(<?= $did ?>)">
      <span class="distinta-toggle" id="toggle-<?= $did ?>">▶</span>
      <div class="distinta-info">
        <div>
          <div class="distinta-mese"><?= h(meseItaliano($d['mese'])) ?></div>
          <div class="distinta-meta">Esecuzione: <?= h($dataFmt) ?> · Generata: <?= h($createdFmt) ?></div>
        </div>
        <div>
          <?php if ($isBoni): ?>
          <span class="badge badge-boni">🏢 Bonifici</span>
          <?php else: ?>
          <span class="badge badge-stip">👥 Stipendi</span>
          <?php endif; ?>
          <div class="distinta-meta" style="margin-top:4px">
            Codice: <?= h($d['causale']) ?>
            <?php if (!empty($d['descr'])): ?> 
              — <?= $isBoni ? 'Causale base (da Step 1): ' : 'Causale: ' ?><strong><?= h($d['descr']) ?></strong>
            <?php endif; ?>
          </div>
        </div>
        <div class="distinta-az"><?= h($d['ragione_sociale_az']) ?></div>
        <div class="distinta-stats">
          <div class="distinta-stat">
            <div class="val"><?= (int)$d['n_transazioni'] ?></div>
            <div class="lbl"><?= $isBoni ? 'Bonifici' : 'Dipendenti' ?></div>
          </div>
          <div class="distinta-stat">
            <div class="val">€ <?= h(formatEurPhp((float)$d['totale'])) ?></div>
            <div class="lbl">Totale</div>
          </div>
        </div>
      </div>
      <div class="distinta-export" onclick="event.stopPropagation()">
        <a href="storico_export.php?format=excel&id=<?= $did ?>"
           class="btn-export btn-excel btn-export-sm" title="Scarica in Excel">
          📊 Excel
        </a>
        <a href="storico_export.php?format=pdf&id=<?= $did ?>"
           class="btn-export btn-pdf btn-export-sm" title="Scarica PDF">
          📄 PDF
        </a>
        <?php if (!empty($righe)):
          $causaliMap = [];
          foreach ($righe as $r) { $causaliMap[$r['matr']] = $r['causale'] ?? ''; }
          $riusaJson = htmlspecialchars(json_encode([
            'tipo'    => $d['tipo'],
            'matrs'   => array_column($righe, 'matr'),
            'causali' => $causaliMap,
          ]), ENT_QUOTES, 'UTF-8');
        ?>
        <button class="btn-riusa"
                data-riusa="<?= $riusaJson ?>"
                onclick="riusaDistinta(this.dataset.riusa)"
                title="Riusa in Step 3 con importi a 0">
          ♻️ Riusa
        </button>
        <?php endif; ?>
        <button class="btn-delete"
                onclick="apriModaleElimina(<?= $did ?>,
                  '<?= addslashes(meseItaliano($d['mese'])) ?>',
                  '<?= addslashes(h($d['ragione_sociale_az'])) ?>',
                  '<?= addslashes(h(formatEurPhp((float)$d['totale']))) ?>',
                  <?= (int)$d['n_transazioni'] ?>)"
                title="Elimina questa distinta">
          🗑 Elimina
        </button>
      </div>
    </div>

    <div class="distinta-body" id="body-<?= $did ?>">
      <div class="distinta-body-inner">
        <div class="distinta-info-row">
          <span>Operatore: <strong><?= h($d['user_email']) ?></strong></span>
          <span>Data esecuzione: <strong><?= h($dataFmt) ?></strong></span>
          <span>Tipo: <strong><?= $isBoni ? 'Bonifici Fornitori' : 'Stipendi Dipendenti' ?></strong></span>
          <?php if (!empty($d['descr'])): ?>
          <span>Causale: <strong><?= h($d['descr']) ?></strong></span>
          <?php endif; ?>
          <span>Totale righe: <strong><?= count($righe) ?></strong></span>
        </div>

        <?php if (empty($righe)): ?>
        <p style="color:#999;font-size:13px;text-align:center;padding:20px">
          Nessuna riga disponibile per questa distinta.
        </p>
        <?php else: ?>
        <table class="righe-tbl">
          <thead>
            <tr>
              <th class="matr">Matr.</th>
              <th>Ragione Sociale</th>
              <th style="text-align:right">Importo</th>
              <?php if ($isBoni): ?><th>Causale</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($righe as $r): ?>
            <tr>
              <td class="matr"><?= h($r['matr']) ?></td>
              <td><?= h($r['ragione_sociale']) ?></td>
              <td class="importo">€ <?= h(formatEurPhp((float)$r['importo'])) ?></td>
              <?php if ($isBoni): ?>
              <td class="causale-col"><?= h($r['causale'] !== '' ? $r['causale'] : $d['descr']) ?></td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <tfoot class="righe-tfoot">
            <tr>
              <td class="tot-label" colspan="<?= $isBoni ? 2 : 2 ?>">
                TOTALE — <?= count($righe) ?> pagament<?= count($righe) === 1 ? 'o' : 'i' ?>
              </td>
              <td>€ <?= h(formatEurPhp((float)$d['totale'])) ?></td>
              <?php if ($isBoni): ?><td></td><?php endif; ?>
            </tr>
          </tfoot>
        </table>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>

</div><!-- /page -->

<footer>
  <span>SEPA CBI Generator · CBIPaymentRequest 00.04.01</span>
  <span>Connexia — Elaborazione dati su server locale · Nessun dato trasmesso a terzi</span>
</footer>

<!-- ── MODALE ELIMINAZIONE DISTINTA ── -->
<div class="del-overlay" id="del-overlay" onclick="chiudiModaleElimina()">
  <div class="del-modal" onclick="event.stopPropagation()">
    <h3>🗑 Elimina distinta</h3>
    <p>Stai per eliminare definitivamente la seguente distinta e tutte le sue righe.</p>
    <div class="del-distinta-info" id="del-info"></div>
    <div class="del-check-row">
      <input type="checkbox" id="del-check" onchange="aggiornaBottoneElimina()">
      <label for="del-check">Confermo l'eliminazione definitiva — questa operazione non è reversibile</label>
    </div>
    <div class="del-actions">
      <button class="btn-annulla" onclick="chiudiModaleElimina()">Annulla</button>
      <button class="btn-conferma-del" id="btn-conferma-del" onclick="confermaElimina()">
        🗑 Elimina definitivamente
      </button>
    </div>
  </div>
</div>

<script>
const CSRF = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
let delDistintaId = null;

function toggleDistinta(id) {
  const body   = document.getElementById('body-'   + id);
  const toggle = document.getElementById('toggle-' + id);
  const isOpen = body.classList.contains('open');
  body.classList.toggle('open', !isOpen);
  toggle.classList.toggle('open', !isOpen);
}

function apriModaleElimina(id, mese, azienda, totale, nTx) {
  delDistintaId = id;
  document.getElementById('del-info').innerHTML =
    `<strong>Mese:</strong> ${mese}<br>` +
    `<strong>Azienda:</strong> ${azienda}<br>` +
    `<strong>Transazioni:</strong> ${nTx}<br>` +
    `<strong>Totale:</strong> € ${totale}`;
  document.getElementById('del-check').checked = false;
  document.getElementById('btn-conferma-del').classList.remove('active');
  document.getElementById('del-overlay').classList.add('open');
}

function chiudiModaleElimina() {
  document.getElementById('del-overlay').classList.remove('open');
  delDistintaId = null;
}

function toggleDelCheck() {
  const cb = document.getElementById('del-check');
  cb.checked = !cb.checked;
  aggiornaBottoneElimina();
}

function aggiornaBottoneElimina() {
  const checked = document.getElementById('del-check').checked;
  document.getElementById('btn-conferma-del').classList.toggle('active', checked);
}

function riusaDistinta(dataJson) {
  let data;
  try { data = JSON.parse(dataJson); } catch(e) { return; }
  if (!data.matrs || data.matrs.length === 0) {
    alert('Questa distinta non ha righe salvate.');
    return;
  }
  sessionStorage.setItem('riusa_distinta', dataJson);
  window.location.href = 'index.php';
}

async function confermaElimina() {
  if (!delDistintaId) return;
  if (!document.getElementById('del-check').checked) return;

  const btn = document.getElementById('btn-conferma-del');
  btn.textContent = 'Eliminazione…';
  btn.classList.remove('active');

  try {
    const fd = new FormData();
    fd.append('action',     'elimina_distinta');
    fd.append('csrf_token', CSRF);
    fd.append('id',         delDistintaId);

    const res = await fetch('storico.php', {
      method: 'POST', body: fd, credentials: 'same-origin'
    }).then(r => r.json());

    if (res.ok) {
      // Rimuove la card dalla pagina senza ricaricare
      const card = document.querySelector(`.distinta-card:has(#body-${delDistintaId})`);
      if (card) card.remove();
      chiudiModaleElimina();
    } else {
      alert('❌ Errore: ' + (res.error ?? 'Impossibile eliminare la distinta.'));
      btn.textContent = '🗑 Elimina definitivamente';
      btn.classList.add('active');
    }
  } catch (e) {
    alert('❌ Errore di rete. Riprovare.');
    btn.textContent = '🗑 Elimina definitivamente';
    btn.classList.add('active');
  }
}
</script>

</body>
</html>

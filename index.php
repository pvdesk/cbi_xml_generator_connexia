<?php
/**
 * index.php — Interfaccia principale SEPA CBI Generator
 * Wizard a 4 step per la generazione del file XML SEPA CBI 00.04.01
 *
 * Step 1: Parametri aziendali (CUC, IBAN, ABI, data, ecc.)
 * Step 2: Verifica anagrafica dipendenti (caricata dal database)
 * Step 3: Importi mensili (CSV o inserimento manuale)
 * Step 4: Riepilogo e generazione XML → download
 */
declare(strict_types=1);

// ── Autenticazione obbligatoria ───────────────────────────────────
require_once __DIR__ . '/db.php';
requireLogin();

// ── Conta dipendenti e fornitori (usati per Step 2) ──────────────
$nDipendenti = 0;
$nFornitori  = 0;
try {
    $nDipendenti = (int)getDb()->query("SELECT COUNT(*) FROM dipendenti")->fetchColumn();
} catch (Throwable) {}
try {
    migraFornitori(getDb());
    $nFornitori = (int)getDb()->query("SELECT COUNT(*) FROM fornitori")->fetchColumn();
} catch (Throwable) {}

$userEmail = $_SESSION['user_email'] ?? 'Utente';
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= csrfMeta() ?>
<title>SEPA CBI Generator — Connexia</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<?php require_once __DIR__ . '/inc/index_style.php'; ?>
</head>
<body>

<?php
$assetPath = str_contains($_SERVER['SCRIPT_NAME'], '/public/') ? '../' : '';
?>

<div class="green-bar"></div>

<!-- ── TOPBAR ────────────────────────────────────────────────────── -->
<div class="topbar">
  <img src="<?= $assetPath ?>assets/images/logo_connexia.png"
       alt="Connexia"
       onerror="this.style.display='none';document.getElementById('logo-txt').style.display='block'">
  <div id="logo-txt" class="topbar-logo-txt">CONNEXIA</div>
  <div class="topbar-divider"></div>
  <span class="topbar-title">SEPA CBI Generator</span>
  <nav class="topbar-nav">
    <a href="anagrafica.php">👥 Dipendenti</a>
    <a href="anagrafica_fornitori.php">🏢 Fornitori</a>
    <?php if (isAdmin()): ?>
    <a href="utenti.php">🔐 Utenti</a>
    <a href="log.php">📜 Log</a>
    <?php endif; ?>
    <a href="storico.php">📋 Storico</a>
    <a href="cambia_password.php">🔑 Password</a>
    <span class="nav-user">👤 <?= htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8') ?></span>
    <a href="logout.php" class="logout">Esci</a>
  </nav>
</div>

<!-- ── NAVIGAZIONE STEP (sticky) ─────────────────────────────────── -->
<div class="step-nav">
  <div class="step-nav-inner">
    <button class="snav-btn active" data-step="1" onclick="goStep(1)">
      <span class="snav-num">1</span>
      <span class="snav-lbl">Parametri Aziendali</span>
    </button>
    <span class="snav-sep">›</span>
    <button class="snav-btn" data-step="2" onclick="goStep(2)">
      <span class="snav-num">2</span>
      <span class="snav-lbl">Anagrafica DB</span>
    </button>
    <span class="snav-sep">›</span>
    <button class="snav-btn" data-step="3" onclick="goStep(3)">
      <span class="snav-num">3</span>
      <span class="snav-lbl">Importi</span>
    </button>
    <span class="snav-sep">›</span>
    <button class="snav-btn" data-step="4" onclick="goStep(4)">
      <span class="snav-num">4</span>
      <span class="snav-lbl">Genera XML</span>
    </button>
  </div>
</div>

<div class="page">

  <?php require_once __DIR__ . '/inc/step1.php'; ?>
  <?php require_once __DIR__ . '/inc/step2.php'; ?>
  <?php require_once __DIR__ . '/inc/step3.php'; ?>
  <?php require_once __DIR__ . '/inc/step4.php'; ?>

</div><!-- /page -->

<footer>
  <span>SEPA CBI Generator · CBIPaymentRequest 00.04.01</span>
  <span>Connexia — Elaborazione dati su server locale · Nessun dato trasmesso a terzi</span>
</footer>

<?php require_once __DIR__ . '/inc/modals.php'; ?>
<?php require_once __DIR__ . '/inc/index_script.php'; ?>

</body>
</html>

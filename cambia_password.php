<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
requireLogin();

$userEmail = $_SESSION['user_email'] ?? '';
$userId    = (int)($_SESSION['user_id'] ?? 0);
$isAdm     = isAdmin();

$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Richiesta non valida. Ricaricare la pagina.';
    } else {

    $current  = $_POST['current_password'] ?? '';
    $new1     = $_POST['new_password'] ?? '';
    $new2     = $_POST['new_password2'] ?? '';

    if ($current === '' || $new1 === '' || $new2 === '') {
        $error = 'Compila tutti i campi.';
    } elseif ($new1 !== $new2) {
        $error = 'Le due password non coincidono.';
    } elseif (strlen($new1) < 8) {
        $error = 'La nuova password deve essere di almeno 8 caratteri.';
    } else {
        try {
            $pdo  = getDb();
            $stmt = $pdo->prepare("SELECT password_hash FROM utenti WHERE id = ? LIMIT 1");
            $stmt->execute([$userId]);
            $row  = $stmt->fetch();

            if (!$row || !password_verify($current, $row['password_hash'])) {
                $error = 'Password attuale non corretta.';
            } else {
                $newHash = password_hash($new1, PASSWORD_BCRYPT, ['cost' => 12]);
                $pdo->prepare("UPDATE utenti SET password_hash = ? WHERE id = ?")
                    ->execute([$newHash, $userId]);
                logActivity('password_changed', 'Password modificata');
                $success = 'Password aggiornata con successo.';
            }
        } catch (Throwable $e) {
            error_log('[SEPA-PWD] ' . $e->getMessage());
            $error = 'Errore interno. Riprovare.';
        }
    }
    } // end else (CSRF ok)
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= csrfMeta() ?>
<title>Cambia Password — SEPA CBI · Connexia</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --green:#FF6B35;--green2:#FF8C61;--green3:#fff8f5;--green-dark:#E55A28;
  --red:#c62828;--gray:#f8fafc;--border:#e2e8f0;--white:#fff;
  --shadow:0 2px 12px rgba(0,0,0,.08)
}
html{font-family:'Poppins',sans-serif;background:var(--gray);color:#1a1a2e;font-size:14px}

.green-bar{height:3px;background:linear-gradient(90deg,var(--green-dark),var(--green2))}

.topbar{background:var(--white);border-bottom:1px solid var(--border);
  display:flex;align-items:center;padding:0 24px;height:60px;gap:16px;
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

.page{max-width:480px;margin:40px auto;padding:0 20px 60px}

.card{background:var(--white);border:1px solid var(--border);border-radius:10px;
  padding:32px;box-shadow:var(--shadow)}
.card h1{font-size:18px;font-weight:700;color:var(--green-dark);margin-bottom:4px}
.card .subtitle{font-size:12px;color:#888;margin-bottom:28px}

.field{display:flex;flex-direction:column;gap:6px;margin-bottom:20px}
label{font-size:11px;font-weight:700;color:#666;text-transform:uppercase;letter-spacing:.06em}
input[type=password]{width:100%;padding:10px 13px;border:1px solid var(--border);
  border-radius:6px;font-family:inherit;font-size:14px;outline:none;transition:border-color .15s}
input[type=password]:focus{border-color:var(--green);box-shadow:0 0 0 3px rgba(46,123,50,.1)}

.btn-submit{width:100%;padding:12px;background:var(--green);color:var(--white);
  border:none;border-radius:6px;font-family:inherit;font-size:14px;font-weight:700;
  cursor:pointer;transition:background .15s;margin-top:4px}
.btn-submit:hover{background:var(--green2)}

.alert{padding:12px 16px;border-radius:6px;font-size:13px;margin-bottom:20px}
.alert-ok {background:#e8f5e9;border:1px solid #a5d6a7;color:var(--green-dark)}
.alert-err{background:#ffebee;border:1px solid #ef9a9a;color:var(--red)}

.hint{font-size:11px;color:#999;margin-top:4px}

@media(max-width:480px){.page{margin-top:16px}.card{padding:22px}}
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
  <span class="topbar-title">Cambia Password</span>
  <nav class="topbar-nav">
    <a href="index.php">⬅ Home</a>
    <?php if ($isAdm): ?>
    <a href="utenti.php">🔐 Utenti</a>
    <a href="log.php">📜 Log</a>
    <?php endif; ?>
    <a href="logout.php" class="logout">Esci</a>
  </nav>
</div>

<div class="page">
  <div class="card">
    <h1>🔑 Cambia Password</h1>
    <p class="subtitle">Account: <?= h($userEmail) ?></p>

    <?php if ($success): ?>
    <div class="alert alert-ok">✅ <?= h($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-err">⚠️ <?= h($error) ?></div>
    <?php endif; ?>

    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">

      <div class="field">
        <label for="cp">Password attuale</label>
        <input type="password" id="cp" name="current_password"
               placeholder="••••••••" required autocomplete="current-password">
      </div>

      <div class="field">
        <label for="np1">Nuova password</label>
        <input type="password" id="np1" name="new_password"
               placeholder="••••••••" required autocomplete="new-password"
               minlength="8">
        <span class="hint">Minimo 8 caratteri</span>
      </div>

      <div class="field">
        <label for="np2">Conferma nuova password</label>
        <input type="password" id="np2" name="new_password2"
               placeholder="••••••••" required autocomplete="new-password">
      </div>

      <button type="submit" class="btn-submit">Aggiorna password</button>
    </form>
  </div>
</div>

<script>
document.querySelector('form').addEventListener('submit', function(e) {
  const p1 = document.getElementById('np1').value;
  const p2 = document.getElementById('np2').value;
  if (p1 !== p2) {
    e.preventDefault();
    alert('Le due password non coincidono.');
  }
});
</script>
</body>
</html>

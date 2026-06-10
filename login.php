<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

// Aggiunge colonne nome/attivo se installazione precedente
migraUtenti(getDb());

startSecureSession();

// Già loggato → redirect
if (!empty($_SESSION['logged_in'])) {
    header('Location: index.php');
    exit;
}

$error   = '';
$timeout = !empty($_GET['timeout']);

// ── Gestione POST ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    // Rate limiting
    if (!checkLoginRateLimit()) {
        $error = 'Troppi tentativi falliti. Riprova tra 15 minuti.';
        logActivity('login_bloccato', "Accesso bloccato per troppi tentativi", $email);
    } elseif (empty($email) || empty($pass)) {
        $error = 'Inserisci email e password.';
        recordLoginAttempt();
    } else {
        try {
            $pdo  = getDb();
            $stmt = $pdo->prepare(
                "SELECT id, email, nome, ruolo, password_hash, attivo FROM utenti WHERE email = ? LIMIT 1"
            );
            $stmt->execute([strtolower($email)]);
            $user = $stmt->fetch();

            if ($user && password_verify($pass, $user['password_hash'])) {
                if (!(bool)$user['attivo']) {
                    $error = 'Account disabilitato. Contattare l\'amministratore.';
                    logActivity('login_bloccato', "Account disabilitato", $email);
                } else {
                    // Login OK
                    resetLoginAttempts();
                    session_regenerate_id(true);   // Previene session fixation
                    $_SESSION['logged_in']     = true;
                    $_SESSION['user_id']       = $user['id'];
                    $_SESSION['user_email']    = $user['email'];
                    $_SESSION['user_nome']     = $user['nome'];
                    $_SESSION['user_ruolo']    = $user['ruolo'];
                    $_SESSION['last_activity'] = time();
                    logActivity('login_ok', 'Login effettuato', $user['email']);
                    header('Location: index.php');
                    exit;
                }
            } else {
                $error = 'Email o password non corretti.';
                recordLoginAttempt();
                logActivity('login_fallito', "Tentativo fallito", $email);
            }
        } catch (Throwable $e) {
            error_log('[SEPA-LOGIN] ' . $e->getMessage());
            $error = 'Errore interno. Riprovare.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Accesso — SEPA CBI Generator · Connexia</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
/* ── RESET ──────────────────────────────────────────────────────── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

:root {
  --green:      #FF6B35;   /* Arancione primario Connexia */
  --green2:     #FF8C61;   /* Arancione chiaro */
  --green3:     #fff8f5;   /* Sfondo arancione chiarissimo */
  --green-dark: #E55A28;   /* Arancione scuro */
  --gray-bg:    #f8fafc;
  --border:     #e2e8f0;
  --text:       #1e293b;
  --text2:      #64748b;
  --white:      #ffffff;
  --red:        #c62828;
  --shadow:     0 4px 24px rgba(0,0,0,.10);
}

html, body {
  height: 100%;
  font-family: 'Poppins', sans-serif;
  background: var(--gray-bg);
  color: var(--text);
}

body {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  min-height: 100vh;
  padding: 24px;
}

/* ── CARD ───────────────────────────────────────────────────────── */
.login-card {
  background: var(--white);
  border-radius: 12px;
  box-shadow: var(--shadow);
  width: 100%;
  max-width: 420px;
  overflow: hidden;
}

.card-header {
  background: var(--white);
  padding: 32px 32px 16px;
  text-align: center;
  border-bottom: 1px solid #f0f0f0;
}

.card-header img {
  max-width: 200px;
  height: auto;
  display: block;
  margin: 0 auto 20px;
}

.card-header h1 {
  font-size: 15px;
  font-weight: 600;
  color: var(--green-dark);
  letter-spacing: .02em;
}

.card-header p {
  font-size: 12px;
  color: var(--text2);
  margin-top: 4px;
}

.card-body {
  padding: 28px 32px 32px;
}

/* ── ALERT ──────────────────────────────────────────────────────── */
.alert {
  padding: 10px 14px;
  border-radius: 6px;
  font-size: 13px;
  margin-bottom: 18px;
  display: flex;
  align-items: flex-start;
  gap: 8px;
}
.alert-err  { background: #ffebee; border: 1px solid #ef9a9a; color: var(--red); }
.alert-info { background: var(--green3); border: 1px solid #a5d6a7; color: var(--green-dark); }

/* ── FORM ───────────────────────────────────────────────────────── */
.field {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin-bottom: 18px;
}
label {
  font-size: 12px;
  font-weight: 600;
  color: var(--text2);
  text-transform: uppercase;
  letter-spacing: .06em;
}
input[type=email], input[type=password] {
  padding: 11px 14px;
  border: 1px solid var(--border);
  border-radius: 6px;
  font-family: inherit;
  font-size: 14px;
  color: var(--text);
  background: var(--white);
  width: 100%;
  outline: none;
  transition: border-color .15s, box-shadow .15s;
}
input:focus {
  border-color: var(--green);
  box-shadow: 0 0 0 3px rgba(46,123,50,.12);
}
.pass-wrap { position: relative; }
.pass-wrap input { padding-right: 44px; }
.pass-toggle {
  position: absolute; right: 12px; top: 50%;
  transform: translateY(-50%);
  background: none; border: none;
  cursor: pointer; color: var(--text2);
  font-size: 17px; padding: 0; line-height: 1;
  transition: color .15s;
}
.pass-toggle:hover { color: var(--green); }

.btn-login {
  width: 100%; padding: 12px;
  background: var(--green);
  color: var(--white);
  border: none; border-radius: 6px;
  font-family: inherit; font-size: 14px;
  font-weight: 600; cursor: pointer;
  letter-spacing: .04em;
  transition: background .15s, transform .1s;
  margin-top: 4px;
}
.btn-login:hover  { background: var(--green2); }
.btn-login:active { transform: scale(.98); }

/* ── FOOTER ─────────────────────────────────────────────────────── */
.login-footer {
  margin-top: 24px;
  font-size: 11px;
  color: var(--text2);
  text-align: center;
  line-height: 1.6;
}
.green-bar {
  height: 4px;
  background: linear-gradient(90deg, var(--green-dark), var(--green2));
}
</style>
</head>
<body>

<div class="login-card">
  <div class="green-bar"></div>
  <?php
  $assetPath = str_contains($_SERVER['SCRIPT_NAME'], '/public/') ? '../' : '';
  ?>
  <div class="card-header">
    <img
      src="<?= $assetPath ?>assets/images/logo_connexia.png"
      alt="Connexia"
      onerror="this.style.display='none';document.getElementById('logo-text').style.display='block'">
    <div id="logo-text" style="display:none;font-size:24px;font-weight:700;color:var(--green);letter-spacing:.1em;margin-bottom:16px;">CONNEXIA</div>
    <h1>SEPA CBI Generator</h1>
    <p>Gestione Bonifici &amp; Stipendi — Accesso Riservato</p>
  </div>

  <div class="card-body">

    <?php if ($timeout): ?>
    <div class="alert alert-info">
      ⏱ Sessione scaduta. Effettua nuovamente il login.
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-err">
      ⚠️ <?= h($error) ?>
    </div>
    <?php endif; ?>

    <form method="post" action="login.php" autocomplete="on" novalidate>
      <div class="field">
        <label for="email">Email</label>
        <input type="email" id="email" name="email"
               value="<?= h($_POST['email'] ?? '') ?>"
               placeholder="nome@azienda.it"
               required autocomplete="username">
      </div>

      <div class="field">
        <label for="password">Password</label>
        <div class="pass-wrap">
          <input type="password" id="password" name="password"
                 placeholder="••••••••"
                 required autocomplete="current-password">
          <button type="button" class="pass-toggle" onclick="togglePass()" title="Mostra/Nascondi password">
            <span id="eye-icon">👁</span>
          </button>
        </div>
      </div>

      <button type="submit" class="btn-login">Accedi →</button>
    </form>

  </div>
</div>

<div class="login-footer">
  SEPA CBI Generator · CBIPaymentRequest 00.04.01<br>
  © Connexia — Accesso consentito solo al personale autorizzato
</div>

<script>
function togglePass() {
  const inp = document.getElementById('password');
  const ico = document.getElementById('eye-icon');
  inp.type = inp.type === 'password' ? 'text' : 'password';
  ico.textContent = inp.type === 'password' ? '👁' : '🙈';
}
// Previeni doppio submit
document.querySelector('form').addEventListener('submit', function() {
  this.querySelector('.btn-login').disabled = true;
  this.querySelector('.btn-login').textContent = 'Accesso in corso…';
});
</script>
</body>
</html>

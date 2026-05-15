<?php
/**
 * setup_db.php — Inizializzazione database SEPA CBI
 * ─────────────────────────────────────────────────
 * Flusso in due fasi / Two-phase flow:
 *   1. GET  → controlla prerequisiti, mostra form
 *   2. POST → crea tabelle + cartella tmp/, genera password,
 *             invia email all'admin, mostra password a video come backup
 *
 * ⚠️  ESEGUIRE UNA SOLA VOLTA, poi ELIMINARE questo file dal server
 *
 * Dopo il primo setup questo script restituisce 403 per prevenire re-run
 * accidentali. Per ri-eseguirlo impostare SETUP_ENABLED=1 nell'ambiente
 * (es. in .htaccess: SetEnv SETUP_ENABLED 1) oppure aggiungere
 * ?force=CONFERMO_RESET_DATI (cancella tutti i dati).
 */
declare(strict_types=1);

// ── Prerequisito: config.php deve esistere prima di caricare db.php ──
if (!file_exists(__DIR__ . '/config.php')) {
    http_response_code(500);
    $hint = file_exists(__DIR__ . '/config.example.php')
        ? ' Copiare <code>config.example.php</code> → <code>config.php</code> e inserire le credenziali DB.'
        : '';
    exit(renderPage('⚠️ File config.php mancante',
        "<p style='color:#c62828'><strong>Il file di configurazione database non è presente.</strong>{$hint}</p>"));
}

require_once __DIR__ . '/db.php';

// ── Connessione DB diretta (bypass getDb() che chiama exit() internamente) ──
// Direct DB connection (bypasses getDb() which calls exit() internally)
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    $msg = $e->getMessage();
    $hint = '';
    if (str_contains($msg, 'Unknown database')) {
        $hint = "<p>Il database <code>" . h(DB_NAME) . "</code> non esiste ancora. "
              . "Crearlo con: <code>CREATE DATABASE `" . h(DB_NAME) . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;</code></p>";
    } elseif (str_contains($msg, 'Access denied')) {
        $hint = "<p>Credenziali errate. Verificare <code>DB_USER</code> e <code>DB_PASS</code> in <code>config.php</code>.</p>";
    } elseif (str_contains($msg, 'Connection refused') || str_contains($msg, "Can't connect")) {
        $hint = "<p>MySQL non raggiungibile su <code>" . h(DB_HOST) . "</code>. Verificare che il server sia avviato.</p>";
    }
    http_response_code(500);
    exit(renderPage('Errore connessione DB',
        "<p style='color:#c62828'>Impossibile connettersi al database:</p>"
        . "<pre style='background:#f5f5f5;padding:10px;border-radius:4px;font-size:12px;overflow-x:auto'>"
        . h($msg)
        . "</pre>" . $hint));
}

// ── Controlla se il database è già inizializzato ──────────────────────
$alreadyDone = false;
try {
    $pdo->query("SELECT 1 FROM utenti LIMIT 1");
    $alreadyDone = true;
} catch (PDOException) { /* tabella non esiste ancora — primo setup */ }

$force = ($_GET['force'] ?? '') === 'CONFERMO_RESET_DATI';

// Blocca solo se già inizializzato e SETUP_ENABLED non è forzato
if ($alreadyDone && !$force && getenv('SETUP_ENABLED') !== '1') {
    http_response_code(403);
    die(renderPage(
        '⚠️ Già inizializzato',
        '<p style="color:#e65100"><strong>Il database è già stato configurato.</strong><br>
        Eliminare questo file dal server una volta completato il setup.</p>
        <p>Per forzare la re-inizializzazione (CANCELLA TUTTI I DATI) aggiungere:<br>
        <code>?force=CONFERMO_RESET_DATI</code></p>
        <p><a href="login.php" style="color:#2e7b32">← Vai al login</a></p>'
    ));
}

// ══════════════════════════════════════════════════════════════════════
//  FASE 1 — GET: mostra il form di configurazione iniziale
//  PHASE 1 — GET: show the initial configuration form
// ══════════════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $formBody = '
    <p style="color:#555;margin-bottom:24px">
        Inserisci i dati dell\'utente amministratore. Verrà creato il database
        e la password di accesso verrà inviata via email all\'indirizzo indicato.
    </p>
    <form method="post" style="display:flex;flex-direction:column;gap:16px">
        <div>
            <label style="display:block;font-size:12px;font-weight:700;
                          color:#555;text-transform:uppercase;letter-spacing:.05em;
                          margin-bottom:6px">
                Email amministratore <span style="color:#c62828">*</span>
            </label>
            <input type="email" name="admin_email" required
                   placeholder="nome@azienda.it"
                   value="inthegra@inthegra.it"
                   style="width:100%;padding:10px 12px;border:1px solid #ccc;
                          border-radius:6px;font-size:14px;box-sizing:border-box">
            <span style="font-size:11px;color:#888;margin-top:4px;display:block">
                La password generata sarà inviata a questo indirizzo
            </span>
        </div>
        <div>
            <label style="display:block;font-size:12px;font-weight:700;
                          color:#555;text-transform:uppercase;letter-spacing:.05em;
                          margin-bottom:6px">
                Nome operatore
            </label>
            <input type="text" name="admin_nome"
                   placeholder="Amministratore"
                   value="Amministratore"
                   maxlength="100"
                   style="width:100%;padding:10px 12px;border:1px solid #ccc;
                          border-radius:6px;font-size:14px;box-sizing:border-box">
        </div>
        ' . ($force ? '<input type="hidden" name="force" value="1">' : '') . '
        <button type="submit"
                style="background:#2e7b32;color:#fff;border:none;border-radius:6px;
                       padding:12px;font-size:14px;font-weight:600;cursor:pointer;
                       margin-top:8px">
            ⚙️ Inizializza database e invia credenziali
        </button>
    </form>';
    die(renderPage('Setup Database — SEPA CBI', $formBody));
}

// ══════════════════════════════════════════════════════════════════════
//  FASE 2 — POST: esegui il setup e invia la password via email
//  PHASE 2 — POST: run setup and send password via email
// ══════════════════════════════════════════════════════════════════════

// Leggi e sanitizza i dati del form
$adminEmail = strtolower(trim($_POST['admin_email'] ?? ''));
$adminNome  = trim($_POST['admin_nome'] ?? 'Amministratore');
$forcePost  = !empty($_POST['force']);

// Validazione email lato server
if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
    die(renderPage('Errore', '<p style="color:#c62828">❌ Indirizzo email non valido.</p>
        <p><a href="setup_db.php">← Torna indietro</a></p>'));
}
$adminNome = $adminNome !== '' ? substr($adminNome, 0, 100) : 'Amministratore';

$errors   = [];
$messages = [];
$plainPwd = '';

try {
    // Forza il reset se richiesto
    if (($force || $forcePost) && $alreadyDone) {
        $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
        $pdo->exec("DROP TABLE IF EXISTS dipendenti, fornitori, profili_aziendali, utenti, activity_log");
        $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
        $messages[] = 'Tabelle esistenti eliminate.';
    }

    // ── Tabella dipendenti ────────────────────────────────────────────
    // PK = iban; matr è UNIQUE per il join con il CSV importi
    $pdo->exec("CREATE TABLE IF NOT EXISTS `dipendenti` (
        `iban`              VARCHAR(34)  NOT NULL,
        `matr`              VARCHAR(20)  NOT NULL,
        `ragione_sociale`   VARCHAR(70)  NOT NULL,
        `ragione_sociale_2` VARCHAR(70)  NOT NULL DEFAULT '',
        `cod_prodotto`      VARCHAR(10)  NOT NULL DEFAULT 'STIP',
        `tipo_anag`         CHAR(1)      NOT NULL DEFAULT 'E',
        `gruppo`            VARCHAR(35)  NOT NULL DEFAULT '',
        `bic`               VARCHAR(11)  NOT NULL DEFAULT '',
        `mod_pagamento`     CHAR(1)      NOT NULL DEFAULT '0',
        `note`              TEXT         NOT NULL,
        `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`iban`),
        UNIQUE KEY `idx_matr` (`matr`),
        KEY `idx_rs`     (`ragione_sociale`(30)),
        KEY `idx_gruppo` (`gruppo`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $messages[] = 'Tabella <strong>dipendenti</strong> creata.';

    // ── Tabella profili aziendali ─────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS `profili_aziendali` (
        `id`              INT          NOT NULL AUTO_INCREMENT,
        `nome`            VARCHAR(100) NOT NULL,
        `cuc`             VARCHAR(8)   NOT NULL DEFAULT '',
        `ragione_sociale` VARCHAR(70)  NOT NULL DEFAULT '',
        `iban_az`         VARCHAR(34)  NOT NULL DEFAULT '',
        `abi`             VARCHAR(5)   NOT NULL DEFAULT '02008',
        `causale`         VARCHAR(4)   NOT NULL DEFAULT 'SALA',
        `descr`           VARCHAR(70)  NOT NULL DEFAULT 'Stipendio',
        `formato_xml`     VARCHAR(10)  NOT NULL DEFAULT '00.04.01',
        `predefinito`     TINYINT(1)   NOT NULL DEFAULT 0,
        `created_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $messages[] = 'Tabella <strong>profili_aziendali</strong> creata.';

    // ── Tabella utenti ────────────────────────────────────────────────
    // attivo=0 per disabilitare l'accesso senza cancellare il record
    $pdo->exec("CREATE TABLE IF NOT EXISTS `utenti` (
        `id`            INT          NOT NULL AUTO_INCREMENT,
        `email`         VARCHAR(100) NOT NULL,
        `nome`          VARCHAR(100) NOT NULL DEFAULT '',
        `attivo`        TINYINT(1)   NOT NULL DEFAULT 1,
        `ruolo`         VARCHAR(20)  NOT NULL DEFAULT 'operatore',
        `password_hash` VARCHAR(255) NOT NULL,
        `created_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `idx_email` (`email`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $messages[] = 'Tabella <strong>utenti</strong> creata.';

    // ── Tabella log attività ──────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS `activity_log` (
        `id`         BIGINT       NOT NULL AUTO_INCREMENT,
        `user_id`    INT          NOT NULL DEFAULT 0,
        `user_email` VARCHAR(100) NOT NULL DEFAULT '',
        `user_nome`  VARCHAR(100) NOT NULL DEFAULT '',
        `azione`     VARCHAR(60)  NOT NULL,
        `dettagli`   TEXT         NOT NULL,
        `ip`         VARCHAR(45)  NOT NULL DEFAULT '',
        `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_user`    (`user_id`),
        KEY `idx_azione`  (`azione`),
        KEY `idx_created` (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $messages[] = 'Tabella <strong>activity_log</strong> creata.';

    // ── Tabella fornitori (stesso schema di dipendenti, per bonifici BONI) ──
    migraFornitori($pdo);
    $messages[] = 'Tabella <strong>fornitori</strong> creata.';

    // ── Cartella tmp/ per file XML/ZIP temporanei ─────────────────────
    $tmpDir = __DIR__ . '/tmp';
    if (!is_dir($tmpDir)) {
        mkdir($tmpDir, 0750, true);
        file_put_contents($tmpDir . '/.htaccess', "Deny from all\n");
    }
    $messages[] = 'Cartella <strong>tmp/</strong> pronta.';

    // ── Genera password casuale e inserisce l'utente admin ────────────
    // 20 caratteri esadecimali casuali (160 bit di entropia)
    $plainPwd = bin2hex(random_bytes(10));
    $hash     = password_hash($plainPwd, PASSWORD_BCRYPT, ['cost' => 12]);

    $stmt = $pdo->prepare(
        "INSERT INTO utenti (email, nome, ruolo, password_hash)
         VALUES (:email, :nome, 'admin', :hash)
         ON DUPLICATE KEY UPDATE nome = VALUES(nome), ruolo = 'admin', password_hash = VALUES(password_hash)"
    );
    $stmt->execute([
        ':email' => $adminEmail,
        ':nome'  => $adminNome,
        ':hash'  => $hash,
    ]);
    $messages[] = 'Utente <strong>' . h($adminEmail) . '</strong> creato/aggiornato.';
} catch (PDOException $e) {
    $errors[] = 'Errore SQL: ' . h($e->getMessage());
}

// ── Invio email con le credenziali ───────────────────────────────────
$emailInviata = false;
$emailErrore  = '';

if (empty($errors) && $plainPwd !== '') {

    // URL della pagina di login (costruito dinamicamente dal contesto HTTP)
    $appUrl  = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
        . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
        . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/login.php';

    $subject    = '=?UTF-8?B?' . base64_encode('SEPA CBI Generator — Le tue credenziali di accesso') . '?=';
    $boundary   = 'sepa_' . bin2hex(random_bytes(8));
    $nomeSafe   = h($adminNome);
    $emailSafe  = h($adminEmail);
    $appUrlSafe = h($appUrl);

    // ── Parte testo semplice (fallback per client che non renderizzano HTML) ──
    $textPart = <<<TEXT
Gentile {$adminNome},

il database di SEPA CBI Generator è stato configurato con successo.
Di seguito trovi le credenziali per accedere all'applicazione.

════════════════════════════════════
  CREDENZIALI DI ACCESSO
════════════════════════════════════

  Email:    {$adminEmail}
  Password: {$plainPwd}

  Link di accesso:
  {$appUrl}

════════════════════════════════════

COME ACCEDERE
─────────────
1. Apri il link di accesso nel tuo browser.
2. Inserisci l'email e la password riportate sopra.
3. Al primo accesso ti consigliamo di cambiare la password
   direttamente nel database tramite la query:

   UPDATE utenti
   SET password_hash = '<nuovo_hash_bcrypt>'
   WHERE email = '{$adminEmail}';

   (genera l'hash con: php -r "echo password_hash('NuovaPassword', PASSWORD_BCRYPT, ['cost'=>12]);")

COSA PUOI FARE CON L'APPLICAZIONE
──────────────────────────────────
• Gestire l'anagrafica dei dipendenti (IBAN, matricola, gruppo)
• Importare l'anagrafica da file XLS esportato dal portale CBI
• Generare file XML CBIPaymentRequest per il pagamento degli stipendi
  nel formato 00.04.01 (pain.001.001.09), pronto per l'upload
  sul portale della tua banca CBI
• Salvare più profili aziendali per gestire pagamenti su conti diversi

NOTA DI SICUREZZA
─────────────────
Conserva questa email in un luogo sicuro.
Per motivi di sicurezza la password non è recuperabile: in caso di
smarrimento sarà necessario rigenerarla direttamente nel database.

Accesso consentito solo al personale autorizzato.

─────────────────────────────────────────────────────────────────────
SEPA CBI Generator — messaggio automatico generato il setup iniziale
TEXT;

    // ── Parte HTML (visualizzazione ricca nei client moderni) ─────────
    $htmlPart = <<<HTML
<!DOCTYPE html>
<html lang="it">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f0f2f5;font-family:Arial,sans-serif">
<div style="max-width:600px;margin:30px auto;background:#fff;border-radius:8px;
            overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.08)">

  <!-- Header verde -->
  <div style="background:#2e7b32;padding:28px 32px">
    <h1 style="margin:0;color:#fff;font-size:22px;font-weight:700">
      SEPA CBI Generator
    </h1>
    <p style="margin:6px 0 0;color:#a5d6a7;font-size:13px">
      Credenziali di accesso — Setup completato
    </p>
  </div>

  <!-- Corpo -->
  <div style="padding:32px">
    <p style="margin:0 0 20px;color:#333;font-size:15px">
      Gentile <strong>{$nomeSafe}</strong>,<br><br>
      il database è stato configurato con successo. Di seguito trovi le credenziali
      per accedere all'applicazione.
    </p>

    <!-- Box credenziali -->
    <div style="background:#e8f5e9;border:1px solid #a5d6a7;border-radius:8px;
                padding:20px 24px;margin-bottom:24px">
      <p style="margin:0 0 14px;font-weight:700;color:#1b5e20;font-size:14px;
                text-transform:uppercase;letter-spacing:.05em">
        🔑 Credenziali di accesso
      </p>
      <table style="border-collapse:collapse;width:100%">
        <tr>
          <td style="padding:6px 0;color:#555;font-size:13px;width:90px">Email</td>
          <td style="padding:6px 0;color:#1a1a2e;font-size:13px;font-weight:600">
            {$emailSafe}
          </td>
        </tr>
        <tr>
          <td style="padding:6px 0;color:#555;font-size:13px">Password</td>
          <td style="padding:6px 0">
            <code style="background:#fff;border:1px solid #c8e6c9;border-radius:4px;
                         padding:4px 10px;font-size:17px;letter-spacing:2px;
                         color:#1a1a2e;font-family:monospace">
              {$plainPwd}
            </code>
          </td>
        </tr>
      </table>
    </div>

    <!-- Bottone login -->
    <div style="text-align:center;margin-bottom:28px">
      <a href="{$appUrlSafe}" style="display:inline-block;background:#2e7b32;color:#fff;
         text-decoration:none;padding:13px 32px;border-radius:6px;font-weight:700;
         font-size:14px;letter-spacing:.04em">
        → Accedi all'applicazione
      </a>
      <p style="margin:10px 0 0;font-size:11px;color:#888">{$appUrlSafe}</p>
    </div>

    <!-- Sezione "Cosa puoi fare" -->
    <div style="border-top:1px solid #eee;padding-top:20px;margin-bottom:20px">
      <p style="margin:0 0 10px;font-weight:700;color:#333;font-size:13px">
        Cosa puoi fare con l'applicazione
      </p>
      <ul style="margin:0;padding-left:18px;color:#555;font-size:13px;line-height:1.8">
        <li>Gestire l'anagrafica dipendenti (IBAN, matricola, gruppo)</li>
        <li>Importare l'anagrafica da file XLS esportato dal portale CBI</li>
        <li>Generare file XML <strong>CBIPaymentRequest 00.04.01</strong> per il pagamento degli stipendi,
            pronti per l'upload sul portale della tua banca CBI</li>
        <li>Salvare più profili aziendali per gestire pagamenti su conti diversi</li>
      </ul>
    </div>

    <!-- Nota sicurezza -->
    <div style="background:#fff8e1;border-left:4px solid #ffc107;
                padding:12px 16px;border-radius:0 4px 4px 0;font-size:12px;color:#5d4037">
      <strong>⚠️ Nota di sicurezza</strong><br>
      Conserva questa email in un luogo sicuro. La password non è recuperabile:
      in caso di smarrimento sarà necessario rigenerarla direttamente nel database.
      Accesso consentito solo al personale autorizzato.
    </div>
  </div>

  <!-- Footer -->
  <div style="background:#f5f5f5;padding:16px 32px;border-top:1px solid #eee;
              font-size:11px;color:#999;text-align:center">
    SEPA CBI Generator — messaggio automatico generato al setup iniziale
  </div>

</div>
</body>
</html>
HTML;

    // ── Header multipart/alternative (testo + HTML) ───────────────────
    $headers = implode("\r\n", [
        'From: SEPA CBI Generator <' . $adminEmail . '>',
        'Reply-To: ' . $adminEmail,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        'X-Mailer: PHP/' . phpversion(),
    ]);

    $message = "--{$boundary}\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n\r\n"
        . $textPart . "\r\n\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n\r\n"
        . $htmlPart . "\r\n\r\n"
        . "--{$boundary}--";

    // mail() funziona su server Linux con sendmail/postfix.
    // Su Laragon/WAMP locale senza MTA configurato restituisce false:
    // in quel caso la password rimane visibile a video come backup.
    if (@mail($adminEmail, $subject, $message, $headers)) {
        $emailInviata = true;
    } else {
        $emailErrore = 'Il server non ha potuto inviare l\'email (mail() ha restituito false). '
            . 'Potrebbe essere necessario configurare un SMTP sul server. '
            . 'La password è comunque visibile qui sotto.';
    }
}

// ── Output della pagina ───────────────────────────────────────────────
$body = '';
if ($errors) {
    foreach ($errors as $e) {
        $body .= '<p style="color:#c62828">❌ ' . $e . '</p>';
    }
    $body .= '<p><a href="setup_db.php">← Riprova</a></p>';
} else {
    foreach ($messages as $m) {
        $body .= '<p style="color:#2e7b32">✅ ' . $m . '</p>';
    }

    // ── Box password (sempre visibile come backup) ──
    $body .= '<hr style="margin:20px 0;border-color:#e0e0e0">';

    if ($emailInviata) {
        $body .= '<p style="color:#2e7b32;font-weight:600">
            📧 Email con le credenziali inviata a <strong>' . h($adminEmail) . '</strong>
        </p>';
    } elseif ($emailErrore !== '') {
        $body .= '<p style="color:#e65100;font-weight:600">
            ⚠️ Invio email non riuscito — ' . h($emailErrore) . '
        </p>';
    }

    // La password viene sempre mostrata a video come backup
    // The password is always shown on screen as a backup
    $body .= '
    <div style="background:#fff8e1;border:2px solid #ffc107;border-radius:8px;padding:18px;margin:16px 0">
        <p style="margin:0 0 8px;font-weight:700;color:#e65100">
            🔑 Password di accesso generata:
        </p>
        <code style="display:block;font-size:20px;letter-spacing:2px;padding:10px;
                     background:#fff;border:1px solid #ffe082;border-radius:4px;
                     color:#1a1a2e;margin-bottom:10px">'
        . h($plainPwd) .
        '</code>
        <p style="margin:0;font-size:12px;color:#666">
            Email: <strong>' . h($adminEmail) . '</strong><br>
            Conserva queste credenziali in un luogo sicuro.
            ' . ($emailInviata ? 'Una copia è stata inviata anche via email.' : '') . '
        </p>
    </div>

    <hr style="margin:20px 0;border-color:#e0e0e0">
    <p style="color:#e65100;font-weight:bold">
        ⚠️ AZIONE RICHIESTA: Elimina questo file dal server ora che il setup è completato.
    </p>
    <code style="display:block;background:#f5f5f5;padding:10px;border-radius:4px;margin:10px 0">
        rm setup_db.php
    </code>
    <p><a href="login.php" style="color:#2e7b32;font-weight:bold">→ Vai al Login</a></p>';
}

echo renderPage('Setup Database — SEPA CBI', $body);


// ── Helper HTML ───────────────────────────────────────────────────────
function renderPage(string $title, string $body): string
{
    return <<<HTML
    <!DOCTYPE html>
    <html lang="it">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title>{$title}</title>
        <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #f5f7fa; color: #333;
               padding: 40px 20px; max-width: 620px; margin: 0 auto; }
        .card { background: #fff; border: 1px solid #e0e0e0; border-radius: 8px;
                padding: 28px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { color: #2e7b32; margin-top: 0; font-size: 20px; }
        code { font-family: monospace; font-size: 13px; }
        input:focus { outline: 2px solid #2e7b32; outline-offset: 1px; }
        </style>
    </head>
    <body>
        <div class="card">
            <h1>{$title}</h1>
            {$body}
        </div>
    </body>
    </html>
    HTML;
}

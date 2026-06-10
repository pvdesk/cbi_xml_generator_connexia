<?php
/**
 * Script di Installazione Standalone - SEPA CBI Generator
 * Gestisce il setup del database, la configurazione config.php e la migrazione/seeding iniziale.
 */

declare(strict_types=1);

// ============================================================
// DATI DI CONNESSIONE MYSQL (Forniti nel file)
// ============================================================
$mysqlHost = '127.0.0.1';
$mysqlPort = '3306';
$mysqlDatabase = 'cbi_xml_generator_free'; // Nome DB per l'azienda abbonata (verrà creato)
$mysqlUser = 'pietro';
$mysqlPass = 'vasta';

// ============================================================
// DATI AZIENDA ABBONATA (Forniti nel file)
// ============================================================
$aziendaRagioneSociale = 'Pietro Vasta';
$aziendaPartitaIva = '';
$nomeApplicazione = 'SEPA CBI Generator';

// ============================================================
// DATI CONNESSIONE SAAS MASTER (Sito_connexia)
// ============================================================
$saasHost = '127.0.0.1';
$saasPort = '3306';
$saasDatabase = 'connexia';
$saasUser = 'pietro';
$saasPass = 'vasta';

// ============================================================
// DATI INTEGRAZIONE SAAS (CONNEXIA)
// ============================================================
$connexiaMode = 'internal'; // 'internal' o 'external'
$connexiaPortalUrl = '/Sito_connexia/';
$connexiaWebhookSecret = 'signature_secret_key_here';

// Disattiva il buffer e imposta il limite di tempo
@ini_set('max_execution_time', '300');
@set_time_limit(300);

$flagPath = __DIR__ . '/../storage/.install-allowed';
$tokenHashPath = __DIR__ . '/../storage/.install-token.hash';
$configPath = __DIR__ . '/../config.php';

// 1. Pre-check di sicurezza (1): presenza del flag di sblocco
if (!file_exists($flagPath)) {
    http_response_code(403);
    echo "<!DOCTYPE html><html lang='it'><head><meta charset='UTF-8'><title>Accesso Negato</title><link rel='stylesheet' href='https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css'></head><body class='bg-dark text-light'><div class='container mt-5 text-center'><div class='alert alert-danger'><h4>Setup non autorizzato</h4><p>Per avviare la procedura, crea il file vuoto <code>storage/.install-allowed</code> tramite FTP o esegui il comando di setup da Sito Connexia.</p></div></div></body></html>";
    exit;
}

// 2. Pre-check di sicurezza (2): anti-replay se database già configurato con utenti
$dbGiaInizializzato = false;
if (file_exists($configPath)) {
    try {
        require_once $configPath;
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdoTemp = new PDO($dsn, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $stmt = $pdoTemp->query("SELECT COUNT(*) FROM utenti");
        if ((int)$stmt->fetchColumn() > 0) {
            $dbGiaInizializzato = true;
        }
    } catch (\Throwable $e) {
        // Ignora gli errori se il database non è raggiungibile o le tabelle non esistono
    }
}

if ($dbGiaInizializzato) {
    http_response_code(403);
    echo "<!DOCTYPE html><html lang='it'><head><meta charset='UTF-8'><title>Accesso Negato</title><link rel='stylesheet' href='https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css'></head><body class='bg-dark text-light'><div class='container mt-5 text-center'><div class='alert alert-warning'><h4>Setup già completato</h4><p>Il database risulta già inizializzato ed è presente almeno un utente amministratore. Per ripetere l'installazione, svuota manualmente il database.</p></div></div></body></html>";
    exit;
}

// 3. Gestione azioni AJAX / POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    // Verifica Token
    if ($action === 'verify_token') {
        $token = $_POST['token'] ?? '';
        if (empty($token)) {
            echo json_encode(['success' => false, 'message' => 'Token vuoto.']);
            exit;
        }

        if (!file_exists($tokenHashPath)) {
            echo json_encode(['success' => false, 'message' => 'File del token non trovato in storage. Esegui setup da Sito Connexia.']);
            exit;
        }

        $hash = trim(file_get_contents($tokenHashPath));
        if (password_verify($token, $hash)) {
            echo json_encode(['success' => true, 'message' => 'Token valido.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Token non valido.']);
        }
        exit;
    }

    // Esegui Installazione (Scrittura config.php + Tabelle + Admin Setup)
    if ($action === 'install') {
        $token = $_POST['token'] ?? '';
        $adminNome = $_POST['admin_nome'] ?? 'Admin';
        $adminCognome = $_POST['admin_cognome'] ?? '';
        $adminEmail = $_POST['admin_email'] ?? '';
        $adminPassword = $_POST['admin_password'] ?? '';

        if (empty($adminEmail) || empty($adminPassword)) {
            echo json_encode(['success' => false, 'message' => 'Email e password amministratore sono obbligatori.']);
            exit;
        }

        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Inserisci un indirizzo email dell\'amministratore valido.']);
            exit;
        }

        // Ripercorriamo validazione token
        if (!file_exists($tokenHashPath) || !password_verify($token, trim(file_get_contents($tokenHashPath)))) {
            echo json_encode(['success' => false, 'message' => 'Token di sicurezza scaduto o non valido.']);
            exit;
        }

        // 1. Scrivi config.php
        $configContent = "<?php\n";
        $configContent .= "// Credenziali database - generato automaticamente da setup_db.php\n";
        $configContent .= "define('DB_HOST', '" . addslashes($mysqlHost) . "');\n";
        $configContent .= "define('DB_NAME', '" . addslashes($mysqlDatabase) . "');\n";
        $configContent .= "define('DB_USER', '" . addslashes($mysqlUser) . "');\n";
        $configContent .= "define('DB_PASS', '" . addslashes($mysqlPass) . "');\n";
        $configContent .= "define('DB_CHARSET', 'utf8mb4');\n\n";
        $configContent .= "// Connessione SaaS Master e webhook\n";
        $configContent .= "define('SAAS_DB_HOST', '" . addslashes($saasHost) . "');\n";
        $configContent .= "define('SAAS_DB_PORT', '" . addslashes($saasPort) . "');\n";
        $configContent .= "define('SAAS_DB_DATABASE', '" . addslashes($saasDatabase) . "');\n";
        $configContent .= "define('SAAS_DB_USERNAME', '" . addslashes($saasUser) . "');\n";
        $configContent .= "define('SAAS_DB_PASSWORD', '" . addslashes($saasPass) . "');\n";
        $configContent .= "define('CONNEXIA_WEBHOOK_SECRET', '" . addslashes($connexiaWebhookSecret) . "');\n";

        if (file_put_contents($configPath, $configContent) === false) {
            echo json_encode(['success' => false, 'message' => 'Impossibile scrivere il file config.php. Controllare i permessi di scrittura.']);
            exit;
        }

        try {
            // Connessione diretta MySQL (crea database se non esiste)
            $dsn = "mysql:host=$mysqlHost;port=$mysqlPort;charset=utf8mb4";
            $pdo = new PDO($dsn, $mysqlUser, $mysqlPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 10
            ]);
            
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `$mysqlDatabase` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
            $pdo->exec("USE `$mysqlDatabase`;");

            // 2. Crea Tabelle
            
            // Tabella dipendenti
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

            // Tabella fornitori
            $pdo->exec("CREATE TABLE IF NOT EXISTS `fornitori` (
                `id`                INT          NOT NULL AUTO_INCREMENT,
                `iban`              VARCHAR(34)  NOT NULL,
                `matr`              VARCHAR(20)  NOT NULL,
                `ragione_sociale`   VARCHAR(70)  NOT NULL,
                `ragione_sociale_2` VARCHAR(70)  NOT NULL DEFAULT '',
                `cod_prodotto`      VARCHAR(4)   NOT NULL DEFAULT 'BONI',
                `tipo_anag`         VARCHAR(1)   NOT NULL DEFAULT 'A',
                `gruppo`            VARCHAR(35)  NOT NULL DEFAULT '',
                `bic`               VARCHAR(11)  NOT NULL DEFAULT '',
                `mod_pagamento`     VARCHAR(1)   NOT NULL DEFAULT '0',
                `note`              VARCHAR(500) NOT NULL DEFAULT '',
                `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `iban` (`iban`),
                UNIQUE KEY `matr` (`matr`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            // Tabella profili aziendali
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

            // Tabella utenti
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

            // Tabella log attività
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

            // Tabella storico_distinte
            $pdo->exec("CREATE TABLE IF NOT EXISTS `storico_distinte` (
                `id`                 INT           NOT NULL AUTO_INCREMENT,
                `tipo`               VARCHAR(4)    NOT NULL DEFAULT 'STIP',
                `ragione_sociale_az` VARCHAR(70)   NOT NULL DEFAULT '',
                `data_esecuzione`    DATE          NOT NULL,
                `mese`               VARCHAR(7)    NOT NULL DEFAULT '',
                `n_transazioni`      INT           NOT NULL DEFAULT 0,
                `totale`             DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `causale`            VARCHAR(4)    NOT NULL DEFAULT 'SALA',
                `descr`              VARCHAR(70)   NOT NULL DEFAULT '',
                `user_id`            INT           NOT NULL DEFAULT 0,
                `user_email`         VARCHAR(100)  NOT NULL DEFAULT '',
                `created_at`         TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_mese` (`mese`),
                KEY `idx_tipo` (`tipo`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            // Tabella storico_righe
            $pdo->exec("CREATE TABLE IF NOT EXISTS `storico_righe` (
                `id`              INT           NOT NULL AUTO_INCREMENT,
                `distinta_id`     INT           NOT NULL,
                `matr`            VARCHAR(20)   NOT NULL DEFAULT '',
                `ragione_sociale` VARCHAR(70)   NOT NULL DEFAULT '',
                `importo`         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `causale`         VARCHAR(140)  NOT NULL DEFAULT '',
                PRIMARY KEY (`id`),
                KEY `idx_distinta` (`distinta_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            // Tabella impostazioni_azienda (Pilastro 1 - Single Source of Truth)
            $pdo->exec("CREATE TABLE IF NOT EXISTS `impostazioni_azienda` (
                `id`                         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `ragione_sociale`            VARCHAR(255)  NOT NULL DEFAULT '',
                `partita_iva`                VARCHAR(20)   NOT NULL DEFAULT '',
                `stato_abbonamento`          ENUM('attivo','scaduto','sospeso') NOT NULL DEFAULT 'attivo',
                `data_scadenza_abbonamento`  DATE          NULL,
                `created_at`                 TIMESTAMP     NULL,
                `updated_at`                 TIMESTAMP     NULL ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            // Inserisci riga predefinita id=1
            $pdo->exec("INSERT IGNORE INTO `impostazioni_azienda` (`id`, `stato_abbonamento`, `ragione_sociale`, `partita_iva`) 
                        VALUES (1, 'attivo', '" . addslashes($aziendaRagioneSociale) . "', '" . addslashes($aziendaPartitaIva) . "')");

            // Tabella users di compatibilità per sincronizzazione automatica password da portale SaaS
            $pdo->exec("CREATE TABLE IF NOT EXISTS `users` (
                `id`       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `email`    VARCHAR(100) NOT NULL UNIQUE,
                `password` VARCHAR(255) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            // Trigger per allineare gli aggiornamenti della password da `users` a `utenti`
            $pdo->exec("DROP TRIGGER IF EXISTS `sync_users_to_utenti`;");
            $pdo->exec("
                CREATE TRIGGER `sync_users_to_utenti` AFTER UPDATE ON `users`
                FOR EACH ROW
                BEGIN
                    UPDATE `utenti` SET `password_hash` = NEW.password WHERE `email` = NEW.email;
                END
            ");

            // 3. Creazione cartelle di runtime
            $tmpDir = __DIR__ . '/../tmp';
            if (!is_dir($tmpDir)) {
                @mkdir($tmpDir, 0750, true);
                @file_put_contents($tmpDir . '/.htaccess', "Deny from all\n");
            }
            $storageDir = __DIR__ . '/../storage';
            if (!is_dir($storageDir)) {
                @mkdir($storageDir, 0750, true);
            }

            // 4. Crea utente amministratore in `utenti` e `users`
            $nomeCompleto = trim($adminNome . ' ' . $adminCognome);
            if (empty($nomeCompleto)) {
                $nomeCompleto = 'Amministratore';
            }
            $hash = password_hash($adminPassword, PASSWORD_BCRYPT, ['cost' => 12]);

            $stmtU = $pdo->prepare("
                INSERT INTO utenti (email, nome, ruolo, password_hash)
                VALUES (:email, :nome, 'admin', :hash)
                ON DUPLICATE KEY UPDATE nome = VALUES(nome), ruolo = 'admin', password_hash = VALUES(password_hash)
            ");
            $stmtU->execute([
                ':email' => strtolower($adminEmail),
                ':nome' => $nomeCompleto,
                ':hash' => $hash
            ]);

            $stmtUs = $pdo->prepare("
                INSERT INTO users (email, password)
                VALUES (:email, :password)
                ON DUPLICATE KEY UPDATE password = VALUES(password)
            ");
            $stmtUs->execute([
                ':email' => strtolower($adminEmail),
                ':password' => $hash
            ]);

            // 5. Cleanup file di sicurezza
            @unlink($tokenHashPath);
            @unlink($flagPath);
            
            // Auto-eliminazione dello script stesso
            @unlink(__FILE__);

            echo json_encode([
                'success' => true,
                'message' => 'Installazione completata con successo! Database creato e configurato.'
            ]);
            exit;

        } catch (PDOException $e) {
            echo json_encode([
                'success' => false,
                'message' => 'Errore SQL durante il setup: ' . $e->getMessage()
            ]);
            exit;
        }
    }
}

// 4. UI Browser-based in caso di accesso manuale con sblocco
$phpVersion = PHP_VERSION;
$phpVersionOk = version_compare($phpVersion, '7.4.0', '>=');
$writablePaths = [
    'root' => dirname(__DIR__),
    'storage' => __DIR__ . '/../storage'
];
$pathsOk = true;
foreach ($writablePaths as $p) {
    if (!is_writable($p)) $pathsOk = false;
}
$canProceed = $phpVersionOk && $pathsOk;
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Installazione SEPA CBI Generator</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Poppins', sans-serif; background-color: #f8fafc; color: #1e293b; padding: 60px 0; }
        .card { border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 20px rgba(0,0,0,0.02); }
        .btn-primary { background: linear-gradient(135deg, #FF6B35 0%, #E55A28 100%); border: none; }
        .btn-primary:hover { background: #E55A28; }
        .badge-status { font-size: 0.9rem; }
    </style>
</head>
<body>
<div class="container" style="max-width: 600px;">
    <div class="card p-5">
        <div class="text-center mb-4">
            <h2 class="fw-bold"><span style="color: #FF6B35;">Connexia</span> SaaS Setup</h2>
            <p class="text-muted">SEPA CBI Generator</p>
        </div>
        <div class="mb-4">
            <h5>Requisiti di Sistema</h5>
            <ul class="list-group">
                <li class="list-group-item d-flex justify-content-between">
                    PHP >= 7.4 (Tua: <?= $phpVersion ?>)
                    <span class="badge <?= $phpVersionOk?'bg-success':'bg-danger' ?>"><?= $phpVersionOk?'OK':'Aggiornare' ?></span>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    Scrittura Cartella Root
                    <span class="badge <?= is_writable(dirname(__DIR__))?'bg-success':'bg-danger' ?>"><?= is_writable(dirname(__DIR__))?'OK':'No Write' ?></span>
                </li>
            </ul>
        </div>
        
        <form id="setupForm" method="POST" action="">
            <input type="hidden" name="action" value="install">
            <div class="mb-3">
                <label class="form-label fw-semibold">Token di Sblocco</label>
                <input type="text" name="token" id="token" class="form-control" placeholder="Inserisci il token" required>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Email Amministratore</label>
                <input type="email" name="admin_email" class="form-control" value="<?= htmlspecialchars($adminEmail ?? '') ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Password Amministratore</label>
                <input type="password" name="admin_password" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary w-100 py-2 fw-bold" <?= !$canProceed?'disabled':'' ?>>Procedi Installazione</button>
        </form>
    </div>
</div>
</body>
</html>

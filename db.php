<?php

/**
 * db.php — Configurazione database, PDO singleton, sessione sicura, CSRF, rate limiting
 *          Database config, PDO singleton, secure session, CSRF, rate limiting
 *
 * Questo file è il cuore dell'infrastruttura di sicurezza dell'applicazione.
 * This file is the core of the application's security infrastructure.
 *
 * NON accessibile via web: .htaccess blocca qualsiasi richiesta diretta.
 * NOT web-accessible: .htaccess blocks any direct HTTP request.
 *
 * Struttura / Structure:
 *   1. Costanti di configurazione (TTL sessione, rate limit)
 *   2. PDO Singleton — connessione DB riutilizzata per tutta la richiesta
 *   3. Gestione sessione sicura (HttpOnly, SameSite=Strict, strict_mode)
 *   4. Protezione CSRF via token in sessione
 *   5. Rate limiting login (basato su sessione, non su IP)
 *   6. Migrazione DB incrementale (idempotente, safe su aggiornamenti)
 *   7. Log attività utenti con guard CREATE TABLE IF NOT EXISTS
 *   8. Helper output: h(), jsonOk(), jsonErr(), validaIban()
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';   // Credenziali DB — non incluso in repository / DB credentials — not in repo

// ── Costanti globali / Global constants ───────────────────────────────────────

/** Durata massima sessione in secondi (8 ore) / Max session lifetime in seconds (8 hours) */
define('SESSION_TTL',          28800);

/** Numero massimo di tentativi di login prima del blocco / Max login attempts before lockout */
define('LOGIN_MAX_ATTEMPTS',   5);

/** Durata del blocco login in secondi (15 minuti) / Login lockout duration in seconds (15 min) */
define('LOGIN_LOCKOUT_SEC',    900);


// ── PDO Singleton ─────────────────────────────────────────────────────────────

/**
 * Restituisce la connessione PDO condivisa per la richiesta corrente.
 * Returns the shared PDO connection for the current request.
 *
 * Pattern Singleton: la connessione viene creata una sola volta per richiesta HTTP
 * e riutilizzata da tutte le funzioni che chiamano getDb().
 * Singleton pattern: connection is created once per HTTP request and reused
 * by all functions calling getDb().
 *
 * Opzioni PDO scelte / Chosen PDO options:
 *   - ERRMODE_EXCEPTION: ogni errore SQL lancia PDOException (no codici errno)
 *   - FETCH_ASSOC: i risultati sono array associativi per default
 *   - EMULATE_PREPARES=false: usa le prepared statement native del driver MySQL
 *     (protezione SQL injection più solida, type casting corretto)
 *
 * @throws non rilancia — in caso di errore invia HTTP 500 ed esce
 */
function getDb(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,  // Lancia eccezioni / Throw exceptions
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,        // Array associativi / Associative arrays
                PDO::ATTR_EMULATE_PREPARES   => false,                   // Prepared statement native / Native prepared statements
            ]);
        } catch (PDOException $e) {
            // Logga l'errore lato server senza esporlo all'utente / Log error server-side without exposing it
            http_response_code(500);
            error_log('[SEPA-DB] Connessione fallita: ' . $e->getMessage());
            exit('Errore di connessione al database. Contattare l\'amministratore.');
        }
    }
    return $pdo;
}


// ── Sessione Sicura / Secure Session ─────────────────────────────────────────

/**
 * Avvia la sessione PHP con impostazioni di sicurezza rafforzate.
 * Starts the PHP session with hardened security settings.
 *
 * Impostazioni applicate / Applied settings:
 *   - cookie_httponly=1  : il cookie di sessione non è accessibile via JavaScript
 *                          session cookie is not accessible via JavaScript
 *   - cookie_samesite=Strict : previene CSRF via link cross-site
 *                              prevents CSRF via cross-site links
 *   - use_strict_mode=1  : rifiuta session ID non inizializzati dal server
 *                          rejects session IDs not initialized by the server
 *   - gc_maxlifetime     : allineato a SESSION_TTL (8 ore)
 *
 * La funzione è idempotente: può essere chiamata più volte senza effetti collaterali.
 * The function is idempotent: can be called multiple times without side effects.
 */
function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Strict');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string)SESSION_TTL);
        session_start();
    }
}

/**
 * Verifica che l'utente sia autenticato; redirige al login altrimenti.
 * Checks that the user is authenticated; redirects to login otherwise.
 *
 * Controlla anche la scadenza della sessione per inattività: se l'ultima
 * attività è oltre SESSION_TTL secondi fa, la sessione viene distrutta
 * e l'utente viene reindirizzato con ?timeout=1 per mostrare un messaggio.
 * Also checks session expiry due to inactivity: if last activity is beyond
 * SESSION_TTL seconds ago, session is destroyed and user redirected with
 * ?timeout=1 to display a message.
 *
 * Aggiorna $_SESSION['last_activity'] ad ogni chiamata riuscita per
 * implementare uno sliding window timeout.
 * Updates $_SESSION['last_activity'] on each successful call to implement
 * a sliding window timeout.
 *
 * @param string $redirect URL di redirect in caso di non-autenticazione
 */
function requireLogin(string $redirect = 'login.php'): void
{
    startSecureSession();
    if (empty($_SESSION['logged_in'])) {
        header('Location: ' . $redirect);
        exit;
    }
    // Controlla scadenza per inattività / Check inactivity timeout
    if (
        !empty($_SESSION['last_activity'])
        && (time() - (int)$_SESSION['last_activity']) > SESSION_TTL
    ) {
        session_unset();
        session_destroy();
        header('Location: ' . $redirect . '?timeout=1');
        exit;
    }
    // Aggiorna timestamp ultima attività (sliding window) / Update last-activity timestamp
    $_SESSION['last_activity'] = time();
}


// ── CSRF (Cross-Site Request Forgery) ─────────────────────────────────────────

/**
 * Restituisce il token CSRF della sessione corrente, creandolo se assente.
 * Returns the current session's CSRF token, creating it if absent.
 *
 * Il token è un valore casuale da 32 byte (256 bit) encodato in hex.
 * Viene scritto come meta tag nell'HTML e letto da JavaScript per
 * allegarlo a ogni richiesta AJAX via header X-CSRF-Token.
 * Token is a 32-byte (256-bit) random value hex-encoded.
 * Written as meta tag in HTML and read by JavaScript to attach it
 * to every AJAX request via the X-CSRF-Token header.
 */
function csrfToken(): string
{
    startSecureSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verifica che il token CSRF fornito corrisponda a quello in sessione.
 * Verifies that the provided CSRF token matches the one in session.
 *
 * Usa hash_equals() per confronto a tempo costante (previene timing attack).
 * Uses hash_equals() for constant-time comparison (prevents timing attacks).
 *
 * @param string $token Token ricevuto dalla richiesta / Token received from request
 * @return bool true se valido / true if valid
 */
function verifyCsrf(string $token): bool
{
    startSecureSession();
    return !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Genera il tag <meta> HTML con il token CSRF.
 * Generates the HTML <meta> tag with the CSRF token.
 *
 * Inserito nel <head> delle pagine protette; letto da JS con:
 *   document.querySelector('meta[name="csrf-token"]').content
 * Inserted in the <head> of protected pages; read by JS with the above snippet.
 */
function csrfMeta(): string
{
    return '<meta name="csrf-token" content="' . h(csrfToken()) . '">';
}


// ── Rate Limiting Login (basato su sessione / session-based) ──────────────────

/**
 * Verifica se il client può effettuare un nuovo tentativo di login.
 * Checks whether the client is allowed to make a new login attempt.
 *
 * Il conteggio è basato sulla sessione PHP, non sull'IP: questo è
 * intenzionale per evitare blocchi collaterali su IP condivisi (NAT).
 * Count is session-based, not IP-based: intentional to avoid collateral
 * blocking on shared IPs (NAT environments, corporate networks).
 *
 * Rimuove automaticamente i tentativi più vecchi di LOGIN_LOCKOUT_SEC
 * prima di contare, implementando una finestra scorrevole.
 * Automatically removes attempts older than LOGIN_LOCKOUT_SEC before
 * counting, implementing a sliding window.
 *
 * @return bool true = può tentare, false = bloccato
 */
function checkLoginRateLimit(): bool
{
    startSecureSession();
    $now      = time();
    // Filtra solo i tentativi nella finestra temporale attiva / Keep only attempts within the active time window
    $attempts = array_filter(
        $_SESSION['login_attempts'] ?? [],
        fn($t) => ($now - $t) < LOGIN_LOCKOUT_SEC
    );
    $_SESSION['login_attempts'] = array_values($attempts);
    return count($attempts) < LOGIN_MAX_ATTEMPTS;
}

/**
 * Registra un tentativo di login fallito nella sessione corrente.
 * Records a failed login attempt in the current session.
 */
function recordLoginAttempt(): void
{
    startSecureSession();
    $_SESSION['login_attempts'][] = time();
}

/**
 * Azzera il contatore dei tentativi di login (chiamato dopo login riuscito).
 * Resets the login attempt counter (called after successful login).
 */
function resetLoginAttempts(): void
{
    startSecureSession();
    $_SESSION['login_attempts'] = [];
}


// ── Migrazione DB incrementale / Incremental DB migration ────────────────────

/**
 * Aggiunge le colonne mancanti alla tabella utenti (migrazione incrementale).
 * Adds missing columns to the utenti table (incremental migration).
 *
 * Idempotente: le eccezioni PDO per colonne già esistenti vengono silenziate.
 * Idempotent: PDO exceptions for already-existing columns are silenced.
 *
 *   - `nome`   VARCHAR(100) : nome visualizzato dell'operatore
 *   - `attivo` TINYINT(1)   : flag enable/disable (default 1 = attivo)
 *   - `ruolo`  VARCHAR(20)  : 'admin' | 'operatore' (default 'operatore')
 *
 * Ruoli / Roles:
 *   'admin'     → può creare utenti, resettare password altrui, accede a utenti.php
 *   'operatore' → può usare l'app e cambiare solo la propria password
 *
 * @param PDO $pdo Connessione database / Database connection
 */
function migraUtenti(PDO $pdo): void
{
    try {
        $pdo->exec("ALTER TABLE utenti ADD COLUMN nome VARCHAR(100) NOT NULL DEFAULT '' AFTER email");
    } catch (PDOException) {
    }
    try {
        $pdo->exec("ALTER TABLE utenti ADD COLUMN attivo TINYINT(1) NOT NULL DEFAULT 1 AFTER nome");
    } catch (PDOException) {
    }
    try {
        $pdo->exec("ALTER TABLE utenti ADD COLUMN ruolo VARCHAR(20) NOT NULL DEFAULT 'operatore' AFTER attivo");
    } catch (PDOException) {
    }
}

// ── Helpers ruolo / Role helpers ──────────────────────────────────────

/**
 * Verifica se l'utente corrente ha ruolo 'admin'.
 * Checks whether the current user has the 'admin' role.
 */
function isAdmin(): bool
{
    startSecureSession();
    return ($_SESSION['user_ruolo'] ?? '') === 'admin';
}

/**
 * Richiede autenticazione + ruolo admin; redirige altrimenti.
 * Requires authentication + admin role; redirects otherwise.
 *
 * @param string $redirect URL di redirect per utenti non autenticati
 */
function requireAdmin(string $redirect = 'login.php'): void
{
    requireLogin($redirect);
    if (!isAdmin()) {
        http_response_code(403);
        header('Location: index.php?err=forbidden');
        exit;
    }
}


// ── Log Attività Utenti / User Activity Log ───────────────────────────────────

/**
 * Registra un'azione nel log di attività.
 * Records an action in the activity log.
 *
 * Usa una variabile statica $ready come guard per eseguire CREATE TABLE IF NOT EXISTS
 * una sola volta per richiesta HTTP (non ad ogni chiamata logActivity).
 * Uses a static $ready guard to run CREATE TABLE IF NOT EXISTS only once per
 * HTTP request (not on every logActivity call).
 *
 * L'intera funzione è avvolta in try/catch Throwable: il logging non deve
 * mai causare il crash dell'operazione principale.
 * The entire function is wrapped in try/catch Throwable: logging must never
 * crash the main operation.
 *
 * Campi registrati / Logged fields:
 *   - user_id    : ID utente dalla sessione (0 se non autenticato)
 *   - user_email : email utente (sovrascrivibile tramite parametro $email)
 *   - user_nome  : nome operatore dalla sessione
 *   - azione     : stringa identificativa evento (max 60 char)
 *   - dettagli   : dettagli aggiuntivi (max 2000 char)
 *   - ip         : indirizzo IP del client
 *
 * @param string $azione   Identificatore evento, es. 'login_ok', 'xml_generato'
 * @param string $dettagli Dettagli aggiuntivi facoltativi
 * @param string $email    Override email (usato prima che la sessione sia popolata)
 */
function logActivity(string $azione, string $dettagli = '', string $email = ''): void
{
    static $ready = false;  // Guard: evita CREATE TABLE ad ogni chiamata / Avoids CREATE TABLE on every call
    startSecureSession();
    try {
        $pdo = getDb();
        if (!$ready) {
            // Crea la tabella solo se non esiste (sicuro su re-deploy) / Creates table only if missing (safe on re-deploy)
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
            $ready = true;
        }
        $stmt = $pdo->prepare(
            "INSERT INTO activity_log (user_id, user_email, user_nome, azione, dettagli, ip)
             VALUES (:uid, :email, :nome, :azione, :dettagli, :ip)"
        );
        $stmt->execute([
            ':uid'      => $_SESSION['user_id']    ?? 0,
            ':email'    => $email ?: ($_SESSION['user_email'] ?? ''),
            ':nome'     => $_SESSION['user_nome']  ?? '',
            ':azione'   => substr($azione, 0, 60),      // Tronca a lunghezza colonna / Trim to column length
            ':dettagli' => substr($dettagli, 0, 2000),
            ':ip'       => $_SERVER['REMOTE_ADDR'] ?? '',
        ]);
    } catch (Throwable) {
    }  // Silenzioso: il log non blocca mai l'app / Silent: logging never blocks the app
}


// ── Helper di output / Output helpers ────────────────────────────────────────

/**
 * Escape sicuro per output HTML.
 * Safe escape for HTML output.
 *
 * Wrapper di htmlspecialchars con ENT_QUOTES|ENT_HTML5 e charset UTF-8.
 * Wrapper around htmlspecialchars with ENT_QUOTES|ENT_HTML5 and UTF-8.
 * Previene XSS in qualsiasi contesto HTML (attributi, testo, URL).
 * Prevents XSS in any HTML context (attributes, text, URLs).
 *
 * @param string $s Stringa da sanitizzare / String to sanitize
 * @return string Stringa HTML-safe / HTML-safe string
 */
function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Termina la richiesta con una risposta JSON di successo.
 * Terminates the request with a JSON success response.
 *
 * Imposta Content-Type, Cache-Control e HTTP status code, poi chiama exit.
 * Sets Content-Type, Cache-Control and HTTP status code, then calls exit.
 * Tutte le API AJAX usano questa funzione per le risposte OK.
 * All AJAX APIs use this function for OK responses.
 *
 * @param array $data  Dati aggiuntivi da includere nella risposta / Additional data for response
 * @param int   $code  HTTP status code (default 200)
 */
function jsonOk(array $data = [], int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => true] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Termina la richiesta con una risposta JSON di errore.
 * Terminates the request with a JSON error response.
 *
 * @param string $msg  Messaggio di errore leggibile dall'utente / User-readable error message
 * @param int    $code HTTP status code (default 400 Bad Request)
 */
function jsonErr(string $msg, int $code = 400): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Valida e normalizza un codice IBAN.
 * Validates and normalizes an IBAN code.
 *
 * Rimuove spazi, converte in maiuscolo e verifica la struttura formale:
 * 2 lettere paese + 2 cifre di controllo + fino a 30 alfanumerici.
 * Removes spaces, converts to uppercase and checks formal structure:
 * 2 country letters + 2 check digits + up to 30 alphanumerics.
 *
 * NOTA: valida solo la struttura, NON esegue il checksum MOD-97.
 * NOTE: validates structure only, does NOT perform the MOD-97 checksum.
 *
 * @param string $iban IBAN grezzo (con o senza spazi) / Raw IBAN (with or without spaces)
 * @return string|false IBAN normalizzato oppure false se non valido / Normalized IBAN or false if invalid
 */
function validaIban(string $iban): string|false
{
    $iban = strtoupper(preg_replace('/\s+/', '', $iban));
    return preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{1,30}$/', $iban) ? $iban : false;
}

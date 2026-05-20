<?php
/**
 * api_utenti.php — Endpoint AJAX per la gestione utenti (solo admin)
 * ──────────────────────────────────────────────────────────────────
 * Tutte le route richiedono: sessione admin + CSRF (POST).
 *
 * Azioni disponibili (?azione=...):
 *   lista          GET  → elenco utenti
 *   crea           POST → crea operatore, invia password via email
 *   toggle_attivo  POST → abilita/disabilita utente
 *   reset_password POST → genera nuova password, invia email
 */
declare(strict_types=1);
require_once __DIR__ . '/db.php';
requireAdmin();

header('Content-Type: application/json; charset=UTF-8');

$azione = $_GET['azione'] ?? '';

try {
    $pdo = getDb();

    // ── lista ────────────────────────────────────────────────────────
    if ($azione === 'lista') {
        $rows = $pdo->query(
            "SELECT id, email, nome, ruolo, attivo, created_at
             FROM utenti ORDER BY ruolo DESC, nome ASC"
        )->fetchAll();
        echo jsonOk(['utenti' => $rows]);
        exit;
    }

    // Tutte le azioni seguenti sono POST e richiedono CSRF
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo jsonErr('Metodo non consentito', 405);
        exit;
    }
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        echo jsonErr('Token di sicurezza non valido. Ricaricare la pagina.', 403);
        exit;
    }

    // ── crea ─────────────────────────────────────────────────────────
    if ($azione === 'crea') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $nome  = trim($_POST['nome'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo jsonErr('Email non valida');
            exit;
        }
        $nome = $nome !== '' ? substr($nome, 0, 100) : 'Operatore';

        $plainPwd = bin2hex(random_bytes(10));
        $hash     = password_hash($plainPwd, PASSWORD_BCRYPT, ['cost' => 12]);

        $stmt = $pdo->prepare(
            "INSERT INTO utenti (email, nome, ruolo, password_hash)
             VALUES (:email, :nome, 'operatore', :hash)"
        );
        $stmt->execute([':email' => $email, ':nome' => $nome, ':hash' => $hash]);
        $newId = (int)$pdo->lastInsertId();

        logActivity('utente_creato', "Creato operatore: {$email}");
        _inviaPasswordEmail($email, $nome, $plainPwd);

        echo jsonOk([
            'id'       => $newId,
            'email'    => $email,
            'nome'     => $nome,
            'password' => $plainPwd,
        ]);
        exit;
    }

    // ── toggle_attivo ────────────────────────────────────────────────
    if ($azione === 'toggle_attivo') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) { echo jsonErr('ID non valido'); exit; }

        $row = $pdo->prepare("SELECT ruolo, attivo FROM utenti WHERE id = ?");
        $row->execute([$id]);
        $u = $row->fetch();
        if (!$u) { echo jsonErr('Utente non trovato', 404); exit; }
        if ($u['ruolo'] === 'admin') { echo jsonErr('Non puoi disabilitare l\'admin'); exit; }

        $nuovo = $u['attivo'] ? 0 : 1;
        $pdo->prepare("UPDATE utenti SET attivo = ? WHERE id = ?")->execute([$nuovo, $id]);
        logActivity('utente_toggle', "Utente #{$id} attivo=" . $nuovo);

        echo jsonOk(['attivo' => $nuovo]);
        exit;
    }

    // ── elimina ──────────────────────────────────────────────────────
    if ($azione === 'elimina') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) { echo jsonErr('ID non valido'); exit; }

        $row = $pdo->prepare("SELECT email, ruolo FROM utenti WHERE id = ?");
        $row->execute([$id]);
        $u = $row->fetch();
        if (!$u) { echo jsonErr('Utente non trovato', 404); exit; }
        if ($u['ruolo'] === 'admin') { echo jsonErr('Non è possibile eliminare un account admin.'); exit; }
        if ($id === (int)($_SESSION['user_id'] ?? 0)) {
            echo jsonErr('Non puoi eliminare il tuo stesso account.');
            exit;
        }

        $pdo->prepare("DELETE FROM utenti WHERE id = ?")->execute([$id]);
        logActivity('utente_eliminato', "Eliminato utente: {$u['email']}");
        echo jsonOk(['email' => $u['email']]);
        exit;
    }

    // ── reset_password ───────────────────────────────────────────────
    if ($azione === 'reset_password') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) { echo jsonErr('ID non valido'); exit; }

        $row = $pdo->prepare("SELECT email, nome FROM utenti WHERE id = ?");
        $row->execute([$id]);
        $u = $row->fetch();
        if (!$u) { echo jsonErr('Utente non trovato', 404); exit; }

        $plainPwd = bin2hex(random_bytes(10));
        $hash     = password_hash($plainPwd, PASSWORD_BCRYPT, ['cost' => 12]);

        $pdo->prepare("UPDATE utenti SET password_hash = ? WHERE id = ?")->execute([$hash, $id]);
        logActivity('password_reset', "Reset password utente: {$u['email']}");
        _inviaPasswordEmail($u['email'], $u['nome'], $plainPwd, reset: true);

        echo jsonOk(['password' => $plainPwd, 'email' => $u['email']]);
        exit;
    }

    echo jsonErr('Azione non riconosciuta', 400);

} catch (Throwable $e) {
    error_log('[API-UTENTI] ' . $e->getMessage());
    echo jsonErr('Errore interno del server', 500);
}

// ── Helper: invia email con la password ──────────────────────────────
function _inviaPasswordEmail(string $email, string $nome, string $pwd, bool $reset = false): void
{
    $appUrl   = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
              . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
              . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/login.php';

    $nomeSafe  = htmlspecialchars($nome,  ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $emailSafe = htmlspecialchars($email, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $appUrlSafe = htmlspecialchars($appUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    $azione   = $reset ? 'reimpostata' : 'creata';
    $titolo   = $reset
        ? 'SEPA CBI Generator — Reset password'
        : 'SEPA CBI Generator — Benvenuto/a!';
    $subject  = '=?UTF-8?B?' . base64_encode($titolo) . '?=';
    $boundary = 'sepa_' . bin2hex(random_bytes(8));

    $textPart = <<<TEXT
Gentile {$nome},

la tua password per SEPA CBI Generator è stata {$azione}.

Email:    {$email}
Password: {$pwd}

Accedi qui: {$appUrl}

Ti consigliamo di cambiare questa password al primo accesso
usando la pagina "Cambia Password" disponibile nel menu.

─────────────────────────────────────────────────
SEPA CBI Generator — messaggio automatico
TEXT;

    $htmlPart = <<<HTML
<!DOCTYPE html>
<html lang="it">
<head><meta charset="utf-8"></head>
<body style="margin:0;padding:0;background:#f0f2f5;font-family:Arial,sans-serif">
<div style="max-width:560px;margin:30px auto;background:#fff;border-radius:8px;
            overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.08)">
  <div style="background:#2e7b32;padding:24px 32px">
    <h1 style="margin:0;color:#fff;font-size:20px">SEPA CBI Generator</h1>
    <p style="margin:4px 0 0;color:#a5d6a7;font-size:12px">Credenziali di accesso — {$azione}</p>
  </div>
  <div style="padding:28px 32px">
    <p style="color:#333;font-size:14px;margin-bottom:20px">
      Gentile <strong>{$nomeSafe}</strong>, la tua password è stata {$azione}.
    </p>
    <div style="background:#e8f5e9;border:1px solid #a5d6a7;border-radius:8px;padding:18px 22px;margin-bottom:22px">
      <p style="margin:0 0 10px;font-weight:700;color:#1b5e20;font-size:12px;text-transform:uppercase">🔑 Credenziali</p>
      <table style="border-collapse:collapse">
        <tr>
          <td style="padding:4px 12px 4px 0;color:#555;font-size:13px">Email</td>
          <td style="padding:4px 0;font-weight:600;color:#1a1a2e;font-size:13px">{$emailSafe}</td>
        </tr>
        <tr>
          <td style="padding:4px 12px 4px 0;color:#555;font-size:13px">Password</td>
          <td style="padding:4px 0">
            <code style="background:#fff;border:1px solid #c8e6c9;border-radius:4px;
                         padding:3px 10px;font-size:16px;letter-spacing:2px">{$pwd}</code>
          </td>
        </tr>
      </table>
    </div>
    <div style="text-align:center;margin-bottom:22px">
      <a href="{$appUrlSafe}" style="background:#2e7b32;color:#fff;text-decoration:none;
         padding:12px 28px;border-radius:6px;font-weight:700;font-size:13px;display:inline-block">
        → Accedi all'applicazione
      </a>
    </div>
    <div style="background:#fff8e1;border-left:4px solid #ffc107;padding:10px 14px;
                font-size:12px;color:#5d4037;border-radius:0 4px 4px 0">
      Cambia questa password al primo accesso tramite il menu "🔑 Password".
    </div>
  </div>
  <div style="background:#f5f5f5;padding:14px 32px;border-top:1px solid #eee;
              font-size:11px;color:#999;text-align:center">
    SEPA CBI Generator — messaggio automatico
  </div>
</div>
</body>
</html>
HTML;

    $headers = implode("\r\n", [
        'From: SEPA CBI Generator <noreply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        'X-Mailer: PHP/' . phpversion(),
    ]);

    $message = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n"
             . $textPart . "\r\n\r\n"
             . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n"
             . $htmlPart . "\r\n\r\n"
             . "--{$boundary}--";

    @mail($email, $subject, $message, $headers);
}

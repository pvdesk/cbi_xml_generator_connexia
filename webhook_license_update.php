<?php
/**
 * webhook_license_update.php — Ricezione webhook di aggiornamento licenza da Sito Connexia
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

// Fallback per getallheaders() in ambienti CGI/FastCGI
if (!function_exists('getallheaders')) {
    function getallheaders() {
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (substr($name, 0, 5) == 'HTTP_') {
                $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))))] = $value;
            }
        }
        return $headers;
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

// Ottieni la firma inviata nell'header
$headers = array_change_key_case(getallheaders(), CASE_LOWER);
$sentSignature = $headers['x-connexia-signature'] ?? '';

// Ottieni il payload crudo della richiesta
$payload = file_get_contents('php://input');

// Leggi la chiave segreta configurata (con fallback)
$secret = defined('CONNEXIA_WEBHOOK_SECRET') && CONNEXIA_WEBHOOK_SECRET !== '' ? CONNEXIA_WEBHOOK_SECRET : 'signature_secret_key_here';

// Verifica la firma HMAC
$computedSignature = hash_hmac('sha256', $payload, $secret);

if (!hash_equals($computedSignature, $sentSignature)) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Firma non valida']);
    exit;
}

// Decodifica il payload JSON
$data = json_decode($payload, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'JSON non valido']);
    exit;
}

$stato = $data['stato'] ?? ''; // 'attiva' o 'sospesa'
$dataFine = $data['data_fine'] ?? null;

if (empty($stato)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Stato mancante nel payload']);
    exit;
}

// Mappa allo stato locale: "attiva" -> "attivo", "sospesa" -> "scaduto" (o "sospeso" in base all'enum)
$statoLocale = ($stato === 'attiva') ? 'attivo' : 'scaduto';

try {
    $pdo = getDb();
    
    // Aggiorna l'unico record (id = 1) nella tabella impostazioni_azienda
    if (isset($data['data_fine'])) {
        $stmt = $pdo->prepare("
            UPDATE impostazioni_azienda
            SET stato_abbonamento = ?,
                data_scadenza_abbonamento = ?,
                updated_at = NOW()
            WHERE id = 1
        ");
        $stmt->execute([$statoLocale, $data['data_fine']]);
    } else {
        $stmt = $pdo->prepare("
            UPDATE impostazioni_azienda
            SET stato_abbonamento = ?,
                updated_at = NOW()
            WHERE id = 1
        ");
        $stmt->execute([$statoLocale]);
    }

    header('Content-Type: application/json');
    echo json_encode(['success' => true]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Errore interno del database: ' . $e->getMessage()]);
    exit;
}

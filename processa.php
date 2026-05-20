<?php
declare(strict_types=1);

// Limiti estesi per distinte con molti record (100+)
// max_input_vars non è modificabile via ini_set: viene da .htaccess / .user.ini
@ini_set('max_execution_time', '120');
@ini_set('memory_limit',       '256M');
// Impedisce che notice/warning PHP vengano scritti nell'output XML
ini_set('display_errors', '0');
// Output buffering: cattura qualsiasi output imprevisto prima di inviare il file
ob_start();

/**
 * processa.php — Backend AJAX per la generazione XML SEPA CBI
 *                AJAX backend for SEPA CBI XML generation
 *
 * Riceve una richiesta POST multipart con:
 * Receives a multipart POST request with:
 *
 *   csv    (file)   — CSV degli importi: colonne MATR, IMPORTO (+ opzionale RAGIONE_SOCIALE)
 *                     Amounts CSV: columns MATR, IMPORTO (+ optional RAGIONE_SOCIALE)
 *
 *   config (JSON)   — Parametri aziendali:
 *                     Company parameters:
 *                     { cuc, nome, iban, abi, data, causale, descr, formato_xml }
 *
 *   gruppi (JSON)   — Array di nomi gruppo per filtro (opzionale)
 *                     Array of group names for filtering (optional)
 *
 *   modalita        — "singolo" (default) o "multiplo" (un XML per gruppo → ZIP)
 *                     "singolo" (default) or "multiplo" (one XML per group → ZIP)
 *
 * L'anagrafica dipendenti (IBAN, ragione sociale, ecc.) viene letta dal DATABASE.
 * Employee registry (IBAN, name, etc.) is read from the DATABASE.
 *
 * Risposta in caso di successo:
 * Response on success:
 *   - Modalità singolo : Content-Type application/xml  + file XML in download
 *     Single mode      : Content-Type application/xml  + XML file as download
 *   - Modalità multiplo: Content-Type application/zip  + archivio ZIP in download
 *     Multi mode       : Content-Type application/zip  + ZIP archive as download
 *
 * Header personalizzati nella risposta / Custom response headers:
 *   X-NbOfTxs  : numero transazioni nel file / transaction count
 *   X-CtrlSum  : somma di controllo importi (format "1234,56")
 *   X-FileName : nome file suggerito per il download
 *
 * Risposta in caso di errore:
 * Response on error:
 *   HTTP 4xx/5xx + testo piano leggibile dall'utente
 *   HTTP 4xx/5xx + plain text readable by the user
 *
 * Flusso di esecuzione / Execution flow:
 *   1. Autenticazione + CSRF
 *   2. Caricamento libreria SEPA e Composer
 *   3. Validazione e sanitizzazione config JSON
 *   4. Ricezione e salvataggio CSV temporaneo in tmp/
 *   5. Decisione modalità: singolo vs multiplo → ZIP
 *   6a. ZIP: loop per gruppo → SepaGenerator::eseguiDaDb() → addFromString in ZIP
 *   6b. Singolo: SepaGenerator::eseguiDaDb() → XML file
 *   7. Pulizia file temporanei (inclusi file sepa_* vecchi > 1 ora)
 *   8. Header HTTP + streaming file al browser
 */

// ── 1. Autenticazione ─────────────────────────────────────────────────────────
// Richiede sessione attiva; redirige a login.php se non autenticato
// Requires active session; redirects to login.php if unauthenticated
require_once __DIR__ . '/db.php';
requireLogin();

// ── Accetta solo richieste POST ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo non consentito.');
}

// ── 1b. Verifica token CSRF ───────────────────────────────────────────────────
// Il token è inviato come campo hidden nel form di Step 3 (index.php)
// Token is sent as hidden field in Step 3 form (index.php)
$csrfToken = $_POST['csrf_token'] ?? '';
if (!verifyCsrf($csrfToken)) {
    http_response_code(403);
    exit('Token di sicurezza non valido. Ricaricare la pagina e riprovare.');
}

// ── 2. Carica la libreria SEPA ────────────────────────────────────────────────
// Contiene SepaGenerator, SepaXmlGenerator, LetturaXls, LetturaCsv, LetturaDb
// Contains SepaGenerator, SepaXmlGenerator, LetturaXls, LetturaCsv, LetturaDb
require_once __DIR__ . '/sepa_lib.php';

// ── 2b. Carica Composer (PhpSpreadsheet) ──────────────────────────────────────
// Richiesto per compatibilità con lettura XLS anche in modalità DB
// Required for compatibility with XLS reading even in DB mode
$autoload = __DIR__ . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    http_response_code(500);
    exit("Dipendenze Composer non installate.\nEsegui: composer install --no-dev");
}
require_once $autoload;

// ── Crea tabelle storico al primo avvio (idempotente) ─────────────────────────
// Separato da salvaStorico() per garantire che le tabelle esistano sempre.
// Separated from salvaStorico() to guarantee tables always exist before INSERT.
try {
    migraStoricoImporti(getDb());
} catch (Throwable $ex) {
    error_log('[SEPA storico] Impossibile creare tabelle storico: ' . $ex->getMessage());
}

// ── Helper: salva storico importi nel DB dopo generazione riuscita ────────────
// Le tabelle storico_distinte e storico_righe sono già state create sopra.
// Se il salvataggio fallisce non blocca mai la generazione/download XML.
function salvaStorico(PDO $pdo, string $csvTmp, array $xmlConfig, string $tipo): void
{
    try {
        $csvData = LetturaCsv::leggi($csvTmp);
        if (empty($csvData)) return;

        $mese = substr($xmlConfig['data_esec'], 0, 7);  // YYYY-MM
        $nTx  = count($csvData);
        $tot  = array_sum(array_column($csvData, 'importo'));

        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "INSERT INTO storico_distinte
             (tipo, ragione_sociale_az, data_esecuzione, mese, n_transazioni, totale, causale, descr, user_id, user_email)
             VALUES (:tipo,:az,:data,:mese,:ntx,:tot,:causale,:descr,:uid,:email)"
        );
        $stmt->execute([
            ':tipo'    => $tipo,
            ':az'      => substr($xmlConfig['nome_az'], 0, 70),
            ':data'    => $xmlConfig['data_esec'],
            ':mese'    => $mese,
            ':ntx'     => $nTx,
            ':tot'     => round($tot, 2),
            ':causale' => $xmlConfig['causale'],
            ':descr'   => substr($xmlConfig['descr'] ?? '', 0, 70),
            ':uid'     => $_SESSION['user_id']    ?? 0,
            ':email'   => $_SESSION['user_email'] ?? '',
        ]);
        $distintoId = (int)$pdo->lastInsertId();

        $stmtR = $pdo->prepare(
            "INSERT INTO storico_righe (distinta_id, matr, ragione_sociale, importo, causale)
             VALUES (:did,:matr,:rs,:imp,:caus)"
        );
        foreach ($csvData as $row) {
            $stmtR->execute([
                ':did'  => $distintoId,
                ':matr' => substr($row['matr'],            0, 20),
                ':rs'   => substr($row['ragione_sociale'], 0, 70),
                ':imp'  => $row['importo'],
                ':caus' => substr($row['causale'] ?? '',   0, 140),
            ]);
        }

        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[SEPA storico] Errore salvataggio: ' . $ex->getMessage());
        // Scrive anche in un file di log accessibile per diagnosi
        // Also writes to an accessible log file for diagnosis
        @file_put_contents(
            __DIR__ . '/tmp/storico_errors.log',
            date('[Y-m-d H:i:s] ') . $ex->getMessage() . "\n",
            FILE_APPEND | LOCK_EX
        );
    }
}

// ── 2c. Crea cartella tmp se non esiste ───────────────────────────────────────
// Cartella per file temporanei XML/ZIP prima del download
// Folder for temporary XML/ZIP files before download
$tmpDir = __DIR__ . '/tmp';
if (!is_dir($tmpDir)) {
    if (!mkdir($tmpDir, 0750, true)) {
        http_response_code(500);
        exit('Impossibile creare la cartella temporanea.');
    }
    // Blocca l'accesso web diretto alla cartella (security hardening)
    // Block direct web access to the folder (security hardening)
    file_put_contents($tmpDir . '/.htaccess', "Deny from all\n");
}

// ── 3. Leggi e valida il JSON di configurazione ───────────────────────────────
$rawConfig = $_POST['config'] ?? '';
if (!$rawConfig) {
    http_response_code(400);
    exit('Parametro config mancante.');
}

try {
    $config = json_decode($rawConfig, true, 512, JSON_THROW_ON_ERROR);
} catch (\JsonException) {
    $config = null;
}
if (!is_array($config)) {
    http_response_code(400);
    exit('Config JSON non valido.');
}

// Campi obbligatori nella config / Required config fields
$required = ['cuc', 'nome', 'iban', 'abi', 'data', 'causale', 'descr'];
foreach ($required as $k) {
    if (empty($config[$k])) {
        http_response_code(400);
        exit("Parametro config mancante: $k");
    }
}

// ── 3b. Sanitizzazione parametri config ───────────────────────────────────────
// Ogni campo viene normalizzato con regex sicure per prevenire injection in XML
// Each field is normalized with safe regexes to prevent XML injection

// CUC: Codice ABI Mittente — solo alfanumerico maiuscolo (es. "02008")
// CUC: Sender ABI Code — uppercase alphanumeric only
$config['cuc'] = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $config['cuc']));

// IBAN aziendale: rimuovi spazi, maiuscolo
// Company IBAN: remove spaces, uppercase
$config['iban'] = strtoupper(preg_replace('/\s+/', '', $config['iban']));

// ABI: solo cifre (codice banca a 5 cifre)
// ABI: digits only (5-digit bank code)
$config['abi'] = preg_replace('/\D/', '', $config['abi']);

// Causale: whitelist SALA (stipendi) o SUPP (supplementi/bonus)
// Causale: whitelist SALA (salaries) or SUPP (supplements/bonuses)
$config['causale'] = in_array($config['causale'], ['SALA', 'SUPP'], true)
    ? $config['causale'] : 'SALA';

// Data esecuzione: solo cifre e trattini (formato YYYY-MM-DD)
// Execution date: digits and hyphens only (YYYY-MM-DD format)
$config['data'] = preg_replace('/[^0-9\-]/', '', $config['data']);

// Ragione sociale e descrizione: strip HTML, max 70 caratteri SEPA
// Company name and description: strip HTML, max 70 SEPA chars
$config['nome']      = substr(strip_tags($config['nome']),       0, 70);
$config['descr']     = substr(strip_tags($config['descr']),      0, 70);
// Indirizzo e città azienda (facoltativi, usati per PstlAdr in Dbtr)
// Company address and city (optional, used for PstlAdr in Dbtr)
$config['indirizzo'] = substr(strip_tags($config['indirizzo'] ?? ''), 0, 70);
$config['localita']  = substr(strip_tags($config['localita']  ?? ''), 0, 70);

// Validazione struttura IBAN (pattern CBI: paese 2L + check 2N + BBAN max 30AN)
// IBAN structure validation (CBI pattern: country 2L + check 2N + BBAN max 30AN)
if (!preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{1,30}$/', $config['iban'])) {
    http_response_code(400);
    exit('IBAN aziendale non valido: ' . htmlspecialchars($config['iban']));
}

// Validazione formato data ISO 8601
// ISO 8601 date format validation
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $config['data'])) {
    http_response_code(400);
    exit('Data non valida: ' . htmlspecialchars($config['data']));
}

// ── 4. Ricevi e salva il file CSV degli importi ───────────────────────────────
// Il CSV contiene le righe MATR;IMPORTO create dal wizard Step 3
// The CSV contains MATR;IMPORTO rows created by the Step 3 wizard
if (empty($_FILES['csv']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) {
    $codErr = $_FILES['csv']['error'] ?? 'n/a';
    http_response_code(400);
    exit("File CSV mancante o errore di upload (codice: $codErr).");
}

// Accetta solo .csv e .txt (alcuni sistemi nominano i CSV con estensione .txt)
// Accept only .csv and .txt (some systems save CSVs with .txt extension)
$csvExt = strtolower(pathinfo($_FILES['csv']['name'], PATHINFO_EXTENSION));
if (!in_array($csvExt, ['csv', 'txt'], true)) {
    http_response_code(400);
    exit('Il file importi deve essere .csv o .txt');
}

// Nome file univoco con uniqid per prevenire collisioni (race condition)
// Unique file name with uniqid to prevent collisions (race condition)
$uid    = uniqid('sepa_', true);
$csvTmp = $tmpDir . '/' . $uid . '_importi.csv';
if (!move_uploaded_file($_FILES['csv']['tmp_name'], $csvTmp)) {
    http_response_code(500);
    exit('Impossibile salvare il file CSV temporaneo.');
}

// ── 5. Parse gruppi e modalità ────────────────────────────────────────────────
$rawGruppi = $_POST['gruppi'] ?? '[]';
try {
    $gruppi = json_decode($rawGruppi, true, 512, JSON_THROW_ON_ERROR);
} catch (\JsonException) {
    $gruppi = [];
}
if (!is_array($gruppi)) $gruppi = [];
// Sanitizza ogni nome gruppo: strip HTML, trim, max 35 caratteri
// Sanitize each group name: strip HTML, trim, max 35 chars
$gruppi    = array_values(array_filter(
    array_map(fn($g) => substr(strip_tags(trim($g)), 0, 35), $gruppi),
    fn($g) => $g !== ''
));

// Modalità: "singolo" = un XML, "multiplo" = un XML per gruppo in ZIP
$modalita = in_array($_POST['modalita'] ?? '', ['singolo', 'multiplo'], true)
    ? $_POST['modalita'] : 'singolo';

// Tipo distinta: STIP (dipendenti) o BONI (fornitori)
$tabella = ($_POST['tipo'] ?? 'STIP') === 'BONI' ? 'fornitori' : 'dipendenti';

// ── Costruisce l'array di configurazione per SepaGenerator ───────────────────
// Build the configuration array for SepaGenerator
$xmlConfig = [
    'cuc'        => $config['cuc'],
    'nome_az'    => $config['nome'],
    'iban_az'    => $config['iban'],
    'abi_az'     => $config['abi'],
    'data_esec'  => $config['data'],
    'causale'    => $config['causale'],
    'descr'      => $config['descr'],
    // formato_xml: whitelist su valori CBI ammessi / whitelist on allowed CBI values
    'formato_xml'=> in_array($config['formato_xml'] ?? '', ['00.04.00', '00.04.01'], true)
                   ? $config['formato_xml'] : '00.04.01',
    'indirizzo'  => $config['indirizzo'],
    'localita'   => $config['localita'],
];

// Suffisso YYYYMM per i nomi file (es. 202501)
// YYYYMM suffix for file names (e.g. 202501)
$mese = date('Ym', strtotime($config['data']));

// ── 5b. Decide se generare ZIP (multiplo con più di un gruppo) ────────────────
// Decides whether to generate ZIP (multiplo mode with more than one group)
$doZip        = false;
$gruppiPerZip = [];

if ($modalita === 'multiplo') {
    if (empty($gruppi)) {
        // Nessun gruppo specificato: usa tutti i gruppi distinti presenti in DB
        // No group specified: use all distinct groups present in DB
        // $tabella è già whitelisted a 'dipendenti'|'fornitori' (riga sopra)
        $stmtG        = getDb()->query("SELECT DISTINCT gruppo FROM `$tabella` WHERE gruppo != '' ORDER BY gruppo");
        $gruppiPerZip = $stmtG->fetchAll(PDO::FETCH_COLUMN);
    } else {
        $gruppiPerZip = $gruppi;
    }
    if (count($gruppiPerZip) > 1) {
        $doZip = true;  // Più di un gruppo → ZIP con un XML per gruppo
    } else {
        // Un solo gruppo → genera XML singolo filtrato (non serve ZIP)
        // Single group → generate single filtered XML (no ZIP needed)
        $gruppi = $gruppiPerZip;
    }
}


// ══════════════════════════════════════════════════════════════════════════════
//  6a. MODALITÀ ZIP — un XML per gruppo, tutti compressi in un archivio .zip
//  6a. ZIP MODE    — one XML per group, all compressed into a .zip archive
// ══════════════════════════════════════════════════════════════════════════════
// Sanitizza la descrizione per il nome file
$safeDescr = preg_replace('/[^A-Za-z0-9_\-]/', '_', str_replace(' ', '_', $config['descr'] ?? ''));
$safeDescr = trim($safeDescr, '_') ?: 'xml';

if ($doZip) {
    if (!class_exists('ZipArchive')) {
        @unlink($csvTmp);
        http_response_code(500);
        exit('Estensione PHP ZipArchive non disponibile sul server.');
    }

    $zipOutput = $tmpDir . '/' . $uid . '_output.zip';
    $zip = new ZipArchive();
    if ($zip->open($zipOutput, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        @unlink($csvTmp);
        http_response_code(500);
        exit('Impossibile creare il file ZIP temporaneo.');
    }

    $totNTx = 0;
    $totTot = 0.0;
    $errori = [];

    // ── Loop per gruppo: genera un XML per ciascuno e lo aggiunge allo ZIP ──
    // Loop per group: generates one XML for each and adds it to the ZIP
    foreach ($gruppiPerZip as $gruppo) {
        // Nome sicuro per il file (rimuove caratteri non-alfanumerici)
        // Safe file name (removes non-alphanumeric characters)
        $safeG  = preg_replace('/[^A-Z0-9]/i', '_', $gruppo);
        $tmpXml = $tmpDir . '/' . $uid . '_' . $safeG . '.xml';

        try {
            $res = SepaGenerator::eseguiDaDb(
                pdo:        getDb(),
                pathCsv:    $csvTmp,
                pathOutput: $tmpXml,
                config:     $xmlConfig,
                gruppi:     [$gruppo],
                tabella:    $tabella
            );
            $totNTx += $res['nTx'];
            $totTot += $res['totale'];

            // Legge il file XML generato e lo aggiunge allo ZIP in memoria
            // Reads the generated XML file and adds it to the ZIP in memory
            $xmlCnt = file_get_contents($tmpXml);
            @unlink($tmpXml);  // Elimina subito il file tmp / Delete temp file immediately
            if ($xmlCnt !== false) {
                $xmlName = 'xml_' . $safeDescr . '_' . $safeG . '_' . $config['data'] . '.xml';
                $zip->addFromString($xmlName, $xmlCnt);
            }
        } catch (Throwable $e) {
            @unlink($tmpXml);
            $errori[] = "Gruppo '{$gruppo}': " . $e->getMessage();
        }
    }

    $zip->close();

    // Salva storico prima di eliminare il CSV (solo se almeno una tx generata)
    if ($totNTx > 0) {
        $tipoStorico = $tabella === 'fornitori' ? 'BONI' : 'STIP';
        salvaStorico(getDb(), $csvTmp, $xmlConfig, $tipoStorico);
    }
    @unlink($csvTmp);

    // ── 7. Pulizia file sepa_* più vecchi di 1 ora ────────────────────────────
    // Clean up sepa_* files older than 1 hour
    foreach (glob($tmpDir . '/sepa_*') ?: [] as $f) {
        if (is_file($f) && filemtime($f) < time() - 3600) @unlink($f);
    }

    // Se nessuna transazione fu generata, restituisce errore
    // If no transactions were generated, return error
    if ($totNTx === 0) {
        @unlink($zipOutput);
        http_response_code(422);
        exit('Nessuna transazione generata per i gruppi selezionati.' .
            (empty($errori) ? '' : "\n" . implode("\n", $errori)));
    }

    $zipContent = file_get_contents($zipOutput);
    @unlink($zipOutput);

    $fileName = 'xml_' . $safeDescr . '_' . $config['data'] . '_MULTI.zip';

    // ── 8. Header HTTP + streaming ZIP al browser ─────────────────────────────
    // HTTP headers + stream ZIP to browser
    logActivity('genera_xml_multi',
        "$totNTx transazioni, totale €" . number_format($totTot, 2, ',', '.') . ", file: $fileName"
    );
    ob_end_clean();  // Scarta qualsiasi output imprevisto accumulato nel buffer
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('Content-Length: ' . strlen($zipContent));
    header('X-NbOfTxs: ' . $totNTx);
    header('X-CtrlSum: ' . number_format($totTot, 2, ',', '.'));
    header('X-FileName: ' . $fileName);
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    echo $zipContent;
    exit;
}


// ══════════════════════════════════════════════════════════════════════════════
//  6b. MODALITÀ SINGOLO — un unico file XML
//  6b. SINGLE MODE     — a single XML file
//
//  Se $gruppi è non-vuoto, SepaGenerator filtra i dipendenti per quei gruppi.
//  If $gruppi is non-empty, SepaGenerator filters employees by those groups.
// ══════════════════════════════════════════════════════════════════════════════
$xmlOutput = $tmpDir . '/' . $uid . '_output.xml';

try {
    SepaGenerator::eseguiDaDb(
        pdo:        getDb(),
        pathCsv:    $csvTmp,
        pathOutput: $xmlOutput,
        config:     $xmlConfig,
        gruppi:     $gruppi,
        tabella:    $tabella
    );
} catch (Throwable $e) {
    @unlink($csvTmp);
    http_response_code(422);
    exit($e->getMessage());  // Messaggio di errore leggibile dall'utente / User-readable error
}

// Salva storico prima di eliminare il CSV
$tipoStorico = $tabella === 'fornitori' ? 'BONI' : 'STIP';
salvaStorico(getDb(), $csvTmp, $xmlConfig, $tipoStorico);
@unlink($csvTmp);

// ── 7. Pulizia file temporanei vecchi ─────────────────────────────────────────
// Clean up old temporary files
foreach (glob($tmpDir . '/sepa_*') ?: [] as $f) {
    if (is_file($f) && filemtime($f) < time() - 3600) @unlink($f);
}

if (!file_exists($xmlOutput)) {
    http_response_code(500);
    exit('File XML non generato. Controllare i log del server.');
}

$xmlContent = file_get_contents($xmlOutput);
@unlink($xmlOutput);

if ($xmlContent === false || strlen($xmlContent) < 100) {
    http_response_code(500);
    exit('File XML vuoto o corrotto.');
}

// ── Estrai statistiche dall'XML per gli header personalizzati ─────────────────
// Extract stats from XML for custom response headers
// (Le statistiche sono già nel XML; le re-leggiamo per evitare variabili globali)
// (Stats are already in the XML; we re-read them to avoid global variables)
$nTx = '—';
$tot = '—';
if (preg_match('/<NbOfTxs>(\d+)<\/NbOfTxs>/', $xmlContent, $m)) {
    $nTx = $m[1];
}
if (preg_match('/<CtrlSum>([\d.]+)<\/CtrlSum>/', $xmlContent, $m)) {
    $tot = number_format((float)$m[1], 2, ',', '.');
}

// Nome file: xml_Causale_DataEsecuzione.xml
$fileName = 'xml_' . $safeDescr . '_' . $config['data'] . '.xml';

// ── 8. Header HTTP + streaming XML al browser ─────────────────────────────────
// HTTP headers + stream XML to browser
logActivity('genera_xml', "$nTx transazioni, totale €$tot, file: $fileName");
ob_end_clean();  // Scarta qualsiasi output imprevisto accumulato nel buffer
header('Content-Type: application/xml; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Content-Length: ' . strlen($xmlContent));
header('X-NbOfTxs: ' . $nTx);   // Numero transazioni / Transaction count
header('X-CtrlSum: ' . $tot);   // Somma di controllo / Control sum
header('X-FileName: ' . $fileName);
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

echo $xmlContent;
exit;

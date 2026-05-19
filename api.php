<?php
/**
 * api.php — Endpoint AJAX JSON per la gestione dell'anagrafica dipendenti
 *            AJAX JSON endpoint for employee registry management
 *
 * Tutte le route richiedono autenticazione (requireLogin()).
 * Le operazioni di scrittura (POST) richiedono anche il token CSRF.
 * All routes require authentication (requireLogin()).
 * Write operations (POST) additionally require the CSRF token.
 *
 * Tabella principale: `dipendenti`
 * Tabella profili:    `profili_aziendali`
 *
 * ─────────────────────────────────────────────────────────────────────
 * ROTTE DISPONIBILI / AVAILABLE ROUTES
 * ─────────────────────────────────────────────────────────────────────
 *
 * GET  ?action=lista[&q=ricerca][&gruppo=X][&page=N]
 *      Lista paginata (50/pag) con ricerca su ragione_sociale, matr, iban
 *      Paginated list (50/page) with search on ragione_sociale, matr, iban
 *
 * GET  ?action=conteggio
 *      Numero totale dipendenti / Total employee count
 *
 * GET  ?action=singolo&iban=ITXX...
 *      Singolo dipendente per IBAN / Single employee by IBAN
 *
 * GET  ?action=dipendenti_importi[&gruppi=[...]]
 *      Lista matr+nome+iban per pre-popolare la tabella importi (no paginazione)
 *      List matr+nome+iban to pre-fill the payment amounts table (no pagination)
 *
 * GET  ?action=stats
 *      Conteggio per cod_prodotto (STIP/BONI) / Count by cod_prodotto
 *
 * GET  ?action=gruppi
 *      Elenco gruppi distinti in anagrafica / Distinct groups in registry
 *
 * GET  ?action=lista_profili
 *      Profili configurazione aziendale salvati / Saved company config profiles
 *
 * POST action=aggiungi
 *      Inserisce nuovo dipendente — valida IBAN, matr, ragione_sociale
 *      Inserts new employee — validates IBAN, matr, ragione_sociale
 *
 * POST action=aggiorna
 *      Aggiorna dipendente esistente (anche IBAN) — richiede old_iban
 *      Updates existing employee (including IBAN) — requires old_iban
 *
 * POST action=elimina
 *      Elimina dipendente per IBAN / Deletes employee by IBAN
 *
 * POST action=importa_xls
 *      Importa anagrafica da file .xls/.xlsx (richiede PhpSpreadsheet)
 *      Imports registry from .xls/.xlsx file (requires PhpSpreadsheet)
 *
 * POST action=salva_profilo
 *      Crea o aggiorna un profilo aziendale (id=0 → nuovo, id>0 → update)
 *      Creates or updates a company profile (id=0 → new, id>0 → update)
 *
 * POST action=elimina_profilo
 *      Elimina profilo per ID / Deletes profile by ID
 *
 * ─────────────────────────────────────────────────────────────────────
 * FORMATO RISPOSTA / RESPONSE FORMAT
 * ─────────────────────────────────────────────────────────────────────
 * Successo: { "ok": true, ...campi aggiuntivi }
 * Errore:   { "ok": false, "error": "messaggio" }  + HTTP 4xx
 */

declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/sepa_lib.php';

// ── Autenticazione obbligatoria per tutte le azioni / Auth required for all actions ──
requireLogin();

// ── Carica PhpSpreadsheet solo se installato (necessario per importa_xls) ──
// Loads PhpSpreadsheet only if installed (needed for importa_xls)
$autoload = __DIR__ . '/vendor/autoload.php';
$hasSpreadsheet = file_exists($autoload);
if ($hasSpreadsheet) {
    require_once $autoload;
}

// ── Individua l'azione richiesta (GET o POST) / Determine the requested action ──
$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$pdo    = getDb();


// ══════════════════════════════════════════════════════════════════════════════
//  GET: lista — lista paginata con ricerca e filtro gruppo
//  GET: lista  — paginated list with search and group filter
// ══════════════════════════════════════════════════════════════════════════════
if ($action === 'lista' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $q      = trim($_GET['q'] ?? '');
    $gruppo = trim($_GET['gruppo'] ?? '');
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $per    = 50;                         // Dipendenti per pagina / Employees per page
    $off    = ($page - 1) * $per;

    // Costruisce WHERE dinamicamente in base ai parametri ricevuti
    // Builds WHERE dynamically based on received parameters
    $conditions = [];
    $params     = [];

    if ($q !== '') {
        // Escapa i caratteri speciali LIKE per evitare injection nei wildcard
        // Escapes LIKE special chars to prevent wildcard injection
        $like = '%' . str_replace(['%','_','\\'], ['\\%','\\_','\\\\'], $q) . '%';
        $conditions[] = '(ragione_sociale LIKE :q OR matr LIKE :q2 OR iban LIKE :q3)';
        $params[':q']  = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }
    if ($gruppo !== '') {
        $conditions[] = 'gruppo = :gruppo';
        $params[':gruppo'] = $gruppo;
    }

    $where = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

    // ORDER BY con CAST AS UNSIGNED: ordina "10" dopo "9" (non alfabeticamente)
    // ORDER BY with CAST AS UNSIGNED: sorts "10" after "9" (not alphabetically)
    $stmt = $pdo->prepare(
        "SELECT iban, matr, ragione_sociale, ragione_sociale_2,
                cod_prodotto, tipo_anag, gruppo, bic, mod_pagamento, note,
                DATE_FORMAT(updated_at,'%d/%m/%Y %H:%i') AS aggiornato
         FROM dipendenti
         $where
         ORDER BY CAST(matr AS UNSIGNED), matr
         LIMIT :lim OFFSET :off"
    );
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':lim', $per, PDO::PARAM_INT);
    $stmt->bindValue(':off', $off, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    // Seconda query per il totale (necessaria per la paginazione lato client)
    // Second query for total count (needed for client-side pagination)
    $totStmt = $pdo->prepare("SELECT COUNT(*) FROM dipendenti $where");
    foreach ($params as $k => $v) {
        $totStmt->bindValue($k, $v);
    }
    $totStmt->execute();
    $totale = (int)$totStmt->fetchColumn();

    jsonOk(['dipendenti' => $rows, 'totale' => $totale, 'pagina' => $page, 'per_pagina' => $per]);
}


// ══════════════════════════════════════════════════════════════════════════════
//  GET: conteggio — numero totale dipendenti (usato per badge nella navbar)
//  GET: conteggio — total employee count (used for navbar badge)
// ══════════════════════════════════════════════════════════════════════════════
if ($action === 'conteggio' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $n = (int)$pdo->query("SELECT COUNT(*) FROM dipendenti")->fetchColumn();
    jsonOk(['totale' => $n]);
}


// ══════════════════════════════════════════════════════════════════════════════
//  GET: singolo — recupera un dipendente per IBAN (usato dal modale di modifica)
//  GET: singolo — fetch one employee by IBAN (used by the edit modal)
// ══════════════════════════════════════════════════════════════════════════════
if ($action === 'singolo' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $iban = validaIban(trim($_GET['iban'] ?? ''));
    if (!$iban) jsonErr('IBAN non valido.');
    $stmt = $pdo->prepare("SELECT * FROM dipendenti WHERE iban = ?");
    $stmt->execute([$iban]);
    $row = $stmt->fetch();
    if (!$row) jsonErr('Dipendente non trovato.', 404);
    jsonOk(['dipendente' => $row]);
}


// ══════════════════════════════════════════════════════════════════════════════
//  CSRF gate per tutti i POST — deve venire prima delle azioni di scrittura
//  CSRF gate for all POSTs — must come before any write action
//
//  Il token è accettato sia come campo POST (form classici) sia come header
//  X-CSRF-Token (richieste AJAX fetch/XMLHttpRequest).
//  Token accepted both as POST field (classic forms) and X-CSRF-Token header
//  (AJAX fetch/XMLHttpRequest requests).
// ══════════════════════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verifyCsrf($token)) {
        jsonErr('Token di sicurezza non valido. Ricaricare la pagina.', 403);
    }
}


// ══════════════════════════════════════════════════════════════════════════════
//  POST: aggiungi — inserisce un nuovo dipendente
//  POST: aggiungi — inserts a new employee
//
//  Controlli eseguiti / Checks performed:
//    1. Validazione campi obbligatori via validaDipendente()
//    2. Unicità IBAN (chiave primaria logica)
//    3. Unicità Matricola
//    4. Avviso (non bloccante) se esiste già una ragione sociale identica
// ══════════════════════════════════════════════════════════════════════════════
if ($action === 'aggiungi' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = validaDipendente($_POST);
    if (!empty($data['errori'])) jsonErr(implode('; ', $data['errori']));

    // Unicità IBAN / IBAN uniqueness
    $check = $pdo->prepare("SELECT COUNT(*) FROM dipendenti WHERE iban = ?");
    $check->execute([$data['iban']]);
    if ((int)$check->fetchColumn() > 0) {
        jsonErr('IBAN già presente in anagrafica.');
    }

    // Unicità Matricola / Matricola uniqueness
    $check2 = $pdo->prepare("SELECT COUNT(*) FROM dipendenti WHERE matr = ?");
    $check2->execute([$data['matr']]);
    if ((int)$check2->fetchColumn() > 0) {
        jsonErr('Matricola già presente in anagrafica.');
    }

    // Avviso ragione sociale simile (non blocca l'inserimento)
    // Warning for similar ragione sociale (does not block insertion)
    $check3 = $pdo->prepare(
        "SELECT iban, matr FROM dipendenti WHERE LOWER(ragione_sociale) = LOWER(?)"
    );
    $check3->execute([$data['ragione_sociale']]);
    $simile = $check3->fetch();

    $stmt = $pdo->prepare(
        "INSERT INTO dipendenti
         (iban, matr, ragione_sociale, ragione_sociale_2, cod_prodotto,
          tipo_anag, gruppo, bic, mod_pagamento, note)
         VALUES (:iban,:matr,:rs,:rs2,:cp,:ta,:gr,:bic,:mp,:note)"
    );
    $stmt->execute([
        ':iban' => $data['iban'],
        ':matr' => $data['matr'],
        ':rs'   => $data['ragione_sociale'],
        ':rs2'  => $data['ragione_sociale_2'],
        ':cp'   => $data['cod_prodotto'],
        ':ta'   => $data['tipo_anag'],
        ':gr'   => $data['gruppo'],
        ':bic'  => $data['bic'],
        ':mp'   => $data['mod_pagamento'],
        ':note' => $data['note'],
    ]);

    $avviso = $simile
        ? "⚠️ Attenzione: esiste già un dipendente con la stessa ragione sociale (MATR {$simile['matr']}, IBAN {$simile['iban']})."
        : null;

    logActivity('dipendente_aggiunto', "MATR {$data['matr']} — {$data['ragione_sociale']} (IBAN: {$data['iban']})");
    jsonOk(['messaggio' => 'Dipendente aggiunto con successo.', 'avviso' => $avviso]);
}


// ══════════════════════════════════════════════════════════════════════════════
//  POST: aggiorna — aggiorna un dipendente esistente, eventualmente cambiando IBAN
//  POST: aggiorna — updates an existing employee, optionally changing IBAN
//
//  Parametri / Parameters:
//    old_iban : IBAN attuale del record da aggiornare / current IBAN of the record
//    + tutti i campi di validaDipendente() con i nuovi valori
//
//  Controlli aggiuntivi rispetto ad aggiungi / Additional checks vs aggiungi:
//    - Verifica esistenza del record / Verifies record existence
//    - Se IBAN cambia: verifica che il nuovo non sia già usato da altri
//    - Verifica unicità matr escludendo il record corrente
// ══════════════════════════════════════════════════════════════════════════════
if ($action === 'aggiorna' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $oldIban = validaIban(trim($_POST['old_iban'] ?? ''));
    if (!$oldIban) jsonErr('IBAN originale non valido.');

    // Il record deve esistere / Record must exist
    $exists = $pdo->prepare("SELECT COUNT(*) FROM dipendenti WHERE iban = ?");
    $exists->execute([$oldIban]);
    if ((int)$exists->fetchColumn() === 0) jsonErr('Dipendente non trovato.');

    $data = validaDipendente($_POST);
    if (!empty($data['errori'])) jsonErr(implode('; ', $data['errori']));

    // Nuovo IBAN non deve essere già in uso da altri dipendenti
    // New IBAN must not already be in use by another employee
    if ($data['iban'] !== $oldIban) {
        $check = $pdo->prepare("SELECT COUNT(*) FROM dipendenti WHERE iban = ? AND iban != ?");
        $check->execute([$data['iban'], $oldIban]);
        if ((int)$check->fetchColumn() > 0) {
            jsonErr('Il nuovo IBAN è già presente per un altro dipendente.');
        }
    }

    // Unicità matr escludendo il record che stiamo modificando
    // Matr uniqueness excluding the record we're editing
    $check2 = $pdo->prepare(
        "SELECT COUNT(*) FROM dipendenti WHERE matr = ? AND iban != ?"
    );
    $check2->execute([$data['matr'], $oldIban]);
    if ((int)$check2->fetchColumn() > 0) {
        jsonErr('La matricola è già assegnata a un altro dipendente.');
    }

    $stmt = $pdo->prepare(
        "UPDATE dipendenti SET
         iban=:iban, matr=:matr, ragione_sociale=:rs, ragione_sociale_2=:rs2,
         cod_prodotto=:cp, tipo_anag=:ta, gruppo=:gr, bic=:bic,
         mod_pagamento=:mp, note=:note
         WHERE iban=:old_iban"
    );
    $stmt->execute([
        ':iban'     => $data['iban'],
        ':matr'     => $data['matr'],
        ':rs'       => $data['ragione_sociale'],
        ':rs2'      => $data['ragione_sociale_2'],
        ':cp'       => $data['cod_prodotto'],
        ':ta'       => $data['tipo_anag'],
        ':gr'       => $data['gruppo'],
        ':bic'      => $data['bic'],
        ':mp'       => $data['mod_pagamento'],
        ':note'     => $data['note'],
        ':old_iban' => $oldIban,
    ]);

    // Annota cambio IBAN nel log per tracciabilità
    // Note IBAN change in log for traceability
    $cambioIban = ($data['iban'] !== $oldIban) ? " | IBAN: $oldIban → {$data['iban']}" : '';
    logActivity('dipendente_aggiornato', "MATR {$data['matr']} — {$data['ragione_sociale']}{$cambioIban}");
    jsonOk(['messaggio' => 'Dipendente aggiornato con successo.']);
}


// ══════════════════════════════════════════════════════════════════════════════
//  POST: elimina — elimina un dipendente per IBAN
//  POST: elimina — deletes an employee by IBAN
// ══════════════════════════════════════════════════════════════════════════════
if ($action === 'elimina' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $iban = validaIban(trim($_POST['iban'] ?? ''));
    if (!$iban) jsonErr('IBAN non valido.');

    // Recupera i dati prima di eliminare per il log attività
    // Fetch data before deletion for the activity log
    $infoStmt = $pdo->prepare("SELECT matr, ragione_sociale FROM dipendenti WHERE iban = ?");
    $infoStmt->execute([$iban]);
    $dipInfo = $infoStmt->fetch();

    $stmt = $pdo->prepare("DELETE FROM dipendenti WHERE iban = ?");
    $stmt->execute([$iban]);

    if ($stmt->rowCount() === 0) jsonErr('Dipendente non trovato.', 404);

    $detElim = $dipInfo
        ? "MATR {$dipInfo['matr']} — {$dipInfo['ragione_sociale']} (IBAN: $iban)"
        : "IBAN: $iban";
    logActivity('dipendente_eliminato', $detElim);
    jsonOk(['messaggio' => 'Dipendente eliminato.']);
}


// ══════════════════════════════════════════════════════════════════════════════
//  POST: importa_xls — importa anagrafica da file Excel (.xls / .xlsx)
//  POST: importa_xls — imports registry from Excel file (.xls / .xlsx)
//
//  Richiede PhpSpreadsheet (composer install). Se assente restituisce errore 500.
//  Requires PhpSpreadsheet (composer install). Returns 500 if missing.
//
//  Comportamento upsert / Upsert behavior:
//    - IBAN già esistente → UPDATE (aggiorna solo dati anagrafici, non IBAN)
//    - IBAN nuovo        → INSERT (con controllo unicità matr)
//    - Matricola già in uso da altro IBAN → SKIP con messaggio errore
//    - Ragione sociale uguale, IBAN diverso → INSERT ma segnala duplicato
//
//  Il file temporaneo viene scritto in tmp/ (protetto da .htaccess) e
//  eliminato sia in caso di successo che di errore.
//  The temp file is written to tmp/ (protected by .htaccess) and deleted
//  both on success and on error.
// ══════════════════════════════════════════════════════════════════════════════
if ($action === 'importa_xls' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$hasSpreadsheet) {
        jsonErr('PhpSpreadsheet non installato. Esegui: composer install');
    }
    if (empty($_FILES['xls']) || $_FILES['xls']['error'] !== UPLOAD_ERR_OK) {
        jsonErr('File XLS mancante o errore di upload.');
    }
    $ext = strtolower(pathinfo($_FILES['xls']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['xls', 'xlsx'], true)) {
        jsonErr('Formato file non valido. Accettati: .xls, .xlsx');
    }

    // Crea tmp/ se non esiste, con .htaccess di protezione
    // Creates tmp/ if missing, with a protective .htaccess
    $tmpDir = __DIR__ . '/tmp';
    if (!is_dir($tmpDir)) {
        mkdir($tmpDir, 0750, true);
        file_put_contents($tmpDir . '/.htaccess', "Deny from all\n");
    }
    $tmpPath = $tmpDir . '/' . uniqid('imp_', true) . '.' . $ext;
    if (!move_uploaded_file($_FILES['xls']['tmp_name'], $tmpPath)) {
        jsonErr('Impossibile salvare il file temporaneo.');
    }

    try {
        $xlsData = LetturaXls::leggi($tmpPath);  // Vedi sepa_lib.php / See sepa_lib.php
    } catch (Throwable $e) {
        @unlink($tmpPath);
        jsonErr('Errore lettura XLS: ' . $e->getMessage());
    }
    @unlink($tmpPath);  // Elimina sempre il file temp / Always delete the temp file

    // ── Loop upsert dipendenti / Upsert employee loop ──────────────────────
    $aggiunti     = 0;
    $aggiornati   = 0;
    $duplicatiRS  = [];   // Ragione sociale uguale, IBAN diverso / Same name, different IBAN
    $errori       = [];

    // Prepared statement riutilizzati nel loop per performance
    // Reused prepared statements inside loop for performance
    $stmtCheck   = $pdo->prepare("SELECT iban, ragione_sociale FROM dipendenti WHERE iban = ?");
    $stmtCheckRS = $pdo->prepare(
        "SELECT iban, matr FROM dipendenti WHERE LOWER(ragione_sociale) = LOWER(?) AND iban != ?"
    );
    $stmtMatr    = $pdo->prepare("SELECT iban FROM dipendenti WHERE matr = ?");
    $stmtInsert  = $pdo->prepare(
        "INSERT INTO dipendenti (iban,matr,ragione_sociale,ragione_sociale_2,cod_prodotto,tipo_anag,gruppo,bic,mod_pagamento,note)
         VALUES (:iban,:matr,:rs,:rs2,:cp,:ta,:gr,:bic,:mp,:note)"
    );
    $stmtUpdate  = $pdo->prepare(
        "UPDATE dipendenti SET matr=:matr, ragione_sociale=:rs, ragione_sociale_2=:rs2,
         cod_prodotto=:cp, tipo_anag=:ta, gruppo=:gr, bic=:bic, mod_pagamento=:mp, note=:note
         WHERE iban=:iban"
    );

    foreach ($xlsData as $row) {
        $iban = $row['iban'];

        $stmtCheck->execute([$iban]);
        $existing = $stmtCheck->fetch();

        if ($existing) {
            // IBAN già in DB: aggiorna senza toccare l'IBAN (è la PK logica)
            // IBAN already in DB: update without changing IBAN (it's the logical PK)
            try {
                $stmtUpdate->execute([
                    ':matr' => $row['matr'],
                    ':rs'   => $row['nome'],
                    ':rs2'  => $row['ragione_sociale_2'] ?? '',
                    ':cp'   => $row['cod_prodotto'] ?? 'STIP',
                    ':ta'   => $row['tipo_anag'] ?? 'E',
                    ':gr'   => $row['gruppo'] ?? '',
                    ':bic'  => $row['bic'] ?? '',
                    ':mp'   => $row['mod_pagamento'] ?? '0',
                    ':note' => $row['note'] ?? '',
                    ':iban' => $iban,
                ]);
                $aggiornati++;
            } catch (Throwable $e) {
                $errori[] = "IBAN $iban: " . $e->getMessage();
            }
        } else {
            // IBAN nuovo: controlla duplicati ragione sociale e matricola
            // New IBAN: check for duplicate ragione sociale and matricola

            $stmtCheckRS->execute([$row['nome'], $iban]);
            $rsMatch = $stmtCheckRS->fetch();
            if ($rsMatch) {
                // Segnala (non blocca) — potrebbe essere un cambio banca legittimo
                // Signal (non-blocking) — might be a legitimate bank change
                $duplicatiRS[] = [
                    'nome'      => $row['nome'],
                    'iban_new'  => $iban,
                    'iban_old'  => $rsMatch['iban'],
                    'matr_old'  => $rsMatch['matr'],
                ];
            }

            // Conflitto matricola → SKIP (la matr deve essere univoca)
            // Matricola conflict → SKIP (matr must be unique)
            $stmtMatr->execute([$row['matr']]);
            $matrConf = $stmtMatr->fetch();
            if ($matrConf) {
                $errori[] = "MATR {$row['matr']} ({$row['nome']}): matricola già in uso da IBAN {$matrConf['iban']}.";
                continue;
            }

            try {
                $stmtInsert->execute([
                    ':iban' => $iban,
                    ':matr' => $row['matr'],
                    ':rs'   => $row['nome'],
                    ':rs2'  => $row['ragione_sociale_2'] ?? '',
                    ':cp'   => $row['cod_prodotto'] ?? 'STIP',
                    ':ta'   => $row['tipo_anag'] ?? 'E',
                    ':gr'   => $row['gruppo'] ?? '',
                    ':bic'  => $row['bic'] ?? '',
                    ':mp'   => $row['mod_pagamento'] ?? '0',
                    ':note' => $row['note'] ?? '',
                ]);
                $aggiunti++;
            } catch (Throwable $e) {
                $errori[] = "IBAN $iban: " . $e->getMessage();
            }
        }
    }

    $totaleDb = (int)$pdo->query("SELECT COUNT(*) FROM dipendenti")->fetchColumn();

    logActivity('importa_xls', "$aggiunti aggiunti, $aggiornati aggiornati, " . count($errori) . " errori");
    jsonOk([
        'aggiunti'    => $aggiunti,
        'aggiornati'  => $aggiornati,
        'duplicati'   => $duplicatiRS,
        'errori'      => $errori,
        'totale_db'   => $totaleDb,
    ]);
}


// ══════════════════════════════════════════════════════════════════════════════
//  GET: dipendenti_importi — lista matr+nome+iban per tabella importi manuale
//  GET: dipendenti_importi — list matr+nome+iban for manual amounts table
//
//  Parametro opzionale / Optional parameter:
//    gruppi=[...] JSON array di nomi gruppo — se fornito filtra la lista
//                  JSON array of group names — filters the list if provided
//
//  Limite 2000 righe (sufficiente per qualsiasi distinta reale).
//  2000-row limit (sufficient for any real-world payment file).
// ══════════════════════════════════════════════════════════════════════════════
if ($action === 'dipendenti_importi' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rawGruppi = trim($_GET['gruppi'] ?? '');
    try {
        $gruppi = $rawGruppi !== '' ? json_decode($rawGruppi, true, 512, JSON_THROW_ON_ERROR) : [];
    } catch (\JsonException) {
        $gruppi = [];
    }
    if (!is_array($gruppi)) $gruppi = [];
    // Sanitizza ogni nome gruppo / Sanitize each group name
    $gruppi = array_values(array_filter(
        array_map(fn($g) => substr(strip_tags(trim((string)$g)), 0, 35), $gruppi),
        fn($g) => $g !== ''
    ));

    if (empty($gruppi)) {
        // Nessun filtro gruppo: restituisce tutti / No group filter: returns all
        $stmt = $pdo->query(
            "SELECT matr, ragione_sociale, iban, gruppo FROM dipendenti
             ORDER BY gruppo, CAST(matr AS UNSIGNED), matr LIMIT 2000"
        );
    } else {
        // Filtro per gruppi: usa IN con placeholder dinamici / Filter by groups: uses IN with dynamic placeholders
        $ph   = implode(',', array_fill(0, count($gruppi), '?'));
        $stmt = $pdo->prepare(
            "SELECT matr, ragione_sociale, iban, gruppo FROM dipendenti
             WHERE gruppo IN ($ph)
             ORDER BY gruppo, CAST(matr AS UNSIGNED), matr LIMIT 2000"
        );
        $stmt->execute(array_values($gruppi));
    }

    jsonOk(['dipendenti' => $stmt->fetchAll()]);
}


// ══════════════════════════════════════════════════════════════════════════════
//  GET: stats — statistiche aggregate per cod_prodotto
//  GET: stats — aggregate stats by cod_prodotto
// ══════════════════════════════════════════════════════════════════════════════
if ($action === 'stats' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query(
        "SELECT cod_prodotto, COUNT(*) AS n FROM dipendenti GROUP BY cod_prodotto"
    )->fetchAll();
    $totale = 0;
    $perTipo = [];
    foreach ($rows as $r) {
        $perTipo[$r['cod_prodotto']] = (int)$r['n'];
        $totale += (int)$r['n'];
    }
    jsonOk([
        'totale' => $totale,
        'stip'   => $perTipo['STIP'] ?? 0,
        'boni'   => $perTipo['BONI'] ?? 0,
    ]);
}


// ══════════════════════════════════════════════════════════════════════════════
//  GET: gruppi — elenco ordinato dei gruppi distinti presenti in anagrafica
//  GET: gruppi — sorted list of distinct groups in registry
//
//  Usato per popolare il dropdown filtro gruppo in anagrafica.php e
//  la selezione gruppi nel wizard Step 2 (index.php).
//  Used to populate the group filter dropdown in anagrafica.php and
//  the group selector in wizard Step 2 (index.php).
// ══════════════════════════════════════════════════════════════════════════════
if ($action === 'gruppi' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->query(
        "SELECT DISTINCT gruppo FROM dipendenti WHERE gruppo != '' ORDER BY gruppo"
    );
    $gruppi = $stmt->fetchAll(PDO::FETCH_COLUMN);
    jsonOk(['gruppi' => $gruppi]);
}


// ══════════════════════════════════════════════════════════════════════════════
//  GET: lista_profili — elenco profili aziendali salvati
//  GET: lista_profili — list of saved company profiles
//
//  Ordinamento: predefinito DESC poi nome ASC (il predefinito appare per primo).
//  Sort: predefinito DESC then nome ASC (default profile appears first).
// ══════════════════════════════════════════════════════════════════════════════
if ($action === 'lista_profili' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    migraProfili($pdo);  // Crea tabella se non esiste / Create table if missing
    $stmt = $pdo->query(
        "SELECT * FROM profili_aziendali ORDER BY predefinito DESC, nome ASC"
    );
    jsonOk(['profili' => $stmt->fetchAll()]);
}


// ══════════════════════════════════════════════════════════════════════════════
//  POST: salva_profilo — crea (id=0) o aggiorna (id>0) un profilo aziendale
//  POST: salva_profilo — creates (id=0) or updates (id>0) a company profile
//
//  Campi accettati / Accepted fields:
//    id, nome, cuc, ragione_sociale, iban_az, abi, causale (SALA/SUPP),
//    descr, formato_xml (00.04.00/00.04.01), predefinito (0/1)
//
//  Se predefinito=1: prima azzera il flag su tutti gli altri profili,
//  poi setta il flag sul profilo corrente. Garantisce unicità predefinito.
//  If predefinito=1: first clears the flag on all other profiles,
//  then sets it on the current profile. Ensures single default.
// ══════════════════════════════════════════════════════════════════════════════
if ($action === 'salva_profilo' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    migraProfili($pdo);

    $id    = (int)($_POST['id'] ?? 0);
    $nome  = substr(trim($_POST['nome'] ?? ''), 0, 100);
    if ($nome === '') jsonErr('Il nome del profilo è obbligatorio.');

    // Sanitizzazione campi — whitelist sui valori enumerati / Sanitization — whitelist on enumerated values
    $cuc      = strtoupper(preg_replace('/[^A-Z0-9]/i', '', trim($_POST['cuc'] ?? '')));
    $rs       = substr(strip_tags(trim($_POST['ragione_sociale'] ?? '')), 0, 70);
    $iban     = strtoupper(preg_replace('/\s+/', '', trim($_POST['iban_az'] ?? '')));
    $abi      = substr(preg_replace('/\D/', '', trim($_POST['abi'] ?? '02008')), 0, 5);
    $caus     = in_array($_POST['causale'] ?? '', ['SALA', 'SUPP'], true)
                ? $_POST['causale'] : 'SALA';
    $descr    = substr(strip_tags(trim($_POST['descr'] ?? 'Stipendio')), 0, 70);
    $formato  = in_array($_POST['formato_xml'] ?? '', ['00.04.00', '00.04.01'], true)
                ? $_POST['formato_xml'] : '00.04.01';
    $indir    = substr(strip_tags(trim($_POST['indirizzo'] ?? '')), 0, 70);
    $localita = substr(strip_tags(trim($_POST['localita']  ?? '')), 0, 70);
    $pred     = (($_POST['predefinito'] ?? '0') === '1') ? 1 : 0;

    if ($pred) {
        // Un solo profilo predefinito alla volta: resetta tutti prima / Only one default at a time: reset all first
        $pdo->exec("UPDATE profili_aziendali SET predefinito = 0");
    }

    if ($id > 0) {
        $stmt = $pdo->prepare(
            "UPDATE profili_aziendali
             SET nome=:nome, cuc=:cuc, ragione_sociale=:rs, iban_az=:iban,
                 abi=:abi, causale=:caus, descr=:descr, formato_xml=:fmt,
                 indirizzo=:indir, localita=:localita, predefinito=:pred
             WHERE id=:id"
        );
        $stmt->execute([
            ':nome'     => $nome,    ':cuc'     => $cuc,     ':rs'      => $rs,
            ':iban'     => $iban,    ':abi'     => $abi,     ':caus'    => $caus,
            ':descr'    => $descr,   ':fmt'     => $formato,
            ':indir'    => $indir,   ':localita'=> $localita,':pred'    => $pred,
            ':id'       => $id,
        ]);
        logActivity('profilo_aggiornato', "ID $id — $nome");
        jsonOk(['messaggio' => 'Profilo aggiornato.', 'id' => $id]);
    } else {
        $stmt = $pdo->prepare(
            "INSERT INTO profili_aziendali
             (nome, cuc, ragione_sociale, iban_az, abi, causale, descr, formato_xml,
              indirizzo, localita, predefinito)
             VALUES (:nome,:cuc,:rs,:iban,:abi,:caus,:descr,:fmt,:indir,:localita,:pred)"
        );
        $stmt->execute([
            ':nome'     => $nome,    ':cuc'     => $cuc,     ':rs'      => $rs,
            ':iban'     => $iban,    ':abi'     => $abi,     ':caus'    => $caus,
            ':descr'    => $descr,   ':fmt'     => $formato,
            ':indir'    => $indir,   ':localita'=> $localita,':pred'    => $pred,
        ]);
        $newId = (int)$pdo->lastInsertId();
        logActivity('profilo_aggiunto', "ID $newId — $nome");
        jsonOk(['messaggio' => 'Profilo salvato.', 'id' => $newId]);
    }
}


// ══════════════════════════════════════════════════════════════════════════════
//  POST: elimina_profilo — elimina un profilo aziendale per ID
//  POST: elimina_profilo — deletes a company profile by ID
// ══════════════════════════════════════════════════════════════════════════════
if ($action === 'elimina_profilo' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    migraProfili($pdo);
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) jsonErr('ID profilo non valido.');
    $stmt = $pdo->prepare("DELETE FROM profili_aziendali WHERE id = ?");
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) jsonErr('Profilo non trovato.', 404);
    logActivity('profilo_eliminato', "ID $id");
    jsonOk(['messaggio' => 'Profilo eliminato.']);
}


// ══════════════════════════════════════════════════════════════════════════════
//  FORNITORI — stesso schema di dipendenti, tabella `fornitori`
// ══════════════════════════════════════════════════════════════════════════════

// Crea la tabella fornitori al primo accesso (idempotente)
if (str_contains($action, 'fornitore') || str_contains($action, 'fornitori')) {
    migraFornitori($pdo);
}

if ($action === 'lista_fornitori' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $q      = trim($_GET['q'] ?? '');
    $gruppo = trim($_GET['gruppo'] ?? '');
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $per    = 50;
    $off    = ($page - 1) * $per;
    $conditions = []; $params = [];
    if ($q !== '') {
        $like = '%' . str_replace(['%','_','\\'], ['\\%','\\_','\\\\'], $q) . '%';
        $conditions[] = '(ragione_sociale LIKE :q OR matr LIKE :q2 OR iban LIKE :q3)';
        $params[':q'] = $like; $params[':q2'] = $like; $params[':q3'] = $like;
    }
    if ($gruppo !== '') { $conditions[] = 'gruppo = :gruppo'; $params[':gruppo'] = $gruppo; }
    $where = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';
    $stmt = $pdo->prepare(
        "SELECT iban, matr, ragione_sociale, ragione_sociale_2,
                cod_prodotto, tipo_anag, gruppo, bic, mod_pagamento, note,
                DATE_FORMAT(updated_at,'%d/%m/%Y %H:%i') AS aggiornato
         FROM fornitori $where ORDER BY CAST(matr AS UNSIGNED), matr LIMIT :lim OFFSET :off"
    );
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->bindValue(':lim', $per, PDO::PARAM_INT);
    $stmt->bindValue(':off', $off, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
    $totStmt = $pdo->prepare("SELECT COUNT(*) FROM fornitori $where");
    foreach ($params as $k => $v) $totStmt->bindValue($k, $v);
    $totStmt->execute();
    jsonOk(['dipendenti' => $rows, 'totale' => (int)$totStmt->fetchColumn(), 'pagina' => $page, 'per_pagina' => $per]);
}

if ($action === 'conteggio_fornitori' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    jsonOk(['totale' => (int)$pdo->query("SELECT COUNT(*) FROM fornitori")->fetchColumn()]);
}

if ($action === 'singolo_fornitore' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $iban = validaIban(trim($_GET['iban'] ?? ''));
    if (!$iban) jsonErr('IBAN non valido.');
    $stmt = $pdo->prepare("SELECT * FROM fornitori WHERE iban = ?");
    $stmt->execute([$iban]);
    $row = $stmt->fetch();
    if (!$row) jsonErr('Fornitore non trovato.', 404);
    jsonOk(['dipendente' => $row]);
}

if ($action === 'fornitori_importi' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rawGruppi = trim($_GET['gruppi'] ?? '');
    try { $gruppi = $rawGruppi !== '' ? json_decode($rawGruppi, true, 512, JSON_THROW_ON_ERROR) : []; }
    catch (\JsonException) { $gruppi = []; }
    if (!is_array($gruppi)) $gruppi = [];
    $gruppi = array_values(array_filter(
        array_map(fn($g) => substr(strip_tags(trim((string)$g)), 0, 35), $gruppi),
        fn($g) => $g !== ''
    ));
    if (empty($gruppi)) {
        $stmt = $pdo->query("SELECT matr, ragione_sociale, iban, gruppo FROM fornitori ORDER BY gruppo, CAST(matr AS UNSIGNED), matr LIMIT 2000");
    } else {
        $ph = implode(',', array_fill(0, count($gruppi), '?'));
        $stmt = $pdo->prepare("SELECT matr, ragione_sociale, iban, gruppo FROM fornitori WHERE gruppo IN ($ph) ORDER BY gruppo, CAST(matr AS UNSIGNED), matr LIMIT 2000");
        $stmt->execute(array_values($gruppi));
    }
    jsonOk(['dipendenti' => $stmt->fetchAll()]);
}

if ($action === 'stats_fornitori' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $n = (int)$pdo->query("SELECT COUNT(*) FROM fornitori")->fetchColumn();
    jsonOk(['totale' => $n, 'boni' => $n]);
}

if ($action === 'gruppi_fornitori' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->query("SELECT DISTINCT gruppo FROM fornitori WHERE gruppo != '' ORDER BY gruppo");
    jsonOk(['gruppi' => $stmt->fetchAll(PDO::FETCH_COLUMN)]);
}

if ($action === 'aggiungi_fornitore' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = validaDipendente($_POST);
    if (!empty($data['errori'])) jsonErr(implode('; ', $data['errori']));
    $check = $pdo->prepare("SELECT COUNT(*) FROM fornitori WHERE iban = ?");
    $check->execute([$data['iban']]);
    if ((int)$check->fetchColumn() > 0) jsonErr('IBAN già presente in anagrafica fornitori.');
    $check2 = $pdo->prepare("SELECT COUNT(*) FROM fornitori WHERE matr = ?");
    $check2->execute([$data['matr']]);
    if ((int)$check2->fetchColumn() > 0) jsonErr('Codice fornitore già presente in anagrafica.');
    $pdo->prepare(
        "INSERT INTO fornitori (iban,matr,ragione_sociale,ragione_sociale_2,cod_prodotto,tipo_anag,gruppo,bic,mod_pagamento,note)
         VALUES (:iban,:matr,:rs,:rs2,:cp,:ta,:gr,:bic,:mp,:note)"
    )->execute([
        ':iban'=>$data['iban'],':matr'=>$data['matr'],':rs'=>$data['ragione_sociale'],
        ':rs2'=>$data['ragione_sociale_2'],':cp'=>$data['cod_prodotto'],':ta'=>$data['tipo_anag'],
        ':gr'=>$data['gruppo'],':bic'=>$data['bic'],':mp'=>$data['mod_pagamento'],':note'=>$data['note'],
    ]);
    logActivity('fornitore_aggiunto', "MATR {$data['matr']} — {$data['ragione_sociale']}");
    jsonOk(['messaggio' => 'Fornitore aggiunto con successo.']);
}

if ($action === 'aggiorna_fornitore' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $oldIban = validaIban(trim($_POST['old_iban'] ?? ''));
    if (!$oldIban) jsonErr('IBAN originale non valido.');
    $exists = $pdo->prepare("SELECT COUNT(*) FROM fornitori WHERE iban = ?");
    $exists->execute([$oldIban]);
    if ((int)$exists->fetchColumn() === 0) jsonErr('Fornitore non trovato.');
    $data = validaDipendente($_POST);
    if (!empty($data['errori'])) jsonErr(implode('; ', $data['errori']));
    if ($data['iban'] !== $oldIban) {
        $check = $pdo->prepare("SELECT COUNT(*) FROM fornitori WHERE iban = ? AND iban != ?");
        $check->execute([$data['iban'], $oldIban]);
        if ((int)$check->fetchColumn() > 0) jsonErr('Il nuovo IBAN è già presente per un altro fornitore.');
    }
    $check2 = $pdo->prepare("SELECT COUNT(*) FROM fornitori WHERE matr = ? AND iban != ?");
    $check2->execute([$data['matr'], $oldIban]);
    if ((int)$check2->fetchColumn() > 0) jsonErr('Il codice fornitore è già assegnato a un altro fornitore.');
    $pdo->prepare(
        "UPDATE fornitori SET iban=:iban,matr=:matr,ragione_sociale=:rs,ragione_sociale_2=:rs2,
         cod_prodotto=:cp,tipo_anag=:ta,gruppo=:gr,bic=:bic,mod_pagamento=:mp,note=:note WHERE iban=:old_iban"
    )->execute([
        ':iban'=>$data['iban'],':matr'=>$data['matr'],':rs'=>$data['ragione_sociale'],
        ':rs2'=>$data['ragione_sociale_2'],':cp'=>$data['cod_prodotto'],':ta'=>$data['tipo_anag'],
        ':gr'=>$data['gruppo'],':bic'=>$data['bic'],':mp'=>$data['mod_pagamento'],
        ':note'=>$data['note'],':old_iban'=>$oldIban,
    ]);
    logActivity('fornitore_aggiornato', "MATR {$data['matr']} — {$data['ragione_sociale']}");
    jsonOk(['messaggio' => 'Fornitore aggiornato con successo.']);
}

if ($action === 'elimina_fornitore' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $iban = validaIban(trim($_POST['iban'] ?? ''));
    if (!$iban) jsonErr('IBAN non valido.');
    $info = $pdo->prepare("SELECT matr, ragione_sociale FROM fornitori WHERE iban = ?");
    $info->execute([$iban]);
    $fInfo = $info->fetch();
    $stmt = $pdo->prepare("DELETE FROM fornitori WHERE iban = ?");
    $stmt->execute([$iban]);
    if ($stmt->rowCount() === 0) jsonErr('Fornitore non trovato.', 404);
    logActivity('fornitore_eliminato', $fInfo ? "MATR {$fInfo['matr']} — {$fInfo['ragione_sociale']}" : "IBAN: $iban");
    jsonOk(['messaggio' => 'Fornitore eliminato.']);
}

// ── Azione non riconosciuta / Unrecognized action ─────────────────────────────
jsonErr('Azione non riconosciuta.', 404);


// ══════════════════════════════════════════════════════════════════════════════
//  FUNZIONI HELPER / HELPER FUNCTIONS
// ══════════════════════════════════════════════════════════════════════════════

/**
 * Crea la tabella profili_aziendali se non esiste, e migra le colonne mancanti.
 * Creates profili_aziendali table if missing, and migrates absent columns.
 *
 * È sicuro chiamarla più volte per richiesta: CREATE TABLE IF NOT EXISTS
 * è idempotente, e le ALTER TABLE lanciano eccezioni silenziose se la
 * colonna esiste già.
 * Safe to call multiple times per request: CREATE TABLE IF NOT EXISTS is
 * idempotent, and ALTER TABLEs throw silenced exceptions if column exists.
 *
 * Colonne gestite / Managed columns:
 *   id, nome, cuc, ragione_sociale, iban_az, abi, causale, descr,
 *   formato_xml (aggiunta con ALTER per retrocompatibilità),
 *   indirizzo, localita (aggiunta con ALTER — richieste da UniCredit PstlAdr),
 *   predefinito, created_at, updated_at
 *
 * @param PDO $pdo Connessione database / Database connection
 */
function migraProfili(PDO $pdo): void
{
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
        `indirizzo`       VARCHAR(70)  NOT NULL DEFAULT '',
        `localita`        VARCHAR(70)  NOT NULL DEFAULT '',
        `predefinito`     TINYINT(1)   NOT NULL DEFAULT 0,
        `created_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Migrazione: aggiunge formato_xml se la tabella è già esistente senza di essa
    // Migration: adds formato_xml if the table already exists without it
    try { $pdo->exec("ALTER TABLE profili_aziendali ADD COLUMN formato_xml VARCHAR(10) NOT NULL DEFAULT '00.04.01' AFTER descr"); }
    catch (PDOException) {}
    // Migrazione: aggiunge indirizzo e localita (necessari per PstlAdr UniCredit)
    // Migration: adds indirizzo and localita (needed for UniCredit PstlAdr)
    try { $pdo->exec("ALTER TABLE profili_aziendali ADD COLUMN indirizzo VARCHAR(70) NOT NULL DEFAULT '' AFTER formato_xml"); }
    catch (PDOException) {}
    try { $pdo->exec("ALTER TABLE profili_aziendali ADD COLUMN localita  VARCHAR(70) NOT NULL DEFAULT '' AFTER indirizzo"); }
    catch (PDOException) {}
}

/**
 * Valida e sanitizza i dati di input per un dipendente.
 * Validates and sanitizes input data for an employee.
 *
 * Applica le seguenti trasformazioni / Applies the following transformations:
 *   - iban         : validaIban() — normalizza e verifica struttura
 *   - matr         : strip caratteri non alfanumerici eccetto "-", max 20
 *   - ragione_sociale / _2 : trim + max 70
 *   - cod_prodotto : whitelist ['STIP','BONI'], default 'STIP'
 *   - tipo_anag    : una sola lettera maiuscola, default 'E'
 *   - gruppo       : trim + max 35
 *   - bic          : strip non-alfanumerici, maiuscolo, max 11
 *   - mod_pagamento: whitelist ['0','1'], default '0'
 *   - note         : trim + max 500
 *
 * @param array $input Array $_POST o equivalente / $_POST array or equivalent
 * @return array Dati sanitizzati + chiave 'errori' con array di messaggi
 *               Sanitized data + 'errori' key with error messages array
 */
function validaDipendente(array $input): array
{
    $errori = [];

    $iban = validaIban(trim($input['iban'] ?? ''));
    if (!$iban) $errori[] = 'IBAN non valido o mancante.';

    $matr = preg_replace('/[^A-Za-z0-9\-]/', '', trim($input['matr'] ?? ''));
    if ($matr === '') $errori[] = 'Matricola obbligatoria.';
    if (strlen($matr) > 20) $errori[] = 'Matricola troppo lunga (max 20 caratteri).';

    $rs = substr(trim($input['ragione_sociale'] ?? ''), 0, 70);
    if ($rs === '') $errori[] = 'Ragione sociale obbligatoria.';

    $rs2 = substr(trim($input['ragione_sociale_2'] ?? ''), 0, 70);

    // Whitelist cod_prodotto: solo STIP o BONI sono valori ammessi
    // Whitelist cod_prodotto: only STIP or BONI are accepted values
    $cp  = in_array($input['cod_prodotto'] ?? '', ['STIP','BONI'], true)
           ? $input['cod_prodotto'] : 'STIP';

    // tipo_anag: una sola lettera maiuscola (default 'E' = Estero/Persona fisica)
    // tipo_anag: single uppercase letter (default 'E' = External/Natural person)
    $ta  = preg_replace('/[^A-Z]/', '', strtoupper($input['tipo_anag'] ?? 'E'));
    $ta  = $ta !== '' ? $ta[0] : 'E';

    $gr  = substr(trim($input['gruppo'] ?? ''), 0, 35);

    // BIC/SWIFT: solo alfanumerici maiuscoli, 8 o 11 caratteri standard ISO 9362
    // BIC/SWIFT: alphanumerics uppercase only, 8 or 11 chars per ISO 9362 standard
    $bic = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($input['bic'] ?? '')));
    $bic = substr($bic, 0, 11);

    // mod_pagamento: 0 = standard, 1 = urgente / 0 = standard, 1 = urgent
    $mp  = in_array($input['mod_pagamento'] ?? '', ['0','1'], true)
           ? $input['mod_pagamento'] : '0';

    $note = substr(trim($input['note'] ?? ''), 0, 500);

    return [
        'iban'             => $iban ?: '',
        'matr'             => $matr,
        'ragione_sociale'  => $rs,
        'ragione_sociale_2'=> $rs2,
        'cod_prodotto'     => $cp,
        'tipo_anag'        => $ta,
        'gruppo'           => $gr,
        'bic'              => $bic,
        'mod_pagamento'    => $mp,
        'note'             => $note,
        'errori'           => $errori,
    ];
}

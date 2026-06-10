<?php
/**
 * sepa_lib.php — Libreria core per la generazione XML SEPA CBI
 *                Core library for SEPA CBI XML generation
 *
 * Implementa lo standard CBI (Corporate Banking Interbancario) italiano
 * per i bonifici SEPA tramite il formato CBIPaymentRequest.
 * Implements the Italian CBI (Corporate Banking Interbancario) standard
 * for SEPA credit transfers via the CBIPaymentRequest format.
 *
 * ─────────────────────────────────────────────────────────────────────
 * VERSIONI SUPPORTATE / SUPPORTED VERSIONS
 * ─────────────────────────────────────────────────────────────────────
 *
 * 00.04.01 (default) — basato su ISO 20022 pain.001.001.09
 *   Obbligatorio per le banche CBI da marzo 2024.
 *   Required for CBI banks since March 2024.
 *   Differenze principali rispetto a 00.04.00:
 *   Main differences from 00.04.00:
 *     - CtgyPurp si trova sotto PmtInf/PmtTpInf (non per ogni transazione)
 *     - ReqdExctnDt ha il nodo figlio <Dt> (non è più testo diretto)
 *
 * 00.04.00 (legacy) — basato su ISO 20022 pain.001.001.03
 *   Ancora accettato da alcune banche non ancora migrate.
 *   Still accepted by some banks not yet migrated.
 *   Selezionabile tramite il campo formato_xml nel profilo aziendale.
 *
 * ─────────────────────────────────────────────────────────────────────
 * CLASSI CONTENUTE / CONTAINED CLASSES
 * ─────────────────────────────────────────────────────────────────────
 *
 *   LetturaXls       — Legge l'anagrafica dipendenti da file .xls/.xlsx
 *                      Reads employee registry from .xls/.xlsx file
 *
 *   LetturaCsv       — Legge il file importi da .csv (MATR, IMPORTO)
 *                      Reads amounts file from .csv (MATR, IMPORTO)
 *
 *   LetturaDb        — Legge l'anagrafica dipendenti dal database MySQL
 *                      Reads employee registry from MySQL database
 *
 *   SepaXmlGenerator — Genera il documento XML CBIPaymentRequest
 *                      Generates the CBIPaymentRequest XML document
 *
 *   SepaGenerator    — Orchestratore: unisce le sorgenti e genera l'XML
 *                      Orchestrator: merges data sources and generates XML
 *
 * ─────────────────────────────────────────────────────────────────────
 * UTILIZZO / USAGE
 * ─────────────────────────────────────────────────────────────────────
 *
 * // Modalità database (corrente) / Database mode (current):
 * require_once 'sepa_lib.php';
 * require_once 'db.php';
 * $result = SepaGenerator::eseguiDaDb(getDb(), $csvPath, $outputPath, $config);
 * // $result = ['nTx' => 42, 'totale' => 95000.00, 'avvisi' => [...]]
 *
 * // Modalità file XLS (legacy) / XLS file mode (legacy):
 * $result = SepaGenerator::esegui($xlsPath, $csvPath, $outputPath, $config);
 *
 * ─────────────────────────────────────────────────────────────────────
 * CHARSET SEPA (standard EPC/CBI)
 * ─────────────────────────────────────────────────────────────────────
 * I campi di testo SEPA accettano solo: A-Z a-z 0-9 spazio / - ? : ( ) . , ' +
 * SEPA text fields accept only: A-Z a-z 0-9 space / - ? : ( ) . , ' +
 * Il metodo sepaStr() normalizza le stringhe verso questo charset.
 * The sepaStr() method normalizes strings to this charset.
 */

declare(strict_types=1);


// ══════════════════════════════════════════════════════════════════════════════
//  CLASSE: LetturaXls
//  Legge l'anagrafica dipendenti da file .xls/.xlsx esportato dal portale CBI
//  Reads employee registry from .xls/.xlsx file exported from the CBI portal
// ══════════════════════════════════════════════════════════════════════════════
class LetturaXls
{
    /**
     * Legge il file XLS/XLSX e restituisce un array indicizzato per MATR.
     * Reads the XLS/XLSX file and returns an array indexed by MATR.
     *
     * Struttura dell'array restituito / Returned array structure:
     * [
     *   '1' => [
     *     'matr'             => '1',
     *     'nome'             => 'ROSSI MARIO',
     *     'iban'             => 'IT60X0542811101000000123456',
     *     'ragione_sociale_2'=> '',
     *     'cod_prodotto'     => 'STIP',
     *     'tipo_anag'        => 'E',
     *     'gruppo'           => 'POLICLINICO CT',
     *     'bic'              => 'UNCRITMM',
     *     'mod_pagamento'    => '0',
     *     'note'             => '',
     *   ], ...
     * ]
     *
     * Il metodo cerca dinamicamente la riga di intestazione (quella che contiene
     * "RAGIONE SOCIALE 1"), per tollerare file con righe extra in testa.
     * The method dynamically finds the header row (the one containing "RAGIONE SOCIALE 1"),
     * tolerating files with extra rows at the top.
     *
     * Le colonne opzionali sono gestite con null-safe: se assenti, usano valori di default.
     * Optional columns use null-safe handling: if absent, default values are used.
     *
     * @param string $path Percorso assoluto del file XLS/XLSX / Absolute path to XLS/XLSX file
     * @return array       Array indicizzato per MATR / Array indexed by MATR
     * @throws RuntimeException Se file non trovato, PhpSpreadsheet assente, intestazione mancante
     */
    public static function leggi(string $path): array
    {
        if (!file_exists($path)) {
            throw new RuntimeException("File XLS non trovato.");
        }

        // PhpSpreadsheet è richiesto via Composer (vendor/autoload.php)
        // PhpSpreadsheet is required via Composer (vendor/autoload.php)
        if (!class_exists('\PhpOffice\PhpSpreadsheet\IOFactory')) {
            throw new RuntimeException(
                "PhpSpreadsheet non disponibile. Esegui: composer install"
            );
        }

        try {
            // IOFactory rileva automaticamente il formato (xls vs xlsx)
            // IOFactory auto-detects the format (xls vs xlsx)
            $reader      = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);   // Legge solo i dati, non i formati / Read data only, not styles
            $spreadsheet = $reader->load($path);
        } catch (\Throwable $e) {
            throw new RuntimeException("Impossibile leggere il file XLS: " . $e->getMessage());
        }

        $sheet = $spreadsheet->getActiveSheet();

        // ── Individua la riga di intestazione dinamicamente ───────────────────
        // Cerca "RAGIONE SOCIALE 1" nella prima cella della riga
        // Looks for "RAGIONE SOCIALE 1" in the row — handles extra header rows
        $headerRow = null;
        $colMap    = [];    // Mappa: ['NOME COLONNA' => indice 0-based] / Map: ['COLUMN NAME' => 0-based index]

        foreach ($sheet->getRowIterator() as $row) {
            $cella = [];
            foreach ($row->getCellIterator() as $cell) {
                $cella[] = strtoupper(trim((string) $cell->getValue()));
            }
            if (in_array('RAGIONE SOCIALE 1', $cella, true)) {
                $headerRow = $row->getRowIndex();
                foreach ($cella as $idx => $nome) {
                    if ($nome !== '') {
                        $colMap[$nome] = $idx;
                    }
                }
                break;
            }
        }

        if ($headerRow === null) {
            throw new RuntimeException(
                "Intestazione 'RAGIONE SOCIALE 1' non trovata nel file XLS.\n" .
                "Assicurarsi che il file sia un export corretto dal portale CBI della propria banca."
            );
        }

        // ── Verifica colonne obbligatorie ──────────────────────────────────────
        foreach (['MATR. ANAG.', 'RAGIONE SOCIALE 1', 'IBAN'] as $col) {
            if (!array_key_exists($col, $colMap)) {
                throw new RuntimeException(
                    "Colonna obbligatoria mancante: '$col'.\n" .
                    "Colonne trovate: " . implode(', ', array_keys($colMap))
                );
            }
        }

        // Indici colonne obbligatorie
        $cMatr  = $colMap['MATR. ANAG.'];
        $cNome  = $colMap['RAGIONE SOCIALE 1'];
        $cIban  = $colMap['IBAN'];

        // Indici colonne opzionali (null se la colonna non esiste nel file)
        // Optional column indices (null if column doesn't exist in the file)
        $cRs2   = $colMap['RAGIONE SOCIALE 2'] ?? null;
        $cCp    = $colMap['COD. PROD.']        ?? null;
        $cTa    = $colMap['TIPO ANAG.']        ?? null;
        $cGr    = $colMap['GRUPPO']             ?? null;
        $cBic   = $colMap['BIC/SWIFT']          ?? $colMap['BIC'] ?? null;
        $cMp    = $colMap['MOD. PAG.']          ?? null;
        $cNote  = $colMap['NOTE']               ?? null;

        // ── Leggi le righe dati (dalla riga dopo l'intestazione in poi) ────────
        // Read data rows (from the row after the header onwards)
        $risultato = [];

        foreach ($sheet->getRowIterator($headerRow + 1) as $row) {
            $cellIter = $row->getCellIterator();
            $cellIter->setIterateOnlyExistingCells(false);  // Itera anche celle vuote / Iterate empty cells too
            $celle = [];
            foreach ($cellIter as $cell) {
                $celle[] = trim((string) $cell->getValue());
            }

            $matr = $celle[$cMatr] ?? '';
            $nome = $celle[$cNome] ?? '';

            if ($matr === '' || $nome === '') {
                continue;
            }

            // Valida IBAN con checksum MOD-97 (ISO 7064); salta la riga se non valido
            // Validate IBAN with MOD-97 checksum (ISO 7064); skip row if invalid
            $iban = validaIban($celle[$cIban] ?? '');
            if ($iban === false) {
                continue;
            }

            $risultato[(string)$matr] = [
                'matr'              => (string)$matr,
                'nome'              => $nome,
                'iban'              => $iban,
                // Campi opzionali: usa il valore della cella oppure il default
                // Optional fields: use cell value or default
                'ragione_sociale_2' => $cRs2  !== null ? ($celle[$cRs2] ?? '')     : '',
                'cod_prodotto'      => $cCp   !== null ? ($celle[$cCp]  ?? 'STIP') : 'STIP',
                'tipo_anag'         => $cTa   !== null ? ($celle[$cTa]  ?? 'E')    : 'E',
                'gruppo'            => $cGr   !== null ? ($celle[$cGr]  ?? '')     : '',
                'bic'               => $cBic  !== null ? ($celle[$cBic] ?? '')     : '',
                'mod_pagamento'     => $cMp   !== null ? ($celle[$cMp]  ?? '0')    : '0',
                'note'              => $cNote !== null ? ($celle[$cNote]?? '')     : '',
            ];
        }

        if (empty($risultato)) {
            throw new RuntimeException(
                "Nessun dipendente valido trovato nel file XLS.\n" .
                "Verificare che il file contenga IBAN validi e matricole compilate."
            );
        }

        return $risultato;
    }
}


// ══════════════════════════════════════════════════════════════════════════════
//  CLASSE: LetturaCsv
//  Legge il file degli importi mensili da CSV: MATR, RAGIONE_SOCIALE, IMPORTO
//  Reads the monthly amounts CSV file: MATR, RAGIONE_SOCIALE, IMPORTO
//
//  Il file viene generato dal wizard Step 3 (index.php) oppure può essere
//  fornito manualmente. Il formato è flessibile:
//  The file is generated by the Step 3 wizard (index.php) or provided manually.
//  The format is flexible:
//    - Separatori: virgola, punto e virgola, o tab (rilevato automaticamente)
//    - Separators: comma, semicolon, or tab (auto-detected)
//    - Importi: formato italiano 1.234,56 o anglosassone 1234.56
//    - Amounts: Italian format 1.234,56 or English format 1234.56
//    - BOM UTF-8 opzionale / Optional UTF-8 BOM
// ══════════════════════════════════════════════════════════════════════════════
class LetturaCsv
{
    /**
     * Legge il CSV degli importi e restituisce un array indicizzato per MATR.
     * Reads the amounts CSV and returns an array indexed by MATR.
     *
     * Struttura restituita / Returned structure:
     * ['1' => ['matr'=>'1', 'ragione_sociale'=>'ROSSI MARIO', 'importo'=>2500.00], ...]
     *
     * @param string $path Percorso assoluto del file CSV / Absolute path to CSV file
     * @return array       Array indicizzato per MATR / Array indexed by MATR
     * @throws RuntimeException Se file non trovato, vuoto, o privo di colonne obbligatorie
     */
    public static function leggi(string $path): array
    {
        if (!file_exists($path)) {
            throw new RuntimeException("File CSV non trovato.");
        }

        $contenuto = file_get_contents($path);
        if ($contenuto === false) {
            throw new RuntimeException("Impossibile leggere il file CSV.");
        }

        // Normalizza line endings Windows/Mac/Unix e rimuovi BOM UTF-8
        // Normalize line endings Windows/Mac/Unix and remove UTF-8 BOM
        $contenuto = str_replace(["\r\n", "\r"], "\n", $contenuto);
        $contenuto = ltrim($contenuto, "\xEF\xBB\xBF");  // BOM = EF BB BF in hex

        $righe = array_values(array_filter(
            explode("\n", $contenuto),
            fn($r) => trim($r) !== ''
        ));

        if (empty($righe)) {
            throw new RuntimeException("Il file CSV è vuoto.");
        }

        // Rileva il separatore dalla prima riga (quella con le intestazioni)
        // Detect separator from the first row (the one with headers)
        $sep = self::rilevaSeparatore($righe[0]);

        // Leggi intestazione in maiuscolo per confronto case-insensitive
        // Read header in uppercase for case-insensitive comparison
        $header = array_map(fn($h) => strtoupper(trim($h)), str_getcsv($righe[0], $sep, '"', ''));

        $colMatr    = array_search('MATR',            $header, true);
        $colNome    = array_search('RAGIONE_SOCIALE',  $header, true);
        $colIban    = array_search('IBAN',             $header, true);
        $colImporto = array_search('IMPORTO',          $header, true);
        $colCausale = array_search('CAUSALE',          $header, true);

        if ($colMatr === false) {
            throw new RuntimeException(
                "Colonna MATR mancante nel CSV.\nHeader trovato: " . implode(', ', $header)
            );
        }
        if ($colImporto === false) {
            throw new RuntimeException(
                "Colonna IMPORTO mancante nel CSV.\nHeader trovato: " . implode(', ', $header)
            );
        }

        $risultato = [];
        $avvisi    = [];

        // Itera le righe dati (salta la riga 0 = intestazione)
        // Iterate data rows (skip row 0 = header)
        foreach (array_slice($righe, 1) as $i => $riga) {
            if (trim($riga) === '') {
                continue;
            }
            $cols = str_getcsv($riga, $sep, '"', '');

            $matr    = trim($cols[$colMatr]    ?? '');
            $nome    = ($colNome !== false) ? trim($cols[$colNome] ?? '') : '';
            $iban    = ($colIban !== false) ? trim($cols[$colIban] ?? '') : '';
            $impRaw  = trim($cols[$colImporto] ?? '');
            $importo = self::parseImporto($impRaw);

            if ($matr === '') {
                $avvisi[] = "Riga " . ($i + 2) . ": MATR vuota — ignorata";
                continue;
            }
            if ($importo === null || $importo <= 0) {
                $avvisi[] = "Riga " . ($i + 2) . " (MATR=$matr): importo non valido '$impRaw' — ignorata";
                continue;
            }

            $risultato[$matr] = [
                'matr'            => $matr,
                'ragione_sociale' => $nome,
                'iban'            => $iban,
                'importo'         => $importo,
                'causale'         => ($colCausale !== false) ? trim($cols[$colCausale] ?? '') : '',
            ];
        }

        // Avvisi non-bloccanti nel log di sistema / Non-blocking warnings in system log
        if (!empty($avvisi)) {
            error_log('[sepa_lib LetturaCsv] ' . implode('; ', $avvisi));
        }

        if (empty($risultato)) {
            throw new RuntimeException(
                "Il CSV non contiene righe valide.\n" .
                (empty($avvisi) ? '' : "Avvisi: " . implode("; ", $avvisi))
            );
        }

        return $risultato;
    }

    /**
     * Rileva il separatore CSV dalla prima riga del file.
     * Detects the CSV separator from the first row of the file.
     *
     * Strategia: conta le occorrenze di ',', ';', '\t' nella riga e
     * sceglie quello con il maggior numero (il più probabile separatore).
     * Strategy: counts occurrences of ',', ';', '\t' in the row and
     * picks the one with the highest count (most likely separator).
     */
    private static function rilevaSeparatore(string $riga): string
    {
        $conts = [];
        foreach ([',', ';', "\t"] as $s) {
            $conts[$s] = substr_count($riga, $s);
        }
        arsort($conts);
        $best = array_key_first($conts);
        // Se nessun separatore è presente nella riga, usa la virgola come default
        // If no separator is found in the row, default to comma
        return ($best !== null && $conts[$best] > 0) ? (string) $best : ',';
    }

    /**
     * Converte una stringa importo in float.
     * Converts an amount string to float.
     *
     * Gestisce due formati:
     * Handles two formats:
     *   - Europeo  : 1.234,56  → rimuove il punto migliaia, virgola → punto
     *     European : 1.234,56  → removes thousands dot, comma → decimal point
     *   - Anglosassone: 1234.56 o 1,234.56 → rimuove le virgole, punto = decimale
     *     Anglo-Saxon:  1234.56 or 1,234.56 → removes commas, dot = decimal
     *
     * Rimuove anche simboli di valuta (€, $) e apici
     * Also removes currency symbols (€, $) and quotes
     *
     * @return float|null float > 0 oppure null se non parsabile / float > 0 or null if not parseable
     */
    private static function parseImporto(string $val): ?float
    {
        $val = trim($val, " \t\"€$\r\n");
        if ($val === '') {
            return null;
        }

        $hasDot   = str_contains($val, '.');
        $hasComma = str_contains($val, ',');
        if ($hasDot && $hasComma) {
            // Entrambi presenti: l'ultimo separatore indica il decimale
            // Both present: the rightmost separator is the decimal one
            if (strrpos($val, ',') > strrpos($val, '.')) {
                $val = str_replace(['.', ','], ['', '.'], $val);   // europeo
            } else {
                $val = str_replace(',', '', $val);                  // anglosassone
            }
        } elseif ($hasComma) {
            // Solo virgola: è il separatore decimale (formato europeo senza migliaia)
            // Comma only: it is the decimal separator (European format without thousands)
            $val = str_replace(',', '.', $val);
        }
        // Solo punto o nessun separatore: lascia invariato / dot-only or bare integer: leave as-is

        $f = filter_var($val, FILTER_VALIDATE_FLOAT);
        return ($f === false) ? null : $f;
    }
}


// ══════════════════════════════════════════════════════════════════════════════
//  CLASSE: LetturaDb
//  Legge l'anagrafica dipendenti direttamente dal database MySQL.
//  Reads employee registry directly from the MySQL database.
//
//  Sostituisce LetturaXls nel flusso principale: l'anagrafica non deve più
//  essere fornita come file XLS ma è gestita tramite l'interfaccia web.
//  Replaces LetturaXls in the main flow: the registry no longer needs to be
//  provided as an XLS file but is managed via the web interface.
//
//  L'output è identico a LetturaXls::leggi() per garantire l'interoperabilità
//  con il metodo generaDaAnagrafica() di SepaGenerator.
//  Output is identical to LetturaXls::leggi() to ensure interoperability
//  with SepaGenerator::generaDaAnagrafica().
// ══════════════════════════════════════════════════════════════════════════════
class LetturaDb
{
    /**
     * Legge i dipendenti dal database e restituisce lo stesso formato di
     * LetturaXls::leggi(), in modo che i metodi downstream siano intercambiabili.
     * Reads employees from the database and returns the same format as
     * LetturaXls::leggi(), so downstream methods are interchangeable.
     *
     * Ordinamento: prima per gruppo (GROUP), poi numericamente per matricola
     * (CAST AS UNSIGNED) per gestire correttamente "9" < "10" vs ordinamento
     * alfanumerico che darebbe "10" < "9".
     * Ordering: first by group, then numerically by matricola (CAST AS UNSIGNED)
     * to correctly handle "9" < "10" vs alphabetic order which gives "10" < "9".
     *
     * @param PDO   $pdo    Connessione PDO al database / PDO database connection
     * @param array $gruppi Filtro per gruppi — array vuoto = tutti i dipendenti
     *                      Group filter — empty array = all employees
     * @return array        Array indicizzato per MATR, stessa struttura di LetturaXls
     *                      Array indexed by MATR, same structure as LetturaXls
     * @throws RuntimeException Se l'anagrafica è vuota o il gruppo non ha dipendenti
     */
    public static function leggi(PDO $pdo, array $gruppi = [], string $tabella = 'dipendenti'): array
    {
        $tabella  = in_array($tabella, ['dipendenti', 'fornitori'], true) ? $tabella : 'dipendenti';
        $baseSql  = "SELECT matr, ragione_sociale AS nome, iban,
                            ragione_sociale_2, cod_prodotto, tipo_anag,
                            gruppo, bic, mod_pagamento, note
                     FROM `$tabella`";
        $orderSql = "ORDER BY CAST(matr AS UNSIGNED), matr";

        if (empty($gruppi)) {
            // Nessun filtro: recupera tutti i dipendenti
            // No filter: fetch all employees
            $stmt = $pdo->query("$baseSql $orderSql");
        } else {
            // Filtro per gruppi: usa IN con placeholder ? per prevenire SQL injection
            // Group filter: uses IN with ? placeholders to prevent SQL injection
            $placeholders = implode(',', array_fill(0, count($gruppi), '?'));
            $stmt = $pdo->prepare("$baseSql WHERE gruppo IN ($placeholders) $orderSql");
            $stmt->execute(array_values($gruppi));
        }

        $risultato = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            // Indexing per MATR: consente lookup O(1) nel join con il CSV
            // Indexed by MATR: enables O(1) lookup in join with CSV
            $risultato[$row['matr']] = [
                'matr'              => $row['matr'],
                'nome'              => $row['nome'],
                'iban'              => $row['iban'],
                'ragione_sociale_2' => $row['ragione_sociale_2'],
                'cod_prodotto'      => $row['cod_prodotto'],
                'tipo_anag'         => $row['tipo_anag'],
                'gruppo'            => $row['gruppo'],
                'bic'               => $row['bic'],
                'mod_pagamento'     => $row['mod_pagamento'],
                'note'              => $row['note'],
            ];
        }

        if (empty($risultato)) {
            $entita = $tabella === 'fornitori' ? 'fornitore' : 'dipendente';
            $pagina = $tabella === 'fornitori' ? 'Anagrafica Fornitori' : 'Anagrafica';
            throw new RuntimeException(
                "Nessun {$entita} trovato in anagrafica.\n" .
                "Importare prima i dati tramite la pagina {$pagina}."
            );
        }

        return $risultato;
    }
}


// ══════════════════════════════════════════════════════════════════════════════
//  CLASSE: SepaXmlGenerator
//  Genera il documento XML CBIPaymentRequest conforme allo standard CBI/SEPA.
//  Generates the CBIPaymentRequest XML document conforming to CBI/SEPA standard.
//
//  Struttura XML prodotta (versione 00.04.01) / Produced XML structure (v00.04.01):
//
//  <CBIPaymentRequest xmlns="urn:CBI:xsd:CBIPaymentRequest.00.04.01">
//    <GrpHdr>                         ← Intestazione gruppo
//      <MsgId>...</MsgId>             ← ID messaggio univoco
//      <CreDtTm>...</CreDtTm>         ← Timestamp creazione
//      <NbOfTxs>...</NbOfTxs>         ← Numero transazioni
//      <CtrlSum>...</CtrlSum>         ← Somma di controllo totale
//      <InitgPty>                     ← Parte ordinante
//        <Nm>...</Nm>
//        <Id><OrgId><Othr>
//          <Id>CUC</Id>               ← Codice Univoco CBI
//          <Issr>CBI</Issr>
//        </Othr></OrgId></Id>
//      </InitgPty>
//    </GrpHdr>
//    <PmtInf>                         ← Informazioni pagamento
//      <PmtInfId>...</PmtInfId>
//      <PmtMtd>TRA</PmtMtd>          ← Transfer (tipo)
//      <BtchBookg>true</BtchBookg>   ← Addebito batch unico
//      <PmtTpInf>
//        <InstrPrty>NORM</InstrPrty>
//        <SvcLvl><Cd>SEPA</Cd></SvcLvl>
//        <CtgyPurp><Cd>SALA</Cd></CtgyPurp>  ← v01 solo
//      </PmtTpInf>
//      <ReqdExctnDt><Dt>YYYY-MM-DD</Dt></ReqdExctnDt>  ← v01: con <Dt>
//      <Dbtr><Nm>...</Nm></Dbtr>
//      <DbtrAcct><Id><IBAN>...</IBAN></Id></DbtrAcct>
//      <DbtrAgt><FinInstnId><ClrSysMmbId><MmbId>ABI</MmbId>...</>
//      <ChrgBr>SLEV</ChrgBr>          ← Spese: ognuno le proprie
//      <CdtTrfTxInf>                  ← Una per ogni dipendente
//        <PmtId>
//          <InstrId>...</InstrId>
//          <EndToEndId>...</EndToEndId>
//        </PmtId>
//        <Amt><InstdAmt Ccy="EUR">...</InstdAmt></Amt>
//        <Cdtr><Nm>...</Nm></Cdtr>
//        <CdtrAcct><Id><IBAN>...</IBAN></Id></CdtrAcct>
//        <RmtInf><Ustrd>Stipendio 2025-06</Ustrd></RmtInf>
//      </CdtTrfTxInf>
//      ... (ripetuto per ogni dipendente)
//    </PmtInf>
//  </CBIPaymentRequest>
// ══════════════════════════════════════════════════════════════════════════════
class SepaXmlGenerator
{
    /** Configurazione corrente / Current configuration
     *  Chiavi / Keys: cuc, nome_az, iban_az, abi_az, data_esec, causale, descr, formato_xml
     */
    private array $cfg;

    /**
     * @param array $config Array di configurazione / Configuration array:
     *   'cuc'        → Codice Univoco CBI (ABI mittente, es. "02008")
     *   'nome_az'    → Ragione sociale dell'azienda ordinante
     *   'iban_az'    → IBAN del conto aziendale di addebito
     *   'abi_az'     → ABI banca ordinante (5 cifre, es. "02008")
     *   'data_esec'  → Data esecuzione richiesta (YYYY-MM-DD)
     *   'causale'    → SALA (stipendi) o SUPP (supplementi)
     *   'descr'      → Testo causale libera (es. "Stipendio")
     *   'formato_xml'→ "00.04.01" (default) o "00.04.00" (legacy)
     */
    public function __construct(array $config)
    {
        // Verifica presenza di tutti i campi obbligatori
        // Verify all required fields are present
        foreach (['cuc','nome_az','iban_az','abi_az','data_esec','causale','descr'] as $k) {
            if (empty($config[$k])) {
                throw new InvalidArgumentException(
                    "Parametro di configurazione obbligatorio mancante: $k"
                );
            }
        }
        $this->cfg = $config;
    }

    /**
     * Genera l'XML SEPA CBI e lo restituisce come stringa.
     * Generates the SEPA CBI XML and returns it as a string.
     *
     * @param array $dipendenti Array di transazioni, ognuna con:
     *                          Array of transactions, each with:
     *   'nome'            → Ragione sociale (dall'anagrafica) / Name (from registry)
     *   'iban'            → IBAN beneficiario / Beneficiary IBAN
     *   'ragione_sociale' → Sovrascrive 'nome' se valorizzata (dal CSV)
     *                       Overrides 'nome' if set (from CSV)
     *   'importo'         → Importo in euro (float) / Amount in euros (float)
     *
     * @return string  Stringa XML completa e formattata / Complete formatted XML string
     * @throws InvalidArgumentException Se l'array dipendenti è vuoto
     */
    public function genera(array $dipendenti): string
    {
        if (empty($dipendenti)) {
            throw new InvalidArgumentException("Nessun dipendente da pagare.");
        }

        // ── Dati statistici di testa ────────────────────────────────────────
        // Usa sempre la timezone italiana (CET/CEST) indipendentemente dal fuso del server,
        // come richiesto dalle banche italiane sul circuito CBI.
        $now   = new DateTimeImmutable('now', new DateTimeZone('Europe/Rome'));
        // Suffisso micro-tempo per garantire MsgId univoco anche con più file al secondo
        $uid   = substr(str_replace('.', '', (string)microtime(true)), -4);
        $msgId   = 'SEPA-' . $now->format('Ymd-His') . '-' . $uid;  // Max 26 chars — GrpHdr/MsgId
        $pmtInfId = $msgId . '-PM01';                                 // Max 31 chars — PmtInf/PmtInfId (distinto da MsgId)
        // Timestamp ISO 8601 con offset italiano (es. "2025-06-15T14:30:00+02:00")
        $creDt = $now->format('Y-m-d\TH:i:sP');
        $nTx   = count($dipendenti);
        // Somma in centesimi interi per evitare errori di precisione float
        $tot   = array_reduce($dipendenti, fn($c, $d) => $c + (int)round($d['importo'] * 100), 0) / 100;
        // Mese di riferimento per la causale (appare sull'estratto del dipendente)
        // Reference month for the reason (appears on employee's bank statement)
        $mese  = (new DateTimeImmutable($this->cfg['data_esec']))->format('Y-m');

        // ── Selezione versione XML ───────────────────────────────────────────
        // true  = 00.04.01 (pain.001.001.09) — obbligatorio da marzo 2024
        // false = 00.04.00 (pain.001.001.03) — per banche non ancora migrate
        $isV01 = ($this->cfg['formato_xml'] ?? '00.04.01') === '00.04.01';

        // ── Costruzione DOM XML ──────────────────────────────────────────────
        $dom = new DOMDocument('1.0', 'utf-8');
        $dom->formatOutput = true;  // Indentazione leggibile / Human-readable indentation

        // Elemento radice con namespace versione-specifico
        // Root element with version-specific namespace
        $root = $dom->createElement('CBIPaymentRequest');
        $root->setAttribute('xmlns',
            $isV01
                ? 'urn:CBI:xsd:CBIPaymentRequest.00.04.01'
                : 'urn:CBI:xsd:CBIPaymentRequest.00.04.00'
        );
        $dom->appendChild($root);

        // ── GrpHdr — Group Header ────────────────────────────────────────────
        // Intestazione del messaggio: identifica l'ordinante e i totali
        // Message header: identifies the initiating party and totals
        $grp = $this->ap($dom, $root, 'GrpHdr');
        $this->tx($dom, $grp, 'MsgId',   $msgId);           // ID univoco del messaggio / Unique message ID
        $this->tx($dom, $grp, 'CreDtTm', $creDt);           // Data e ora di creazione / Creation date and time
        $this->tx($dom, $grp, 'NbOfTxs', (string)$nTx);     // Numero di transazioni / Transaction count
        $this->tx($dom, $grp, 'CtrlSum', $this->fmtAmt($tot)); // Somma di controllo / Control sum

        // InitgPty — Initiating Party (l'azienda che ordina i pagamenti)
        // InitgPty — Initiating Party (the company ordering the payments)
        $igp  = $this->ap($dom, $grp, 'InitgPty');
        $this->tx($dom, $igp, 'Nm', $this->sepaStr($this->cfg['nome_az']));
        // Identificazione con CUC (Codice Univoco CBI assegnato dalla propria banca)
        // Identification with CUC (Unique CBI Code assigned by your bank)
        $idEl = $this->ap($dom, $igp,   'Id');
        $org  = $this->ap($dom, $idEl,  'OrgId');
        $othr = $this->ap($dom, $org,   'Othr');
        $this->tx($dom, $othr, 'Id',   $this->cfg['cuc']);  // Il CUC identifica l'azienda sul circuito CBI
        $this->tx($dom, $othr, 'Issr', 'CBI');

        // ── PmtInf — Payment Information ────────────────────────────────────
        $pmt = $this->ap($dom, $root, 'PmtInf');
        $this->tx($dom, $pmt, 'PmtInfId',  $pmtInfId);
        $this->tx($dom, $pmt, 'PmtMtd',    'TRA');
        $this->tx($dom, $pmt, 'BtchBookg', 'true');

        // Struttura PmtInf diversa tra le due versioni:
        // v00.04.01: PmtTpInf → ReqdExctnDt/Dt → Dbtr (NbOfTxs/CtrlSum solo in GrpHdr; CtgyPurp per-transazione)
        // v00.04.00: NbOfTxs → CtrlSum → PmtTpInf → ReqdExctnDt → Dbtr (CtgyPurp per-transazione)
        if ($isV01) {
            $pti = $this->ap($dom, $pmt, 'PmtTpInf');
            $this->tx($dom, $pti, 'InstrPrty', 'NORM');
            $this->tx($dom, $this->ap($dom, $pti, 'SvcLvl'), 'Cd', 'SEPA');
            // CtgyPurp non appartiene a PmtInf/PmtTpInf in 00.04.01 — va per-transazione
            $this->tx($dom, $this->ap($dom, $pmt, 'ReqdExctnDt'), 'Dt', $this->cfg['data_esec']);
        } else {
            $this->tx($dom, $pmt, 'NbOfTxs',   (string)$nTx);
            $this->tx($dom, $pmt, 'CtrlSum',   $this->fmtAmt($tot));
            $pti = $this->ap($dom, $pmt, 'PmtTpInf');
            $this->tx($dom, $pti, 'InstrPrty', 'NORM');
            $this->tx($dom, $this->ap($dom, $pti, 'SvcLvl'), 'Cd', 'SEPA');
            // CtgyPurp va per-transazione in v00.04.00 (vedi CdtTrfTxInf)
            $this->tx($dom, $pmt, 'ReqdExctnDt', $this->cfg['data_esec']);
        }

        // Dbtr — Debtor (l'azienda che paga, titolare del conto da addebitare)
        // Dbtr — Debtor (the paying company, holder of the debited account)
        $dbtr = $this->ap($dom, $pmt, 'Dbtr');
        $this->tx($dom, $dbtr, 'Nm', $this->sepaStr($this->cfg['nome_az']));
        // Banche che richiedono PstlAdr nel Dbtr (fuori standard CBI opzionale).
        // Banks requiring PstlAdr in Dbtr (outside the optional CBI standard).
        // Aggiungere ABI qui quando confermato da documentazione banca.
        // Add ABI here when confirmed by bank documentation.
        $banchePstlAdr = ['02008']; // UniCredit
        $indir = trim($this->cfg['indirizzo'] ?? '');
        $local = trim($this->cfg['localita']  ?? '');
        if (in_array($this->cfg['abi_az'], $banchePstlAdr, true) && ($indir !== '' || $local !== '')) {
            $pstlAdr = $this->ap($dom, $dbtr, 'PstlAdr');
            $this->tx($dom, $pstlAdr, 'Ctry', 'IT');
            if ($indir !== '') $this->tx($dom, $pstlAdr, 'AdrLine', $this->sepaStr($indir, 70));
            if ($local !== '') $this->tx($dom, $pstlAdr, 'AdrLine', $this->sepaStr($local, 70));
        }

        // DbtrAcct — Conto del debitore (IBAN aziendale)
        // DbtrAcct — Debtor's account (company IBAN)
        $this->tx($dom,
            $this->ap($dom, $this->ap($dom, $pmt, 'DbtrAcct'), 'Id'),
            'IBAN', $this->cfg['iban_az']
        );

        // DbtrAgt — Banca del debitore identificata tramite ABI CBI
        $clrSysMmbId = $this->ap($dom,
            $this->ap($dom, $this->ap($dom, $pmt, 'DbtrAgt'), 'FinInstnId'),
            'ClrSysMmbId'
        );
        if (!$isV01) {
            // v00.04.00: ClrSysId/Cd=ITNCC identifica esplicitamente il circuito CBI
            $this->tx($dom, $this->ap($dom, $clrSysMmbId, 'ClrSysId'), 'Cd', 'ITNCC');
        }
        // v00.04.01: ClrSysMmbId ammette solo MmbId (ClrSysId non previsto dallo XSD)
        $this->tx($dom, $clrSysMmbId, 'MmbId', $this->cfg['abi_az']);

        // ChrgBr = SLEV: "Shared Expenses Level" — obbligatorio per SEPA SCT
        // ChrgBr = SLEV: "Shared Expenses Level" — mandatory for SEPA Credit Transfer
        // Significa: le spese bancarie sono a carico di ciascuna parte per la propria parte
        // Means: each party pays their own bank charges
        $this->tx($dom, $pmt, 'ChrgBr', 'SLEV');

        // ── Una transazione CdtTrfTxInf per ogni dipendente ─────────────────
        // One CdtTrfTxInf transaction per employee
        foreach ($dipendenti as $i => $dip) {
            // InstrId/EndToEndId: identificatori univoci della transazione
            // InstrId/EndToEndId: unique transaction identifiers
            // Formato: <MsgId>-<seq4cifre>, es. "SEPA-20250615-143000-1234-0001"
            // Format: <MsgId>-<seq4digits>, e.g. "SEPA-20250615-143000-1234-0001"
            $seq     = str_pad((string)($i + 1), 4, '0', STR_PAD_LEFT);
            $instrId = "$msgId-$seq";

            $tx = $this->ap($dom, $pmt, 'CdtTrfTxInf');

            // PmtId — Identificatori pagamento / Payment identifiers
            $pmtId = $this->ap($dom, $tx, 'PmtId');
            $this->tx($dom, $pmtId, 'InstrId',    $instrId);     // ID istruzione (interno) / Instruction ID (internal)
            $this->tx($dom, $pmtId, 'EndToEndId', $instrId);     // ID end-to-end (tracciabilità) / End-to-end ID (traceability)

            // CtgyPurp a livello di singola transazione per entrambe le versioni
            $txPti = $this->ap($dom, $tx, 'PmtTpInf');
            $this->tx($dom, $this->ap($dom, $txPti, 'CtgyPurp'), 'Cd', $this->cfg['causale']);

            // Importo in EUR con 2 decimali (es. "2500.00")
            // Amount in EUR with 2 decimal places (e.g. "2500.00")
            $amt  = $this->ap($dom, $tx, 'Amt');
            $inst = $dom->createElement('InstdAmt', $this->fmtAmt($dip['importo']));
            $inst->setAttribute('Ccy', 'EUR');
            $amt->appendChild($inst);

            // Cdtr — Beneficiario (il dipendente) / Creditor (the employee)
            // Priorità: ragione_sociale dal CSV (può sovrascrivere il nome in anagrafica)
            // Priority: ragione_sociale from CSV (can override registry name)
            // Max 70 caratteri (Max140Text SEPA, CBI limita a 70 nella pratica)
            // Max 70 characters (Max140Text SEPA, CBI limits to 70 in practice)
            $nomeBenef = $this->sepaStr(
                trim($dip['ragione_sociale'] ?? '') ?: ($dip['nome'] ?? ''),
                70
            );
            $cdtr = $this->ap($dom, $tx, 'Cdtr');
            $this->tx($dom, $cdtr, 'Nm', $nomeBenef);

            // Per beneficiari esteri (IBAN non IT), molte banche (es. UniCredit) richiedono l'indirizzo del creditore.
            // Generiamo una struttura PstlAdr di base per passare i controlli formali obbligatori.
            if (!str_starts_with($dip['iban'], 'IT')) {
                $pstlAdrCdtr = $this->ap($dom, $cdtr, 'PstlAdr');
                $countryCode = substr($dip['iban'], 0, 2);
                $this->tx($dom, $pstlAdrCdtr, 'Ctry', $countryCode);
                $this->tx($dom, $pstlAdrCdtr, 'AdrLine', 'Estero');
            }

            // CdtrAcct — IBAN del beneficiario / Beneficiary's IBAN
            $this->tx($dom,
                $this->ap($dom, $this->ap($dom, $tx, 'CdtrAcct'), 'Id'),
                'IBAN', $dip['iban']
            );

            // RmtInf/Ustrd: per BONI usa la causale per riga; per STIP usa la causale globale
            $causaleRiga = trim($dip['causale_riga'] ?? '');
            $causaleText = $causaleRiga !== ''
                ? $this->sepaStr($causaleRiga, 140)
                : $this->sepaStr($this->cfg['descr'], 140);
            $this->tx($dom, $this->ap($dom, $tx, 'RmtInf'), 'Ustrd', $causaleText);
        }

        $xml = $dom->saveXML();
        return $xml !== false ? $xml : '';
    }

    /**
     * Normalizza una stringa al set di caratteri ammesso dallo standard SEPA/EPC.
     * Normalizes a string to the character set allowed by the SEPA/EPC standard.
     *
     * Operazioni eseguite / Operations performed:
     *   1. Sostituisce lettere accentate con equivalenti ASCII (è→e, ö→o, ecc.)
     *      Replaces accented letters with ASCII equivalents
     *   2. Rimuove qualsiasi carattere non nel set SEPA ammesso
     *      Removes any character not in the allowed SEPA set
     *   3. Tronca a $maxLen caratteri (default 70, max SEPA per nomi)
     *      Truncates to $maxLen chars (default 70, SEPA max for names)
     *
     * Set SEPA ammesso / Allowed SEPA set (EPC SCT Rulebook):
     *   A-Z a-z 0-9 spazio / - ? : ( ) . , ' +
     *   A-Z a-z 0-9 space  / - ? : ( ) . , ' +
     *
     * Nota: il carattere '+' è nel set ufficiale CBI/EPC ed è incluso
     * nella regex. Assenza di '+' causerebbe il troncamento di ragioni
     * sociali tipo "ROSSI + BIANCHI SNC".
     * Note: '+' is in the official CBI/EPC set and is included in the regex.
     * Missing '+' would strip it from company names like "ROSSI + BIANCHI SNC".
     *
     * @param string $s      Stringa da normalizzare / String to normalize
     * @param int    $maxLen Lunghezza massima / Maximum length
     * @return string        Stringa normalizzata al set SEPA / SEPA-normalized string
     */
    private function sepaStr(string $s, int $maxLen = 70): string
    {
        static $accentMap = [
            // Minuscole accentate → ASCII / Lowercase accented → ASCII
            'à'=>'a','á'=>'a','â'=>'a','ã'=>'a','ä'=>'a','å'=>'a',
            'è'=>'e','é'=>'e','ê'=>'e','ë'=>'e',
            'ì'=>'i','í'=>'i','î'=>'i','ï'=>'i',
            'ò'=>'o','ó'=>'o','ô'=>'o','õ'=>'o','ö'=>'o',
            'ù'=>'u','ú'=>'u','û'=>'u','ü'=>'u',
            'ý'=>'y','ÿ'=>'y','ñ'=>'n','ç'=>'c',
            // Maiuscole accentate → ASCII / Uppercase accented → ASCII
            'À'=>'A','Á'=>'A','Â'=>'A','Ã'=>'A','Ä'=>'A','Å'=>'A',
            'È'=>'E','É'=>'E','Ê'=>'E','Ë'=>'E',
            'Ì'=>'I','Í'=>'I','Î'=>'I','Ï'=>'I',
            'Ò'=>'O','Ó'=>'O','Ô'=>'O','Õ'=>'O','Ö'=>'O',
            'Ù'=>'U','Ú'=>'U','Û'=>'U','Ü'=>'U',
            'Ý'=>'Y','Ñ'=>'N','Ç'=>'C',
        ];
        $s = strtr($s, $accentMap);
        // Set SEPA ammesso: lettere, cifre, spazio e / - ? : ( ) . , ' +
        // Nota: lo spazio è esplicito (\  ) e + è nel set / Note: space is explicit and + is in set
        $s = preg_replace("/[^A-Za-z0-9\/\-\?:\(\)\.,\'\ +]/", '', $s);
        return mb_substr(trim($s), 0, $maxLen);
    }

    /**
     * Aggiunge un elemento figlio senza testo e lo restituisce.
     * Adds a child element without text and returns it.
     * Shorthand per DOMDocument::createElement + DOMNode::appendChild.
     */
    private function ap(DOMDocument $d, DOMNode $p, string $tag): DOMElement
    {
        $el = $d->createElement($tag);
        $p->appendChild($el);
        return $el;
    }

    /**
     * Aggiunge un elemento figlio con testo e lo restituisce.
     * Adds a child element with text and returns it.
     * Usa createTextNode per gestire correttamente caratteri speciali XML (&, <, >).
     * Uses createTextNode to correctly handle XML special characters (&, <, >).
     */
    private function tx(DOMDocument $d, DOMNode $p, string $tag, string $text): DOMElement
    {
        $el = $d->createElement($tag);
        $el->appendChild($d->createTextNode($text));
        $p->appendChild($el);
        return $el;
    }

    /**
     * Formatta un importo monetario per i tag XML SEPA.
     * Formats a monetary amount for SEPA XML tags.
     *
     * SEPA richiede: 2 decimali, punto come separatore decimale, nessun separatore migliaia.
     * SEPA requires: 2 decimal places, dot as decimal separator, no thousands separator.
     * Esempio / Example: 1234.56 (non / not: "1.234,56" o "1,234.56")
     */
    private function fmtAmt(float $v): string
    {
        return number_format($v, 2, '.', '');
    }
}


// ══════════════════════════════════════════════════════════════════════════════
//  CLASSE: SepaGenerator
//  Orchestratore: combina le sorgenti dati (XLS o DB) con gli importi CSV
//  e chiama SepaXmlGenerator per produrre il file XML finale.
//
//  Orchestrator: combines data sources (XLS or DB) with CSV amounts
//  and calls SepaXmlGenerator to produce the final XML file.
//
//  Flusso dati / Data flow:
//
//  Sorgente anagrafica          CSV importi
//  (XLS o DB)                   (MATR, IMPORTO)
//       │                              │
//       ▼                              ▼
//  LetturaXls/LetturaDb         LetturaCsv
//       │                              │
//       └──────────── JOIN su MATR ────┘
//                          │
//                          ▼
//                  SepaXmlGenerator.genera()
//                          │
//                          ▼
//               File XML su filesystem
// ══════════════════════════════════════════════════════════════════════════════
class SepaGenerator
{
    /**
     * Versione LEGACY: legge l'anagrafica da file XLS.
     * LEGACY version: reads registry from XLS file.
     *
     * Mantenuta per compatibilità con eventuali script esterni che non usano il DB.
     * Kept for compatibility with external scripts that don't use the DB.
     *
     * @param string $pathXls     Percorso file XLS anagrafica / Registry XLS file path
     * @param string $pathCsv     Percorso file CSV importi / Amounts CSV file path
     * @param string $pathOutput  Percorso file XML di output / Output XML file path
     * @param array  $config      Configurazione SEPA (vedi SepaXmlGenerator::__construct)
     * @return array              ['nTx'=>int, 'totale'=>float, 'avvisi'=>string[]]
     */
    public static function esegui(
        string $pathXls,
        string $pathCsv,
        string $pathOutput,
        array  $config
    ): array {
        $anagrafica = LetturaXls::leggi($pathXls);
        return self::generaDaAnagrafica($anagrafica, $pathCsv, $pathOutput, $config);
    }

    /**
     * Versione DATABASE (corrente): legge l'anagrafica dal database MySQL.
     * DATABASE version (current): reads registry from MySQL database.
     *
     * Questa è la versione principale usata da processa.php.
     * This is the main version used by processa.php.
     *
     * @param PDO    $pdo         Connessione PDO al database / PDO database connection
     * @param string $pathCsv     Percorso file CSV importi / Amounts CSV file path
     * @param string $pathOutput  Percorso file XML di output / Output XML file path
     * @param array  $config      Configurazione SEPA / SEPA configuration
     * @param array  $gruppi      Filtro gruppi [] = tutti / Group filter [] = all
     * @return array              ['nTx'=>int, 'totale'=>float, 'avvisi'=>string[]]
     */
    public static function eseguiDaDb(
        PDO    $pdo,
        string $pathCsv,
        string $pathOutput,
        array  $config,
        array  $gruppi  = [],
        string $tabella = 'dipendenti'
    ): array {
        $anagrafica = LetturaDb::leggi($pdo, $gruppi, $tabella);
        return self::generaDaAnagrafica($anagrafica, $pathCsv, $pathOutput, $config);
    }

    /**
     * Logica comune condivisa da esegui() e eseguiDaDb().
     * Common logic shared by esegui() and eseguiDaDb().
     *
     * Esegue il JOIN tra l'anagrafica e gli importi CSV sulla chiave MATR:
     *   - MATR nel CSV ma non in anagrafica → avviso non-bloccante (nonInAna)
     *   - MATR in anagrafica ma non nel CSV → avviso non-bloccante (nonInCsv = non pagati)
     *   - MATR in entrambi → inclusa nella distinta XML
     *
     * Performs JOIN between registry and CSV amounts on the MATR key:
     *   - MATR in CSV but not in registry → non-blocking warning (nonInAna)
     *   - MATR in registry but not in CSV → non-blocking warning (nonInCsv = unpaid)
     *   - MATR in both → included in the XML payment file
     *
     * @internal
     */
    private static function generaDaAnagrafica(
        array  $anagrafica,
        string $pathCsv,
        string $pathOutput,
        array  $config
    ): array {
        // Leggi gli importi dal CSV degli stipendi
        // Read amounts from the payroll CSV
        $importi = LetturaCsv::leggi($pathCsv);

        // Ordina gli importi per matricola: prima numericamente, poi alfanumericamente
        // per garantire che "9" < "10" e non l'ordinamento stringa "10" < "9"
        uksort($importi, fn($a, $b) => (int)$a !== (int)$b ? (int)$a <=> (int)$b : strcmp($a, $b));

        // ── JOIN anagrafica + importi sulla chiave MATR ──────────────────────
        $dipendenti  = [];
        $nonInAna    = [];  // Nel CSV ma non in anagrafica / In CSV but not in registry
        $nonInCsv    = [];  // In anagrafica ma non nel CSV / In registry but not in CSV

        foreach ($importi as $matr => $imp) {
            if (isset($anagrafica[$matr])) {
                $ana = $anagrafica[$matr];
                // In database: usa nome dell'anagrafica e IBAN dell'anagrafica (o CSV se anagrafica vuoto)
                $nome = $ana['nome'];
                $iban = $ana['iban'] ?: ($imp['iban'] ?? '');
            } else {
                // Non in database: usa dati dal CSV se l'IBAN è presente
                $nome = $imp['ragione_sociale'];
                $iban = $imp['iban'] ?? '';
                if ($iban === '') {
                    $nonInAna[] = $matr;
                    continue;
                }
            }

            // Normalizza e valida IBAN
            $valIban = validaIban($iban);
            if ($valIban === false) {
                $nonInAna[] = $matr . ' (IBAN non valido: "' . $iban . '")';
                continue;
            }

            $dipendenti[] = [
                'nome'            => $nome,
                'iban'            => $valIban,
                'ragione_sociale' => $imp['ragione_sociale'],
                'importo'         => $imp['importo'],
                'causale_riga'    => $imp['causale'] ?? '',
            ];
        }

        // Individua i dipendenti in anagrafica ma non nel CSV (non saranno pagati)
        // Find employees in registry but not in CSV (they won't be paid this month)
        foreach ($anagrafica as $matr => $ana) {
            if (!isset($importi[$matr])) {
                $nonInCsv[] = $matr;
            }
        }

        // Costruisce avvisi informativi (non bloccanti) per il log e l'interfaccia
        // Build informational warnings (non-blocking) for log and interface
        $avvisi = [];
        if (!empty($nonInAna)) {
            $avvisi[] = 'Matricole nel CSV senza anagrafica: ' . implode(', ', $nonInAna);
        }
        if (!empty($nonInCsv)) {
            $avvisi[] = 'Voci in anagrafica non nel CSV (non pagate): ' . implode(', ', $nonInCsv);
        }

        // Se dopo il join non ci sono voci da pagare, errore bloccante
        // If after the join there are no entries to pay, blocking error
        if (empty($dipendenti)) {
            throw new RuntimeException(
                "Nessuna voce da pagare dopo il join anagrafica + CSV.\n" .
                "Verificare che le matricole nel CSV corrispondano a quelle in anagrafica.\n" .
                (empty($avvisi) ? '' : implode("\n", $avvisi))
            );
        }

        // ── Genera il file XML ───────────────────────────────────────────────
        $gen = new SepaXmlGenerator($config);
        $xml = $gen->genera($dipendenti);

        // Scrivi l'XML su filesystem (il chiamante gestirà l'invio al browser)
        // Write XML to filesystem (caller handles sending to browser)
        if (file_put_contents($pathOutput, $xml) === false) {
            throw new RuntimeException("Impossibile scrivere il file XML: $pathOutput");
        }

        return [
            'nTx'    => count($dipendenti),
            'totale' => round(array_sum(array_column($dipendenti, 'importo')), 2),
            'avvisi' => $avvisi,
        ];
    }
}

<?php
/**
 * storico_export.php — Esportazione singola distinta in Excel (.xlsx) o PDF
 *
 * Parametri GET:
 *   format : 'excel' | 'pdf'
 *   id     : ID distinta (intero > 0, obbligatorio)
 */
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;

require_once __DIR__ . '/db.php';
requireLogin();

// ── Parametri ─────────────────────────────────────────────────────────────────
$format = in_array($_GET['format'] ?? '', ['excel', 'pdf']) ? $_GET['format'] : 'excel';
$id     = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    http_response_code(400);
    exit('ID distinta non valido.');
}

// ── Carica distinta e relative righe ─────────────────────────────────────────
$pdo = getDb();

$stmtD = $pdo->prepare("SELECT * FROM storico_distinte WHERE id = ?");
$stmtD->execute([$id]);
$d = $stmtD->fetch();

if (!$d) {
    http_response_code(404);
    exit('Distinta non trovata.');
}

$stmtR = $pdo->prepare(
    "SELECT * FROM storico_righe WHERE distinta_id = ? ORDER BY CAST(matr AS UNSIGNED), matr"
);
$stmtR->execute([$id]);
$righe = $stmtR->fetchAll();

// ── Helper ────────────────────────────────────────────────────────────────────
function meseIt(string $mese): string
{
    static $n = [
        '01'=>'Gennaio','02'=>'Febbraio','03'=>'Marzo','04'=>'Aprile',
        '05'=>'Maggio','06'=>'Giugno','07'=>'Luglio','08'=>'Agosto',
        '09'=>'Settembre','10'=>'Ottobre','11'=>'Novembre','12'=>'Dicembre',
    ];
    [$y, $m] = explode('-', $mese . '-');
    return ($n[$m] ?? $m) . ' ' . $y;
}

function fEur(float $v): string { return number_format($v, 2, ',', '.'); }

// Variabili comode
$isBoni  = $d['tipo'] === 'BONI';
$tipoLbl = $isBoni ? 'Bonifici Fornitori' : 'Stipendi Dipendenti';
$meseLbl = meseIt($d['mese']);
$dataFmt = date('d/m/Y', strtotime($d['data_esecuzione']));
$distTot = (float)$d['totale'];
$nRighe  = count($righe);
$safeName = preg_replace('/[^A-Z0-9_]/i', '_', $d['ragione_sociale_az']);
$fileBase = 'distinta_' . $d['mese'] . '_' . $safeName . '_' . $d['tipo'];


// ══════════════════════════════════════════════════════════════════════════════
//  EXPORT EXCEL
// ══════════════════════════════════════════════════════════════════════════════
if ($format === 'excel') {
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!file_exists($autoload)) {
        http_response_code(500);
        exit('Dipendenze Composer non installate.');
    }
    require_once $autoload;

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Distinta');

    // ── Stili ─────────────────────────────────────────────────────────────────
    $stTitle = [
        'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => 'E55A28']],
    ];
    $stMeta = [
        'font' => ['size' => 9, 'color' => ['rgb' => '666666']],
    ];
    $stColHead = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FF6B35']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
    ];
    $stTotal = [
        'font' => ['bold' => true],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFF8F5']],
        'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN,
                                'color'       => ['rgb' => 'FF8C61']]],
    ];

    // ── Intestazione ─────────────────────────────────────────────────────────
    $lastCol = $isBoni ? 'E' : 'D';
    $row = 1;

    $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
    $sheet->setCellValue("A{$row}", 'Distinta ' . $tipoLbl . ' — ' . $meseLbl);
    $sheet->getStyle("A{$row}")->applyFromArray($stTitle);
    $row++;

    $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
    $sheet->setCellValue("A{$row}",
        $d['ragione_sociale_az'] .
        '  ·  Data esecuzione: ' . $dataFmt .
        '  ·  Causale: ' . $d['causale']
    );
    $sheet->getStyle("A{$row}")->applyFromArray($stMeta);
    $row++;
    $row++; // vuota

    // ── Header colonne ────────────────────────────────────────────────────────
    $headerRow = $row;
    $sheet->setCellValue("A{$row}", 'MATR');
    $sheet->setCellValue("B{$row}", 'Ragione Sociale');
    $sheet->setCellValue("C{$row}", 'Importo (€)');
    if ($isBoni) {
        $sheet->setCellValue("D{$row}", 'Causale');
        $sheet->setCellValue("E{$row}", 'Note');
    }
    $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray($stColHead);
    $sheet->getRowDimension($row)->setRowHeight(18);
    $row++;

    // ── Righe dati ────────────────────────────────────────────────────────────
    $totCalc = 0.0;
    foreach ($righe as $r) {
        $sheet->setCellValue("A{$row}", $r['matr']);
        $sheet->setCellValue("B{$row}", $r['ragione_sociale']);
        $sheet->setCellValue("C{$row}", (float)$r['importo']);
        if ($isBoni) {
            $sheet->setCellValue("D{$row}", $r['causale']);
        }
        $totCalc += (float)$r['importo'];
        $row++;
    }

    // ── Totale ────────────────────────────────────────────────────────────────
    $sheet->mergeCells("A{$row}:B{$row}");
    $sheet->setCellValue("A{$row}", 'TOTALE — ' . $nRighe . ' pagamenti');
    $sheet->setCellValue("C{$row}", $totCalc);
    $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray($stTotal);

    // ── Formato valuta colonna C ──────────────────────────────────────────────
    $sheet->getStyle("C{$headerRow}:C{$row}")
          ->getNumberFormat()->setFormatCode('#,##0.00');

    // ── Larghezze colonne ─────────────────────────────────────────────────────
    $sheet->getColumnDimension('A')->setWidth(12);
    $sheet->getColumnDimension('B')->setWidth(36);
    $sheet->getColumnDimension('C')->setWidth(16);
    if ($isBoni) {
        $sheet->getColumnDimension('D')->setWidth(36);
        $sheet->getColumnDimension('E')->setWidth(20);
    }
    $sheet->freezePane('A' . ($headerRow + 1));

    // ── Output ────────────────────────────────────────────────────────────────
    logActivity('export_distinta_excel',
        "ID {$id} — {$meseLbl} — {$d['ragione_sociale_az']} — {$nRighe} righe"
    );

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $fileBase . '.xlsx"');
    header('Cache-Control: max-age=0');
    header('Pragma: public');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}


// ══════════════════════════════════════════════════════════════════════════════
//  EXPORT PDF — via mPDF
// ══════════════════════════════════════════════════════════════════════════════
$autoload = __DIR__ . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    http_response_code(500);
    exit('Dipendenze Composer non installate.');
}
require_once $autoload;

if (!class_exists('\Mpdf\Mpdf')) {
    http_response_code(500);
    exit('Libreria mPDF non installata. Esegui: composer require mpdf/mpdf');
}

// ── Costruisce HTML per mPDF ──────────────────────────────────────────────────
$totCalc = array_sum(array_column($righe, 'importo'));

$righeHtml = '';
foreach ($righe as $i => $r) {
    $bg = ($i % 2 === 0) ? '#ffffff' : '#f9fcf9';
    $righeHtml .= '<tr style="background:' . $bg . '">'
        . '<td class="matr">' . h($r['matr']) . '</td>'
        . '<td>' . h($r['ragione_sociale']) . '</td>'
        . '<td class="num">€ ' . h(fEur((float)$r['importo'])) . '</td>'
        . ($isBoni ? '<td class="caus">' . h($r['causale']) . '</td>' : '')
        . '</tr>';
}

$causaleColHead = $isBoni ? '<th style="text-align:left">Causale</th>' : '';

$html = '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8">
<style>
  body { font-family: Helvetica, Arial, sans-serif; font-size: 9pt; color: #1a2332; }

  .header-box { border-bottom: 2.5pt solid #FF6B35; padding-bottom: 8pt; margin-bottom: 10pt;
                display: table; width: 100%; }
  .header-left  { display: table-cell; vertical-align: top; }
  .header-right { display: table-cell; vertical-align: top; text-align: right; }
  .doc-title    { font-size: 14pt; font-weight: bold; color: #E55A28; }
  .doc-sub      { font-size: 8pt; color: #888; margin-top: 2pt; }

  .meta-bar { background: #fff8f5; border: 0.5pt solid #FF8C61; border-radius: 3pt;
              padding: 5pt 8pt; font-size: 8pt; color: #E55A28; margin-bottom: 10pt; }
  .meta-bar td { padding: 2pt 10pt 2pt 0; vertical-align: top; }
  .meta-lbl { font-weight: bold; color: #E55A28; white-space: nowrap; }

  table.righe { width: 100%; border-collapse: collapse; font-size: 8.5pt; margin-top: 6pt; }
  table.righe th { background: #FF6B35; color: #fff; padding: 5pt 6pt; text-align: left;
                   font-size: 8pt; font-weight: bold; }
  table.righe th.num { text-align: right; }
  table.righe td { padding: 4pt 6pt; border-bottom: 0.3pt solid #e0e0e0; vertical-align: middle; }
  table.righe td.matr { font-family: Courier, monospace; font-size: 8pt; color: #555;
                        width: 60pt; }
  table.righe td.num  { text-align: right; font-weight: bold; width: 80pt; }
  table.righe td.caus { font-size: 7.5pt; color: #555; }

  .tfoot-row td { background: #fff8f5; font-weight: bold; border-top: 1.5pt solid #FF6B35;
                  padding: 5pt 6pt; }
  .tfoot-row td.num { color: #E55A28; text-align: right; }

  .footer { border-top: 0.5pt solid #ddd; margin-top: 14pt; padding-top: 5pt;
            font-size: 7pt; color: #aaa; }
</style>
</head><body>

<div class="header-box">
  <div class="header-left">
    <div class="doc-title">Distinta ' . h($tipoLbl) . '</div>
    <div class="doc-sub">SEPA CBI Generator — Connexia</div>
  </div>
  <div class="header-right">
    <div style="font-size:11pt;font-weight:bold;color:#FF6B35">Connexia</div>
    <div class="doc-sub">Generato il ' . date('d/m/Y \a\l\l\e H:i') . '</div>
  </div>
</div>

<table class="meta-bar">
  <tr>
    <td><span class="meta-lbl">Mese:</span> ' . h($meseLbl) . '</td>
    <td><span class="meta-lbl">Azienda:</span> ' . h($d['ragione_sociale_az']) . '</td>
    <td><span class="meta-lbl">Data esecuzione:</span> ' . h($dataFmt) . '</td>
    <td><span class="meta-lbl">Causale:</span> ' . h($d['causale']) . '</td>
  </tr>
</table>

<table class="righe">
  <thead>
    <tr>
      <th>MATR</th>
      <th>Ragione Sociale</th>
      <th class="num">Importo</th>
      ' . $causaleColHead . '
    </tr>
  </thead>
  <tbody>' . $righeHtml . '</tbody>
  <tfoot>
    <tr class="tfoot-row">
      <td colspan="2">TOTALE — ' . $nRighe . ' pagament' . ($nRighe === 1 ? 'o' : 'i') . '</td>
      <td class="num">€ ' . h(fEur($totCalc)) . '</td>
      ' . ($isBoni ? '<td></td>' : '') . '
    </tr>
  </tfoot>
</table>

<div class="footer">
  SEPA CBI Generator · CBIPaymentRequest 00.04.01 · Connexia — Elaborazione dati su server locale
</div>

</body></html>';

// ── Genera PDF con mPDF ───────────────────────────────────────────────────────
try {
    $mpdf = new \Mpdf\Mpdf([
        'format'         => 'A4',
        'margin_top'     => 14,
        'margin_bottom'  => 14,
        'margin_left'    => 16,
        'margin_right'   => 16,
        'default_font'   => 'helvetica',
    ]);
    $mpdf->SetTitle('Distinta ' . $meseLbl . ' — ' . $d['ragione_sociale_az']);
    $mpdf->SetAuthor('SEPA CBI Generator — Connexia');
    $mpdf->WriteHTML($html);

    logActivity('export_distinta_pdf',
        "ID {$id} — {$meseLbl} — {$d['ragione_sociale_az']} — {$nRighe} righe"
    );

    $mpdf->Output($fileBase . '.pdf', 'D');  // D = force download
} catch (\Throwable $ex) {
    http_response_code(500);
    exit('Errore generazione PDF: ' . $ex->getMessage());
}
exit;

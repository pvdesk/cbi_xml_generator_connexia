<!-- ══ STEP 4: RIEPILOGO E GENERA ══════════════════════════════ -->
<div class="panel" id="step4">
  <div class="panel-head">
    <div class="panel-icon">🚀</div>
    <div>
      <h2>Riepilogo &amp; Generazione</h2>
      <p>Verifica i dati, scarica il riepilogo e genera il file XML da caricare sul portale CBI della tua banca</p>
    </div>
  </div>
  <div class="panel-body">

    <!-- Parametri aziendali -->
    <div class="summary" id="summary-box">
      <div class="summary-item">
        <label>Azienda Ordinante</label>
        <span id="sum-nome">—</span>
      </div>
      <div class="summary-item">
        <label>CUC</label>
        <span id="sum-cuc">—</span>
      </div>
      <div class="summary-item full">
        <label>IBAN Addebito</label>
        <span id="sum-iban">—</span>
      </div>
      <div class="summary-item">
        <label>Data Esecuzione</label>
        <span id="sum-data">—</span>
      </div>
      <div class="summary-item">
        <label>Tipo Disposizione</label>
        <span id="sum-causale">—</span>
      </div>
      <div class="summary-item full">
        <label>Causale Beneficiari</label>
        <span id="sum-descr">—</span>
      </div>
      <div class="summary-item">
        <label id="sum-n-label">Dipendenti da pagare</label>
        <span id="sum-n">—</span>
      </div>
      <div class="summary-item">
        <label>Totale EUR</label>
        <span id="sum-tot" style="color:var(--green-dark);font-weight:700">—</span>
      </div>
      <div class="summary-item full" id="sum-gruppi-row" style="display:none">
        <label>Gruppi selezionati</label>
        <span id="sum-gruppi">—</span>
      </div>
      <div class="summary-item" id="sum-modalita-row" style="display:none">
        <label>Modalità XML</label>
        <span id="sum-modalita">—</span>
      </div>
    </div>

    <!-- Dettaglio importi -->
    <div id="riep-importi-section" style="margin-top:22px">
      <div class="riep-header">
        <h3 class="riep-title">Dettaglio importi da pagare</h3>
        <div class="riep-actions">
          <button class="btn btn-ghost btn-sm" onclick="scaricaRiepilogoExcel()">
            📊 Scarica Excel
          </button>
          <button class="btn btn-ghost btn-sm" onclick="window.print()">
            🖨️ Stampa / PDF
          </button>
        </div>
      </div>
      <div class="tbl-wrap">
        <table class="riep-tbl" id="riep-tbl">
          <thead>
            <tr>
              <th style="width:80px">MATR.</th>
              <th>RAGIONE SOCIALE</th>
              <th style="width:210px">IBAN</th>
              <th style="width:140px;text-align:right">IMPORTO (€)</th>
              <th class="riep-th-causale" style="display:none">CAUSALE</th>
            </tr>
          </thead>
          <tbody id="riep-tbody"></tbody>
          <tfoot id="riep-tfoot"></tfoot>
        </table>
      </div>
    </div>

    <!-- Bottoni riepilogo: Torna | Prosegui -->
    <div class="btn-row" id="btn-row-riep">
      <button class="btn btn-ghost" onclick="goStep(3)">← Torna a Importi</button>
      <button class="btn btn-primary" id="btn-prosegui" onclick="avviaGenerazione()">
        ⚡ Prosegui alla Creazione XML →
      </button>
    </div>

    <!-- Barra di progresso durante la generazione -->
    <div class="progress-wrap" id="progress-wrap">
      <div class="progress-label" id="progress-label">Elaborazione in corso…</div>
      <div class="progress-track">
        <div class="progress-fill" id="progress-fill"></div>
      </div>
    </div>

    <!-- Area risultato (successo o errore) -->
    <div id="result-area" style="display:none"></div>

    <!-- Bottone genera — nascosto, usato internamente da generaXml() -->
    <button id="btn-genera" style="display:none"></button>

    <!-- Bottone indietro mostrato solo dopo errore di generazione -->
    <div class="btn-row" id="genera-row" style="display:none">
      <button class="btn btn-ghost" onclick="tornaARiepilogo()">← Torna al riepilogo</button>
    </div>

  </div>
</div>

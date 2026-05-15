<!-- ══ STEP 3: IMPORTI ════════════════════════════════════════ -->
<div class="panel" id="step3">
  <div class="panel-head">
    <div class="panel-icon">💶</div>
    <div>
      <h2 id="step3-title">Importi da Pagare</h2>
      <p id="step3-desc">Inserisci manualmente o carica un CSV con le colonne: MATR · RAGIONE_SOCIALE · IMPORTO</p>
    </div>
  </div>
  <div class="panel-body">

    <!-- SELEZIONE GRUPPI (solo STIP) -->
    <div class="gruppi-section" id="gruppi-section" style="display:none">
      <h3>📋 Gruppi da includere nel pagamento</h3>
      <div class="gruppi-grid" id="gruppi-grid">
        <!-- popolato via JS -->
      </div>
      <div class="modalita-row">
        <label class="modalita-opt">
          <input type="radio" name="modalita-xml" value="singolo" checked>
          <span><strong>XML unico</strong> — tutti i gruppi selezionati in un solo file</span>
        </label>
        <label class="modalita-opt">
          <input type="radio" name="modalita-xml" value="multiplo">
          <span><strong>XML per gruppo</strong> — un file XML per cantiere, scaricati in archivio ZIP</span>
        </label>
      </div>
    </div>

    <div class="tab-switcher">
      <button class="tab-btn active" onclick="switchTab('manual')">✏️ Inserimento manuale</button>
      <button class="tab-btn" onclick="switchTab('csv')">📄 Carica CSV</button>
    </div>

    <!-- TAB MANUALE -->
    <div id="tab-manual">
      <div class="tbl-wrap">
        <table class="importi-tbl" id="importi-table">
          <thead>
            <tr>
              <th style="width:36px"></th>
              <th style="width:80px">MATR.</th>
              <th id="th-nome-label">RAGIONE SOCIALE</th>
              <th style="width:210px">IBAN</th>
              <th style="width:130px">IMPORTO (€)</th>
              <th class="th-causale" style="display:none;min-width:200px">CAUSALE</th>
              <th style="width:36px"></th>
            </tr>
          </thead>
          <tbody id="importi-tbody"></tbody>
        </table>
      </div>
      <button class="btn-add-row" id="btn-add-row" onclick="aggiungiRiga()">+ Aggiungi riga</button>
      <p class="hint" style="margin-top:10px" id="hint-matr">
        MATR deve corrispondere esattamente alla matricola in anagrafica database.
        RAGIONE_SOCIALE è opzionale — se vuoto usa il nome dall'anagrafica.
      </p>
    </div>

    <!-- TAB CSV -->
    <div id="tab-csv" style="display:none">
      <div class="dropzone" id="csv-drop"
           onclick="document.getElementById('csv-input').click()">
        <input type="file" id="csv-input" accept=".csv,.txt"
               style="display:none" onchange="fileSelezionato(this,'csv')">
        <span class="dropzone-icon" id="csv-icon">📄</span>
        <div class="dropzone-text">
          <strong>Clicca</strong> o trascina il file CSV
        </div>
        <div class="dropzone-hint">Separatori supportati: virgola · punto e virgola · tab</div>
        <div class="file-name" id="csv-fname"></div>
      </div>
      <div style="margin-top:14px">
        <p style="font-size:12px;color:var(--muted);margin-bottom:6px">Formato CSV atteso:</p>
        <pre class="csv-example" id="csv-format-stip">MATR,RAGIONE_SOCIALE,IMPORTO
1,ROSSI MARIO,2500.00
2,BIANCHI LAURA,1800.50
3,VERDI GIUSEPPE,3200.00</pre>
        <pre class="csv-example" id="csv-format-boni" style="display:none">MATR,RAGIONE_SOCIALE,IMPORTO,CAUSALE
F001,FORNITORE SRL,1200.00,Fattura n. 123/2026
F002,SERVIZI SNC,850.50,Fattura n. 124/2026</pre>
      </div>
    </div>

    <div class="btn-row">
      <button class="btn btn-ghost" onclick="goStep(2)">← Indietro</button>
      <button class="btn btn-primary" onclick="validaImporti()">Continua →</button>
    </div>
  </div>
</div>

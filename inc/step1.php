<!-- ══ STEP 1: CONFIGURAZIONE ══════════════════════════════════ -->
<div class="panel active" id="step1">
  <div class="panel-head">
    <div class="panel-icon">⚙️</div>
    <div>
      <h2>Parametri Aziendali</h2>
      <p>Inserisci i dati dell'ordinante — vengono mantenuti per la sessione corrente</p>
    </div>
  </div>
  <div class="panel-body">

    <!-- Selettore tipo distinta -->
    <div class="tipo-bar">
      <button class="tipo-btn active" data-tipo="STIP" onclick="setTipoDistinta('STIP')">
        👥 Stipendi Dipendenti
      </button>
      <button class="tipo-btn" data-tipo="BONI" onclick="setTipoDistinta('BONI')">
        🏢 Bonifici Fornitori
      </button>
    </div>

    <!-- Selezione profilo aziendale -->
    <div class="profile-bar">
      <span class="profile-bar-lbl">Profilo</span>
      <select id="profilo-sel" onchange="selezionaProfilo()">
        <option value="">— Compila manualmente —</option>
      </select>
      <button class="btn-icon" onclick="openSalvaProfiloModal()" title="Salva/Aggiorna profilo">💾 Salva profilo</button>
      <button class="btn-icon del" id="btn-del-profilo" onclick="eliminaProfiloCorrente()"
              title="Elimina profilo selezionato" style="display:none">🗑</button>
    </div>
    <hr class="profile-divider">

    <div class="field-grid">
      <div class="field">
        <label>CUC (Codice Univoco CBI)<span class="req">*</span></label>
        <input type="text" id="cfg_cuc" class="mono"
               placeholder="8 caratteri — es. 0123456Z" maxlength="8">
        <span class="hint">Richiedi alla tua banca se non disponibile</span>
      </div>
      <div class="field">
        <label>Ragione Sociale Azienda<span class="req">*</span></label>
        <input type="text" id="cfg_nome" placeholder="POLICLINICO CT SRL">
      </div>
    </div>

    <div class="field-grid single" style="margin-top:18px">
      <div class="field">
        <label>IBAN Conto di Addebito<span class="req">*</span></label>
        <input type="text" id="cfg_iban" class="mono"
               placeholder="IT00 X000 0000 0000 0000 0000 000" maxlength="34">
        <span class="hint">IBAN del conto aziendale da addebitare — senza spazi</span>
      </div>
    </div>

    <div class="field-grid" style="margin-top:18px;grid-template-columns:1fr 1fr">
      <div class="field">
        <label>Banca Ordinante</label>
        <select id="cfg_banca" onchange="setBancaAbi(this.value)">
          <option value="">— Seleziona banca (o compila ABI manualmente) —</option>
          <option value="02008">UniCredit</option>
          <option value="03069">Intesa Sanpaolo</option>
          <option value="05034">Banco BPM</option>
          <option value="01030">Monte dei Paschi di Siena (MPS)</option>
          <option value="05387">BPER Banca</option>
          <option value="03311">Crédit Agricole Italia</option>
          <option value="01005">BNL (BNP Paribas)</option>
          <option value="03032">Credem</option>
          <option value="03268">Banca Sella</option>
          <option value="03015">FinecoBank</option>
          <option value="05584">Banca Mediolanum</option>
          <option value="05696">Banca Popolare di Sondrio</option>
          <option value="01015">Banco di Sardegna</option>
          <option value="06045">Cassa di Risparmio di Bolzano</option>
          <option value="07986">ING Italia</option>
          <option value="03532">Mediobanca</option>
        </select>
        <span class="hint">Selezionando la banca viene compilato l'ABI in automatico</span>
      </div>
      <div class="field">
        <label>Formato XML CBI</label>
        <select id="cfg_formato">
          <option value="00.04.01">00.04.01 — Standard attuale (dal mar.2024)</option>
          <option value="00.04.00">00.04.00 — Formato precedente</option>
        </select>
        <span class="hint">Usa 00.04.01 per tutte le banche aggiornate</span>
      </div>
    </div>

    <div class="field-grid triple" style="margin-top:18px">
      <div class="field">
        <label>ABI Banca<span class="req">*</span></label>
        <input type="text" id="cfg_abi" class="mono" placeholder="02008" maxlength="5"
               oninput="sincronizzaSelectBanca(this.value)">
        <span class="hint">5 cifre — compilato automaticamente dalla selezione banca</span>
      </div>
      <div class="field">
        <label>Tipo Disposizione<span class="req">*</span></label>
        <select id="cfg_causale">
          <option value="SALA">SALA — Stipendi</option>
          <option value="SUPP">SUPP — Bonifici generici</option>
        </select>
      </div>
      <div class="field">
        <label>Data Esecuzione<span class="req">*</span></label>
        <input type="date" id="cfg_data">
      </div>
    </div>

    <div class="field-grid single" style="margin-top:18px">
      <div class="field">
        <label>Causale per i Beneficiari</label>
        <input type="text" id="cfg_descr" placeholder="Stipendio" value="Stipendio">
        <span class="hint">Testo visibile sull'estratto conto del dipendente</span>
      </div>
    </div>

    <div class="field-grid" style="margin-top:18px">
      <div class="field">
        <label>Indirizzo Azienda</label>
        <input type="text" id="cfg_indirizzo" placeholder="Via Roma 1" maxlength="70">
        <span class="hint">Facoltativo — richiesto da alcune banche (es. UniCredit)</span>
      </div>
      <div class="field">
        <label>Città Azienda</label>
        <input type="text" id="cfg_localita" placeholder="Milano" maxlength="70">
        <span class="hint">Facoltativo — richiesto da alcune banche (es. UniCredit)</span>
      </div>
    </div>

    <div class="btn-row right">
      <button class="btn btn-primary" onclick="salvaConfig()">Continua →</button>
    </div>
  </div>
</div>

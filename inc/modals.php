<!-- ══ MODAL: Salva / Aggiorna profilo ════════════════════════════ -->
<div class="povl" id="povl-profilo">
  <div class="pcard">
    <div class="pcard-strip"></div>
    <div class="pcard-head">
      <h3 id="sp-title">Salva profilo</h3>
      <button class="pcard-close" onclick="chiudiProfiloModal()">✕</button>
    </div>
    <div class="pcard-body">
      <div class="perr" id="sp-err"></div>
      <input type="hidden" id="sp-id">
      <div class="pfield">
        <label>Nome profilo <span style="color:var(--red)">*</span></label>
        <input type="text" id="sp-nome"
               placeholder="es. UniCredit — Policlinico CT" maxlength="100"
               onkeydown="if(event.key==='Enter')salvaProfiloModal()">
        <span style="font-size:11px;color:var(--muted)">
          Identificativo che comparirà nel menù di selezione
        </span>
      </div>
      <label class="pcheck">
        <input type="checkbox" id="sp-predefinito">
        Imposta come profilo predefinito — verrà caricato automaticamente all'avvio
      </label>
    </div>
    <div class="pcard-foot">
      <button class="btn btn-ghost" onclick="chiudiProfiloModal()">Annulla</button>
      <button class="btn btn-primary" id="btn-sp-salva" onclick="salvaProfiloModal()">
        💾 Salva
      </button>
    </div>
  </div>
</div>

<!-- ══ MODAL: Modifica dipendente (da scheda Importi) ═══════════════ -->
<div class="povl" id="povl-dip">
  <div class="pcard" style="max-width:580px">
    <div class="pcard-strip"></div>
    <div class="pcard-head">
      <h3>✏️ Modifica dipendente</h3>
      <button class="pcard-close" onclick="chiudiModaleModificaDip()">✕</button>
    </div>
    <div class="pcard-body">
      <div class="perr" id="dm-err"></div>
      <div class="pfield" style="grid-column:1/-1">
        <label>IBAN <span style="color:var(--red)">*</span></label>
        <input type="text" id="dm-iban" placeholder="IT60X0542811101000000123456"
               maxlength="34" style="font-family:var(--mono)">
      </div>
      <div class="dip-form-grid" style="display:grid;grid-template-columns:1fr 1fr;gap:0 16px;margin-top:0">
        <div class="pfield">
          <label>Matricola <span style="color:var(--red)">*</span></label>
          <input type="text" id="dm-matr" maxlength="20">
        </div>
        <div class="pfield">
          <label>Cod. Prodotto</label>
          <select id="dm-cp" class="pselect">
            <option value="STIP">STIP — Stipendio SEPA</option>
            <option value="BONI">BONI — Bonifico SEPA</option>
          </select>
        </div>
        <div class="pfield" style="grid-column:1/-1">
          <label>Ragione Sociale <span style="color:var(--red)">*</span></label>
          <input type="text" id="dm-rs" maxlength="70">
        </div>
        <div class="pfield" style="grid-column:1/-1">
          <label>Ragione Sociale 2</label>
          <input type="text" id="dm-rs2" maxlength="70">
        </div>
        <div class="pfield">
          <label>Gruppo</label>
          <input type="text" id="dm-gr" maxlength="35">
        </div>
        <div class="pfield">
          <label>BIC / SWIFT</label>
          <input type="text" id="dm-bic" maxlength="11" style="font-family:var(--mono)">
        </div>
        <div class="pfield">
          <label>Tipo Anagrafica</label>
          <input type="text" id="dm-ta" maxlength="1" placeholder="E">
        </div>
        <div class="pfield">
          <label>Modalità Pagamento</label>
          <select id="dm-mp" class="pselect">
            <option value="0">0 — Standard</option>
            <option value="1">1 — Urgente</option>
          </select>
        </div>
        <div class="pfield" style="grid-column:1/-1">
          <label>Note</label>
          <textarea id="dm-note" maxlength="500" rows="2" class="ptextarea"></textarea>
        </div>
      </div>
    </div>
    <div class="pcard-foot">
      <button class="btn btn-ghost" onclick="chiudiModaleModificaDip()">Annulla</button>
      <button class="btn btn-primary" id="btn-dm-salva" onclick="salvaModaleModificaDip()">
        💾 Salva anagrafica
      </button>
    </div>
  </div>
</div>

<!-- Toast index -->
<div id="toast-idx"></div>

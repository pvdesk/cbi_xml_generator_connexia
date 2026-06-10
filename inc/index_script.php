<script>
/**
 * index_script.php — JavaScript del wizard SEPA CBI Generator
 * ─────────────────────────────────────────────────────────────
 * Gestisce la navigazione tra i 4 step del wizard, le chiamate AJAX
 * verso api.php e processa.php, la tabella importi manuale con
 * pre-compilazione dal DB, il modale di modifica dipendente,
 * la validazione degli importi e il riepilogo pre-generazione XML.
 */

// ── Token CSRF letto dal meta tag (usato su tutte le richieste POST) ─
const CSRF = document.querySelector('meta[name="csrf-token"]').content;

// ── Stato globale del wizard ───────────────────────────────────────────
// Oggetto singleton che contiene tutto lo stato tra gli step.
// Global wizard state — singleton object that holds state across all steps.
//
// Perché un oggetto globale e non variabili separate?
// → Rende esplicite le dipendenze tra step (chi legge cosa da dove).
// → Permette di ripristinare qualsiasi step senza perdere i dati degli altri.
// Why a global object and not separate variables?
// → Makes inter-step dependencies explicit (who reads what from where).
// → Allows restoring any step without losing data from others.
const S = {
  step:          1,         // Step corrente (1-4) / Current step (1-4)
  config:        {},        // Parametri aziendali di Step 1 / Company params from Step 1
                            // { cuc, nome, iban, abi, data, causale, descr, formato_xml }
  csvFile:       null,      // Oggetto File CSV (modalità 'csv') / CSV File object (csv mode)
  importiMode:   'manual',  // Modalità inserimento importi: 'manual' | 'csv'
                            // 'manual' = tabella a video, 'csv' = upload file
  rows:          [],        // Righe importi lette dalla tabella manuale
                            // Import rows read from manual table
                            // [{ matr, nome, iban, importo }, ...]
  nDipendentiDb: <?= $nDipendenti ?>,  // Conteggio dipendenti in DB (PHP echo al caricamento)
  nFornitoriDb:  <?= $nFornitori ?>,   // Conteggio fornitori in DB
  tipoDistinta:  'STIP',   // Tipo distinta corrente: 'STIP' | 'BONI'
  tuttiGruppi:   [],        // Elenco gruppi distinti dall'anagrafica (da api.php?action=gruppi)
  riusaData:     null,      // Dati precaricati da storico (♻️ Riusa): {tipo, matrs, causali}
};

// ══ Navigazione tra step ══════════════════════════════════════════

// Naviga direttamente a uno step specifico (usato dalla barra di navigazione)
function goStep(n) {
  S.step = n;
  renderSteps();
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

// Avanza di uno step rispetto a quello corrente (usato dai bottoni "Continua")
function avanzaStep() {
  S.step++;
  renderSteps();
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

// Aggiorna la barra di navigazione (active/done) e mostra il pannello dello step corrente
function renderSteps() {
  // Aggiorna lo stile dei bottoni nella barra di navigazione
  document.querySelectorAll('.snav-btn').forEach(el => {
    const n = parseInt(el.dataset.step);
    el.classList.remove('active', 'done');
    if (n === S.step)     el.classList.add('active');
    else if (n < S.step)  el.classList.add('done');
  });
  // Nasconde tutti i pannelli e mostra solo quello corrente
  document.querySelectorAll('.panel').forEach(el => el.classList.remove('active'));
  document.getElementById('step' + S.step).classList.add('active');

  // Quando si entra nello step Importi in modalità manuale, pre-popola la tabella dal DB
  // solo se l'utente non ha già inserito degli importi (es. ritorno dallo Step 4)
  if (S.step === 3 && S.importiMode === 'manual') {
    const dbCount = S.tipoDistinta === 'BONI' ? S.nFornitoriDb : S.nDipendentiDb;
    const hasData = Array.from(document.querySelectorAll('#importi-tbody .importo-inp'))
      .some(inp => inp.value.trim() !== '');
    if ((dbCount > 0 || S.riusaData) && !hasData) caricaDipendentiPerImporti();
  }
}

// ══ Step 1: Salva configurazione ══════════════════════════════════
// Legge i campi del form Step 1, valida i dati lato client e salva in S.config
function salvaConfig() {
  const cuc   = document.getElementById('cfg_cuc').value.trim();
  const nome  = document.getElementById('cfg_nome').value.trim();
  const iban  = document.getElementById('cfg_iban').value.replace(/\s/g,'').toUpperCase();
  const abi   = document.getElementById('cfg_abi').value.trim();
  const data  = document.getElementById('cfg_data').value;
  const caus  = document.getElementById('cfg_causale').value;
  const descr = document.getElementById('cfg_descr').value.trim();

  // Validazione client-side
  const errs = [];
  if (cuc.length < 4)              errs.push('CUC troppo corto (minimo 4 caratteri)');
  if (!nome)                       errs.push('Ragione sociale obbligatoria');
  if (!/^[A-Z]{2}[0-9]{2}[A-Z0-9]+$/.test(iban)) errs.push('IBAN non valido');
  if (!/^\d{5}$/.test(abi))        errs.push('ABI deve essere 5 cifre');
  if (!data)                       errs.push('Data esecuzione obbligatoria');

  if (errs.length) {
    alert('Correggere i seguenti errori:\n• ' + errs.join('\n• '));
    return;
  }

  const formato    = document.getElementById('cfg_formato').value;
  const indirizzo  = document.getElementById('cfg_indirizzo').value.trim();
  const localita   = document.getElementById('cfg_localita').value.trim();

  // Salva nello stato
  S.config = { cuc, nome, iban, abi, data, causale: caus, descr: descr || 'Stipendio', formato_xml: formato, indirizzo, localita };
  if (S.riusaData) goStep(3); else avanzaStep();
}

// ══ Tipo distinta: STIP (Stipendi) o BONI (Bonifici Fornitori) ═══════
// Chiamata dai bottoni .tipo-btn nello Step 1.
// Aggiorna S.tipoDistinta, mostra/nasconde le card e le colonne BONI.
function setTipoDistinta(tipo) {
  S.tipoDistinta = tipo;
  const isBoni = tipo === 'BONI';

  // Bottoni selettore tipo
  document.querySelectorAll('.tipo-btn').forEach(b => {
    b.classList.toggle('active', b.dataset.tipo === tipo);
  });

  // Auto-set causale coerente col tipo
  const causale = document.getElementById('cfg_causale');
  if (causale && causale.value === (isBoni ? 'SALA' : 'SUPP')) {
    causale.value = isBoni ? 'SUPP' : 'SALA';
  }

  // Card anagrafica Step 2
  document.getElementById('db-card-stip').style.display = isBoni ? 'none' : '';
  document.getElementById('db-card-boni').style.display = isBoni ? '' : 'none';

  // Titolo/desc Step 2
  document.getElementById('step2-title').textContent =
    isBoni ? 'Anagrafica Fornitori' : 'Anagrafica Dipendenti';

  // Bottone Step 2
  const n = isBoni ? S.nFornitoriDb : S.nDipendentiDb;
  const btnS2 = document.getElementById('btn-step2');
  if (btnS2) {
    btnS2.textContent = n > 0
      ? `Continua con ${n} ${isBoni ? 'fornitori' : 'dipendenti'} →`
      : 'Aggiorna e Continua →';
  }

  // Colonna CAUSALE in Step 3 (header + celle esistenti)
  document.querySelectorAll('.th-causale, .td-causale').forEach(el => {
    el.style.display = isBoni ? '' : 'none';
  });

  // Bottone + Aggiungi riga
  const btnAdd = document.getElementById('btn-add-row');
  if (btnAdd) btnAdd.textContent = isBoni ? '+ Aggiungi fornitore' : '+ Aggiungi riga';

  // Hint/desc Step 3
  const s3desc = document.getElementById('step3-desc');
  if (s3desc) s3desc.textContent = isBoni
    ? 'Inserisci manualmente o carica un CSV con le colonne: MATR · RAGIONE_SOCIALE · IMPORTO · CAUSALE'
    : 'Inserisci manualmente o carica un CSV con le colonne: MATR · RAGIONE_SOCIALE · IMPORTO';

  // Esempio CSV Step 3
  const fStip = document.getElementById('csv-format-stip');
  const fBoni = document.getElementById('csv-format-boni');
  if (fStip) fStip.style.display = isBoni ? 'none' : '';
  if (fBoni) fBoni.style.display = isBoni ? '' : 'none';

  // Label "Dipendenti/Fornitori da pagare" Step 4
  const sumLbl = document.getElementById('sum-n-label');
  if (sumLbl) sumLbl.textContent = isBoni ? 'Fornitori da pagare' : 'Dipendenti da pagare';

  // Colonna CAUSALE in Step 4
  document.querySelectorAll('.riep-th-causale, .riep-td-causale').forEach(el => {
    el.style.display = isBoni ? '' : 'none';
  });

  // Sezione gruppi: solo per STIP (nascosta per BONI)
  const gruppiSection = document.getElementById('gruppi-section');
  if (gruppiSection) gruppiSection.style.display = 'none';

  // Svuota tabella importi e righe salvate (cambio modalità richiede reinserimento)
  document.getElementById('importi-tbody').innerHTML = '';
  S.rows = [];
  S.tuttiGruppi = [];
}

// ══ Selezione gruppi e modalità XML (sezione visibile in Step 3) ═════
// Carica i gruppi distinti dal database e costruisce le checkbox di selezione.
// Chiamata al DOMContentLoaded e dopo aggiornamento anagrafica (validaDb).
async function caricaGruppiStep2() {
  try {
    const action = S.tipoDistinta === 'BONI' ? 'gruppi_fornitori' : 'gruppi';
    const r = await fetch('api.php?action=' + action, { credentials: 'same-origin' });
    const d = await r.json();
    S.tuttiGruppi = d.gruppi || [];
    const section = document.getElementById('gruppi-section');
    const grid    = document.getElementById('gruppi-grid');
    if (S.tuttiGruppi.length === 0) {
      section.style.display = 'none';
      return;
    }
    section.style.display = 'block';
    grid.innerHTML = '';

    // Checkbox "Tutti"
    const lblAll = document.createElement('label');
    lblAll.className = 'cb-gruppo-label checked';
    lblAll.id = 'cb-label-all';
    lblAll.innerHTML = '<input type="checkbox" id="cb-all" checked> Tutti i gruppi';
    lblAll.querySelector('input').addEventListener('change', function() {
      const checked = this.checked;
      document.querySelectorAll('.cb-gruppo').forEach(c => {
        c.checked = checked;
        c.closest('label').classList.toggle('checked', checked);
      });
      this.closest('label').classList.toggle('checked', checked);
      if (S.step === 3 && S.importiMode === 'manual') ricaricaSeVuota();
    });
    grid.appendChild(lblAll);

    S.tuttiGruppi.forEach(g => {
      const lbl = document.createElement('label');
      lbl.className = 'cb-gruppo-label checked';
      lbl.innerHTML = `<input type="checkbox" class="cb-gruppo" value="${escH(g)}" checked> ${escH(g)}`;
      lbl.querySelector('input').addEventListener('change', function() {
        this.closest('label').classList.toggle('checked', this.checked);
        const all = document.querySelectorAll('.cb-gruppo');
        const allChecked = Array.from(all).every(c => c.checked);
        const cbAll = document.getElementById('cb-all');
        if (cbAll) {
          cbAll.checked = allChecked;
          document.getElementById('cb-label-all').classList.toggle('checked', allChecked);
        }
        if (S.step === 3 && S.importiMode === 'manual') ricaricaSeVuota();
      });
      grid.appendChild(lbl);
    });
  } catch(e) {
    document.getElementById('gruppi-section').style.display = 'none';
  }
}

function getGruppiSelezionati() {
  const modalita = getModalitaXml();
  const all  = Array.from(document.querySelectorAll('.cb-gruppo'));
  const chk  = all.filter(c => c.checked);
  // Per modalità singolo: vuoto = nessun filtro (tutti)
  // Per modalità multiplo: invia sempre la lista esplicita
  if (modalita === 'singolo' && chk.length === all.length) return [];
  return chk.map(c => c.value);
}

// Legge il radio button "modalità XML": 'singolo' (un file) o 'multiplo' (ZIP per gruppo)
function getModalitaXml() {
  const r = document.querySelector('input[name="modalita-xml"]:checked');
  return r ? r.value : 'singolo';
}

// ══ Step 2: Verifica anagrafica nel DB ════════════════════════════
// Aggiorna il conteggio (dipendenti o fornitori), poi avanza allo Step 3
async function validaDb() {
  const btn    = document.getElementById('btn-step2');
  const isBoni = S.tipoDistinta === 'BONI';
  btn.disabled = true;
  btn.textContent = '⏳ Verifica anagrafica…';
  try {
    const action = isBoni ? 'conteggio_fornitori' : 'conteggio';
    const r = await fetch('api.php?action=' + action, { credentials: 'same-origin' });
    const d = await r.json();
    const n = d.totale || 0;
    if (isBoni) {
      S.nFornitoriDb = n;
      document.getElementById('db-count-boni').textContent = n;
    } else {
      S.nDipendentiDb = n;
      document.getElementById('db-count').textContent = n;
    }
    if (n === 0) {
      const entity = isBoni ? 'fornitore' : 'dipendente';
      alert(`Nessun ${entity} in anagrafica.\nVai nella pagina Anagrafica per aggiungere i dati prima di procedere.`);
      btn.disabled = false;
      btn.textContent = 'Aggiorna e Continua →';
      return;
    }
    const entity = isBoni ? 'fornitori' : 'dipendenti';
    btn.textContent = `Continua con ${n} ${entity} →`;
    await caricaGruppiStep2();
  } catch(e) {
    console.warn('Impossibile aggiornare conteggio DB:', e);
  }
  const n = isBoni ? S.nFornitoriDb : S.nDipendentiDb;
  if (n > 0) avanzaStep();
  btn.disabled = false;
}

// ══ Step 3: Gestione importi ═════════════════════════════════════
// Cambia tra la scheda "Inserimento manuale" e "Carica CSV".
// Al passaggio alla scheda manuale ri-popola la tabella dal DB.
function switchTab(t) {
  S.importiMode = t;
  document.querySelectorAll('.tab-btn').forEach((b, i) => {
    b.classList.toggle('active', (i===0 && t==='manual') || (i===1 && t==='csv'));
  });
  document.getElementById('tab-manual').style.display = t === 'manual' ? '' : 'none';
  document.getElementById('tab-csv').style.display    = t === 'csv'    ? '' : 'none';

  // Ricarica la tabella dal DB quando si passa alla scheda manuale (solo se vuota)
  if (t === 'manual') ricaricaSeVuota();
}

// Aggiunge una riga nella tabella importi manuale.
// fromDb=true → MATR, nome e IBAN readonly (pre-compilati dal DB), solo IMPORTO editabile
// causale → testo causale per BONI (editabile sempre)
function aggiungiRiga(matr='', nome='', importo='', fromDb=false, iban='', causale='') {
  const tbody  = document.getElementById('importi-tbody');
  const tr     = document.createElement('tr');
  const roCls  = fromDb ? ' from-db' : '';
  const roAttr = fromDb ? ' readonly' : '';
  if (fromDb) tr.dataset.iban = iban;
  const editBtn = fromDb
    ? `<button class="btn-edit-dip" onclick="apriModaleModificaDip(this.closest('tr'))" title="Modifica anagrafica">✏️</button>`
    : '';
  const causaleVis = S.tipoDistinta === 'BONI' ? '' : 'display:none;';
  const nomePh = S.tipoDistinta === 'BONI' ? 'FORNITORE SRL' : 'ROSSI MARIO';
  tr.innerHTML = `
    <td style="text-align:center">${editBtn}</td>
    <td><input type="text" class="matr-inp${roCls}" value="${escH(matr)}" placeholder="1"
         style="width:60px"${roAttr}></td>
    <td><input type="text" class="nome-inp${roCls}" value="${escH(nome)}" placeholder="${nomePh}"${roAttr}></td>
    <td><input type="text" class="iban-inp${roCls}" value="${escH(iban)}" placeholder="IT…"
         ${roAttr} style="font-family:var(--mono);font-size:11px;width:100%"></td>
    <td><input type="text" class="importo-inp" value="${escH(importo)}" placeholder="0.00"
         style="text-align:right"></td>
    <td class="td-causale" style="${causaleVis}"><input type="text" class="causale-inp"
         value="${escH(causale)}" placeholder="Fattura n. …" maxlength="140"
         style="width:100%;min-width:160px"></td>
    <td><button class="btn-del" onclick="this.closest('tr').remove()" title="Rimuovi">✕</button></td>
  `;
  tr.addEventListener('focusin',  () => tr.classList.add('row-active'));
  tr.addEventListener('focusout', () => {
    setTimeout(() => { if (!tr.contains(document.activeElement)) tr.classList.remove('row-active'); }, 0);
  });
  tbody.appendChild(tr);
}

// Ricarica la tabella dal DB solo se non ci sono importi già inseriti.
// Se ci sono dati, il filtro gruppo verrà applicato alla generazione XML.
function ricaricaSeVuota() {
  const hasData = Array.from(document.querySelectorAll('#importi-tbody .importo-inp'))
    .some(inp => inp.value.trim() !== '');
  if (!hasData) {
    caricaDipendentiPerImporti();
  }
}

// Carica dal DB i dipendenti dei gruppi selezionati e popola la tabella importi.
// Se sono presenti più gruppi, inserisce righe separatore prima di ogni gruppo.
// Se nessun dipendente viene trovato, crea 3 righe vuote come fallback manuale.
async function caricaDipendentiPerImporti() {
  const tbody  = document.getElementById('importi-tbody');
  const gruppi = getGruppiSelezionati();

  const ncols = S.tipoDistinta === 'BONI' ? 7 : 6;
  tbody.innerHTML =
    `<tr><td colspan="${ncols}" style="text-align:center;padding:16px;` +
    'color:var(--muted)">⏳ Caricamento…</td></tr>';

  try {
    const action = S.tipoDistinta === 'BONI' ? 'fornitori_importi' : 'dipendenti_importi';
    const qs  = gruppi.length
      ? '&gruppi=' + encodeURIComponent(JSON.stringify(gruppi))
      : '';
    const r   = await fetch('api.php?action=' + action + qs,
                            { credentials: 'same-origin' });
    const d   = await r.json();
    let dips = d.dipendenti || [];

    // Filtra e ordina secondo la distinta precaricata da storico (♻️ Riusa)
    let causaliRiusa = {};
    let isRiusa = false;
    if (S.riusaData && S.riusaData.matrs && S.riusaData.matrs.length > 0) {
      isRiusa      = true;
      causaliRiusa = S.riusaData.causali || {};
      const matrsOrder = S.riusaData.matrs;
      dips = matrsOrder.map(m => dips.find(row => row.matr === m)).filter(Boolean);
      S.riusaData = null;
    }

    tbody.innerHTML = '';

    if (dips.length === 0) {
      for (let i = 0; i < 3; i++) aggiungiRiga();
      return;
    }

    let gruppoCorrente = null;
    const multiGruppo  = !isRiusa && new Set(dips.map(d => d.gruppo)).size > 1;

    dips.forEach(dip => {
      if (multiGruppo && dip.gruppo !== gruppoCorrente) {
        gruppoCorrente = dip.gruppo;
        const sep = document.createElement('tr');
        sep.className = 'tbl-group-sep';
        sep.innerHTML = `<td colspan="${ncols}">📁 ${escH(dip.gruppo || '—')}</td>`;
        tbody.appendChild(sep);
      }
      aggiungiRiga(dip.matr, dip.ragione_sociale, '', true, dip.iban, causaliRiusa[dip.matr] || '');
    });

    const primoImporto = tbody.querySelector('.importo-inp');
    if (primoImporto) primoImporto.focus();

  } catch(e) {
    tbody.innerHTML = '';
    for (let i = 0; i < 3; i++) aggiungiRiga();
  }
}

// Legge e raccoglie le righe valide dalla tabella importi manuale.
// Salta le righe separatore gruppo (.tbl-group-sep) e le righe con MATR vuota.
// Restituisce array di oggetti { matr, nome, iban, importo, causale }.
function leggiRigheTabella() {
  const rows = [];
  document.querySelectorAll('#importi-tbody tr').forEach(tr => {
    if (tr.classList.contains('tbl-group-sep')) return;
    const matr    = (tr.querySelector('.matr-inp')?.value    || '').trim();
    const nome    = (tr.querySelector('.nome-inp')?.value    || '').trim();
    const iban    = (tr.querySelector('.iban-inp')?.value    || '').trim();
    const importo = parseFloat((tr.querySelector('.importo-inp')?.value || '').replace(',', '.'));
    const causale = (tr.querySelector('.causale-inp')?.value || '').trim();
    if (matr && !isNaN(importo) && importo > 0) {
      rows.push({ matr, nome, iban, importo, causale });
    }
  });
  return rows;
}

// Valida gli importi prima di avanzare allo Step 4.
// Modalità manuale: evidenzia in rosso (.importo-err) ogni riga con MATR ma senza importo > 0.
// Se ci sono errori, mostra il toast e blocca la navigazione.
// Modalità CSV: verifica solo che un file sia stato selezionato.
function validaImporti() {
  // Verifica che i parametri aziendali (Step 1) siano stati salvati
  if (!S.config.nome || !S.config.cuc || !S.config.iban) {
    alert('Completare prima i Parametri Aziendali nello Step 1 (CUC, Ragione Sociale, IBAN).');
    goStep(1);
    return;
  }

  if (S.importiMode === 'manual') {
    // Scorre ogni riga e controlla che l'importo sia un numero positivo
    let errCount = 0;
    const isBoni = S.tipoDistinta === 'BONI';
    document.querySelectorAll('#importi-tbody tr').forEach(tr => {
      if (tr.classList.contains('tbl-group-sep')) return;
      const matrInp    = tr.querySelector('.matr-inp');
      const nomeInp    = tr.querySelector('.nome-inp');
      const ibanInp    = tr.querySelector('.iban-inp');
      const importoInp = tr.querySelector('.importo-inp');
      const causaleInp = tr.querySelector('.causale-inp');
      if (!matrInp || !importoInp) return;
      if (!matrInp.value.trim()) return; // riga vuota: ignorata

      // Reset styles
      importoInp.classList.remove('importo-err');
      if (nomeInp) nomeInp.classList.remove('importo-err');
      if (ibanInp) ibanInp.classList.remove('importo-err');
      if (causaleInp) causaleInp.classList.remove('importo-err');

      const v = parseFloat((importoInp.value || '').replace(',', '.'));
      if (isNaN(v) || v <= 0) {
        importoInp.classList.add('importo-err');
        errCount++;
      }

      // Se è una riga inserita manualmente (non precaricata dal DB)
      const isFromDb = matrInp.classList.contains('from-db');
      if (!isFromDb) {
        const nomeVal = (nomeInp?.value || '').trim();
        const ibanVal = (ibanInp?.value || '').replace(/\s/g,'').toUpperCase();
        
        if (!nomeVal) {
          nomeInp.classList.add('importo-err');
          errCount++;
        }
        if (!/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/.test(ibanVal)) {
          ibanInp.classList.add('importo-err');
          errCount++;
        }
      }
    });

    if (errCount > 0) {
      toastIdx(`❌ Rilevati campi mancanti o non validi — completare prima di procedere.`, true);
      const first = document.querySelector('#importi-tbody .importo-err');
      if (first) first.closest('tr').scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }

    S.rows = leggiRigheTabella();
    if (S.rows.length === 0) {
      const entity = isBoni ? 'fornitore' : 'dipendente';
      alert(`Inserisci almeno un ${entity} con importo valido.`);
      return;
    }
  } else {
    if (!S.csvFile) {
      alert('Seleziona il file CSV degli importi.');
      return;
    }
    S.rows = [];
  }
  aggiornaRiepilogo();
  avanzaStep();
}

// Popola tutti i campi del riepilogo in Step 4:
// — box parametri aziendali (sum-nome, sum-cuc, ecc.)
// — tabella dettaglio importi con riga totale (riep-tbody, riep-tfoot)
// — riga gruppi/modalità XML se presenti gruppi in anagrafica
function aggiornaRiepilogo() {
  const isBoni = S.tipoDistinta === 'BONI';

  document.getElementById('sum-nome').textContent    = S.config.nome || '—';
  document.getElementById('sum-cuc').textContent     = S.config.cuc  || '—';
  document.getElementById('sum-iban').textContent    = S.config.iban || '—';
  document.getElementById('sum-data').textContent    = S.config.data || '—';
  document.getElementById('sum-causale').textContent =
    S.config.causale === 'SALA' ? 'SALA — Stipendi' : 'SUPP — Bonifici';
  const _sumDescr = document.getElementById('sum-descr');
  if (_sumDescr) _sumDescr.textContent = S.config.descr || '—';
  document.getElementById('sum-n-label').textContent =
    isBoni ? 'Fornitori da pagare' : 'Dipendenti da pagare';

  if (S.importiMode === 'manual') {
    const tot = S.rows.reduce((s, r) => s + r.importo, 0);
    document.getElementById('sum-n').textContent   = S.rows.length;
    document.getElementById('sum-tot').textContent = formatEur(tot);
  } else {
    document.getElementById('sum-n').textContent   = '(da CSV)';
    document.getElementById('sum-tot').textContent = '(da CSV)';
  }

  // Mostra gruppi/modalità solo se ci sono gruppi in anagrafica
  if (S.tuttiGruppi.length > 0) {
    const gruppi   = getGruppiSelezionati();
    const modalita = getModalitaXml();
    document.getElementById('sum-gruppi-row').style.display   = '';
    document.getElementById('sum-modalita-row').style.display = '';
    document.getElementById('sum-gruppi').textContent =
      gruppi.length === 0 ? 'Tutti (' + S.tuttiGruppi.length + ')' : gruppi.join(', ');
    document.getElementById('sum-modalita').textContent =
      modalita === 'multiplo' ? 'Un XML per gruppo (archivio ZIP)' : 'XML unico';
  }

  // Colonna CAUSALE nella tabella riepilogo
  document.querySelectorAll('.riep-th-causale, .riep-td-causale').forEach(el => {
    el.style.display = isBoni ? '' : 'none';
  });

  // Popola tabella riepilogo dettaglio importi
  const riepTbody = document.getElementById('riep-tbody');
  const riepTfoot = document.getElementById('riep-tfoot');
  riepTbody.innerHTML = '';
  riepTfoot.innerHTML = '';

  if (S.importiMode === 'manual' && S.rows.length > 0) {
    S.rows.forEach(r => {
      const tr = document.createElement('tr');
      const causaleCell = isBoni
        ? `<td class="riep-td-causale" style="font-size:12px">${escH(r.causale || '')}</td>`
        : '';
      tr.innerHTML =
        `<td style="font-family:var(--mono)">${escH(r.matr)}</td>` +
        `<td>${escH(r.nome)}</td>` +
        `<td style="font-family:var(--mono);font-size:11px">${escH(r.iban || '—')}</td>` +
        `<td style="text-align:right;font-weight:600">${formatEur(r.importo)}</td>` +
        causaleCell;
      riepTbody.appendChild(tr);
    });
    const tot = S.rows.reduce((s, r) => s + r.importo, 0);
    riepTfoot.innerHTML =
      `<tr class="riep-total">` +
      `<td colspan="3">TOTALE — ${S.rows.length} pagament${S.rows.length === 1 ? 'o' : 'i'}</td>` +
      `<td style="text-align:right">${formatEur(tot)} €</td>` +
      (isBoni ? '<td class="riep-td-causale"></td>' : '') +
      `</tr>`;
  } else {
    const colspan = isBoni ? 5 : 4;
    riepTbody.innerHTML =
      `<tr><td colspan="${colspan}" style="text-align:center;color:var(--muted);padding:16px">` +
      'I dati verranno letti dal file CSV durante la generazione.</td></tr>';
  }
}

// ══ Step 4: Riepilogo → avvia generazione ════════════════════════

// Nasconde la sezione riepilogo e avvia immediatamente la generazione XML.
// Chiamato dal bottone "Prosegui alla Creazione XML →".
function avviaGenerazione() {
  document.getElementById('riep-importi-section').style.display = 'none';
  document.getElementById('btn-row-riep').style.display         = 'none';
  generaXml();
}

// Ripristina la visualizzazione del riepilogo dopo un errore di generazione,
// consentendo all'utente di tornare indietro senza perdere i dati inseriti.
function tornaARiepilogo() {
  document.getElementById('result-area').style.display          = 'none';
  document.getElementById('genera-row').style.display           = 'none';
  document.getElementById('riep-importi-section').style.display = '';
  document.getElementById('btn-row-riep').style.display         = '';
  document.getElementById('btn-genera').disabled                = false;
}

// Genera e scarica un file CSV (apribile in Excel) con il riepilogo degli importi.
// Il BOM UTF-8 (﻿) in testa garantisce la corretta visualizzazione in Excel su Windows.
function scaricaRiepilogoExcel() {
  const bom    = '﻿'; // BOM UTF-8 per compatibilità Excel
  const isBoni = S.tipoDistinta === 'BONI';
  let csv = isBoni
    ? 'MATR,RAGIONE SOCIALE,IBAN,IMPORTO,CAUSALE\n'
    : 'MATR,RAGIONE SOCIALE,IBAN,IMPORTO\n';
  S.rows.forEach(r => {
    const nome = '"' + (r.nome || '').replace(/"/g, '""') + '"';
    if (isBoni) {
      const caus = '"' + (r.causale || '').replace(/"/g, '""') + '"';
      csv += `${r.matr},${nome},${r.iban || ''},${r.importo.toFixed(2)},${caus}\n`;
    } else {
      csv += `${r.matr},${nome},${r.iban || ''},${r.importo.toFixed(2)}\n`;
    }
  });
  if (S.rows.length > 0) {
    const tot = S.rows.reduce((s, r) => s + r.importo, 0);
    csv += `TOTALE,,,${tot.toFixed(2)}${isBoni ? ',' : ''}\n`;
  }
  const a = document.createElement('a');
  a.href     = 'data:text/csv;charset=utf-8,' + encodeURIComponent(bom + csv);
  a.download = 'riepilogo_importi_' + (S.config.data || 'export') + '.csv';
  a.click();
}

// ══ Step 4: Genera XML ════════════════════════════════════════════
// Invia la richiesta POST a processa.php con configurazione, CSV e selezione gruppi.
// Gestisce sia la modalità XML singolo che ZIP multi-gruppo.
// Gli header di risposta X-NbOfTxs, X-CtrlSum, X-FileName sono letti per il riepilogo.
function generaXml() {
  const btn = document.getElementById('btn-genera');
  btn.disabled = true;
  document.getElementById('progress-wrap').classList.add('show');
  document.getElementById('result-area').style.display = 'none';
  animaProgress();

  const gruppi   = getGruppiSelezionati();
  const modalita = getModalitaXml();

  const isBoni = S.tipoDistinta === 'BONI';

  const fd = new FormData();
  fd.append('config',     JSON.stringify(S.config));
  fd.append('csrf_token', CSRF);
  fd.append('gruppi',     JSON.stringify(gruppi));
  fd.append('modalita',   modalita);
  fd.append('tipo',       S.tipoDistinta);

  if (S.importiMode === 'csv' && S.csvFile) {
    fd.append('csv', S.csvFile);
  } else {
    let csvText = isBoni ? 'MATR,RAGIONE_SOCIALE,IBAN,IMPORTO,CAUSALE\n' : 'MATR,RAGIONE_SOCIALE,IBAN,IMPORTO\n';
    S.rows.forEach(r => {
      const nome = '"' + (r.nome || '').replace(/"/g, '""') + '"';
      const iban = r.iban || '';
      if (isBoni) {
        const caus = '"' + (r.causale || '').replace(/"/g, '""') + '"';
        csvText += `${r.matr},${nome},${iban},${r.importo.toFixed(2)},${caus}\n`;
      } else {
        csvText += `${r.matr},${nome},${iban},${r.importo.toFixed(2)}\n`;
      }
    });
    fd.append('csv', new Blob([csvText], { type: 'text/csv' }), 'importi.csv');
  }

  fetch('processa.php', { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(res => {
      if (!res.ok) return res.text().then(t => { throw new Error(t); });
      const nTx = res.headers.get('X-NbOfTxs') || '—';
      const tot = res.headers.get('X-CtrlSum')  || '—';
      const fn  = res.headers.get('X-FileName') || 'stipendi_sepa.xml';
      const ct  = res.headers.get('Content-Type') || '';
      return res.blob().then(blob => ({ blob, nTx, tot, fn, isZip: ct.includes('zip') }));
    })
    .then(({ blob, nTx, tot, fn, isZip }) => {
      document.getElementById('progress-wrap').classList.remove('show');
      mostraSuccesso(blob, fn, nTx, tot, isZip);
    })
    .catch(err => {
      document.getElementById('progress-wrap').classList.remove('show');
      mostraErrore(err.message);
      btn.disabled = false;
    });
}

// Animazione barra di progresso durante la generazione
function animaProgress() {
  const fill  = document.getElementById('progress-fill');
  const label = document.getElementById('progress-label');
  const passi = [
    [20, 'Lettura anagrafica dal database…'],
    [45, 'Elaborazione importi CSV…'],
    [70, 'Costruzione struttura XML…'],
    [90, 'Validazione SEPA CBI 00.04.01…'],
  ];
  let i = 0;
  const timer = setInterval(() => {
    if (i < passi.length) {
      fill.style.width  = passi[i][0] + '%';
      label.textContent = passi[i][1];
      i++;
    } else {
      clearInterval(timer);
    }
  }, 550);
}

// Mostra il box di successo con il link per scaricare il file XML o ZIP generato.
// isZip=true quando processa.php ha restituito un archivio ZIP multi-gruppo.
function mostraSuccesso(blob, fn, nTx, tot, isZip = false) {
  const url  = URL.createObjectURL(blob);
  const area = document.getElementById('result-area');
  const titoloBtn = isZip ? '⬇ Scarica archivio ZIP' : '⬇ Scarica XML SEPA';
  const notaFile  = isZip
    ? 'L\'archivio ZIP contiene un file XML per ciascun gruppo selezionato.'
    : 'Il file è pronto per essere caricato sul portale CBI della tua banca → Disposizioni → Import XML';
  area.innerHTML = `
    <div class="result-box">
      <span class="result-icon">✅</span>
      <h3>${isZip ? 'Archivio ZIP generato con successo' : 'File XML generato con successo'}</h3>
      <p>${notaFile}</p>
      <div class="result-stats">
        <div class="stat-pill">
          <div class="v">${escH(nTx)}</div>
          <div class="l">Transazioni${isZip ? ' totali' : ''}</div>
        </div>
        <div class="stat-pill">
          <div class="v">${escH(tot)} €</div>
          <div class="l">Totale</div>
        </div>
        <div class="stat-pill">
          <div class="v" style="font-size:12px">${escH(fn)}</div>
          <div class="l">Nome file</div>
        </div>
      </div>
      <a href="${url}" download="${escH(fn)}">
        <button class="btn btn-success" style="font-size:14px;padding:13px 30px">
          ${titoloBtn}
        </button>
      </a>
      <div style="margin-top:16px; display:flex; gap:12px; justify-content:center;">
        <button class="btn btn-ghost" onclick="modificaImportiCorrenti()">
          ✏️ Modifica importi
        </button>
        <button class="btn btn-ghost" onclick="nuovaDistinta()">
          + Nuova distinta
        </button>
      </div>
    </div>`;
  area.style.display = 'block';
  document.getElementById('genera-row').style.display = 'none';
}

// Mostra il messaggio di errore di generazione e rende visibile il bottone "Torna al riepilogo"
function mostraErrore(msg) {
  const area = document.getElementById('result-area');
  area.innerHTML = `
    <div class="alert alert-err" style="margin-top:14px">
      ❌ <div>
        <strong>Errore durante la generazione</strong><br>
        <span style="font-family:var(--mono);font-size:12px">${escH(msg)}</span>
      </div>
    </div>`;
  area.style.display = 'block';
  document.getElementById('genera-row').style.display = '';
}

// Nasconde l'area di successo/errore e torna allo Step 3 per consentire modifiche agli importi inseriti.
function modificaImportiCorrenti() {
  document.getElementById('result-area').style.display          = 'none';
  document.getElementById('genera-row').style.display           = 'none';
  document.getElementById('riep-importi-section').style.display = '';
  document.getElementById('btn-row-riep').style.display         = '';
  document.getElementById('btn-genera').disabled                = false;
  goStep(3);
}

// Azzera lo stato per iniziare una nuova distinta: torna allo Step 2,
// svuota la tabella importi e ripristina la visibilità della sezione riepilogo.
function nuovaDistinta() {
  S.step    = 2;
  S.csvFile = null;
  S.rows    = [];
  document.getElementById('result-area').style.display          = 'none';
  document.getElementById('genera-row').style.display           = 'none';
  document.getElementById('riep-importi-section').style.display = '';
  document.getElementById('btn-row-riep').style.display         = '';
  document.getElementById('btn-genera').disabled                = false;
  document.getElementById('csv-drop').classList.remove('has-file');
  document.getElementById('csv-icon').textContent               = '📄';
  document.getElementById('csv-fname').textContent              = '';
  document.getElementById('importi-tbody').innerHTML            = '';
  renderSteps();
}

// ── Gestione file CSV ─────────────────────────────────────────────
// Gestisce la selezione del file via <input type="file"> o drag & drop.
// CSV file handling — selection via file input or drag & drop.
// Aggiorna S.csvFile (riferimento all'oggetto File) e l'aspetto visivo della dropzone.
// Updates S.csvFile (reference to the File object) and the dropzone visual state.
function fileSelezionato(input, tipo) {
  if (!input.files[0]) return;
  const f = input.files[0];
  if (tipo === 'csv') {
    S.csvFile = f;
    document.getElementById('csv-drop').classList.add('has-file');
    document.getElementById('csv-icon').textContent = '✅';
    document.getElementById('csv-fname').textContent =
      f.name + ' (' + (f.size / 1024).toFixed(0) + ' KB)';
  }
}

// Drag & drop per il CSV
const csvDrop = document.getElementById('csv-drop');
if (csvDrop) {
  csvDrop.addEventListener('dragover', e => {
    e.preventDefault();
    csvDrop.classList.add('dragover');
  });
  csvDrop.addEventListener('dragleave', () => {
    csvDrop.classList.remove('dragover');
  });
  csvDrop.addEventListener('drop', e => {
    e.preventDefault();
    csvDrop.classList.remove('dragover');
    const f = e.dataTransfer.files[0];
    if (!f) return;
    const dt = new DataTransfer();
    dt.items.add(f);
    const inp = document.getElementById('csv-input');
    inp.files = dt.files;
    fileSelezionato(inp, 'csv');
  });
}

// Rimuove evidenziazione errore non appena si inizia a digitare nell'importo
document.getElementById('importi-tbody').addEventListener('input', e => {
  if (e.target.classList.contains('importo-inp')) {
    e.target.classList.remove('importo-err');
  }
});

// Enter / ArrowDown → riga successiva · ArrowUp → riga precedente (campo IMPORTO)
document.getElementById('importi-tbody').addEventListener('keydown', e => {
  if (!e.target.classList.contains('importo-inp')) return;
  if (!['Enter', 'ArrowDown', 'ArrowUp'].includes(e.key)) return;
  e.preventDefault();
  const inputs = Array.from(document.querySelectorAll('#importi-tbody .importo-inp'));
  const idx    = inputs.indexOf(e.target);
  const next   = e.key === 'ArrowUp' ? inputs[idx - 1] : inputs[idx + 1];
  if (next) { next.focus(); next.select(); }
});

// ── Utility ───────────────────────────────────────────────────────

// Escape HTML: converte &, <, >, " per uso sicuro in innerHTML e attributi HTML.
// HTML escape: converts &, <, >, " for safe use in innerHTML and HTML attributes.
// IMPORTANTE: usare sempre escH() prima di inserire dati utente in innerHTML
// IMPORTANT: always use escH() before inserting user data into innerHTML
function escH(s) {
  return String(s)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;')
    .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}
// Formatta un numero come valuta italiana (es. 1.234,56)
function formatEur(n) {
  return new Intl.NumberFormat('it-IT', {
    minimumFractionDigits: 2, maximumFractionDigits: 2
  }).format(n);
}

// ══ Gestione Profili Aziendali ════════════════════════════════════
// I profili permettono di salvare più configurazioni aziendali (CUC, IBAN, ABI)
// per pagamenti su conti diversi o per conto di aziende diverse.
let profiliList    = [];   // Array dei profili caricati dal DB
let profiloAttivoId = null; // ID del profilo attualmente selezionato

// Carica la lista dei profili e popola il select di Step 1.
// Se esiste un profilo predefinito, lo seleziona automaticamente.
async function caricaProfili() {
  try {
    const r = await fetch('api.php?action=lista_profili', { credentials: 'same-origin' });
    const d = await r.json();
    profiliList = d.profili || [];

    const sel = document.getElementById('profilo-sel');
    while (sel.options.length > 1) sel.remove(1);

    profiliList.forEach(p => {
      const opt = document.createElement('option');
      opt.value = p.id;
      opt.textContent = (p.predefinito == 1 ? '⭐ ' : '') + p.nome;
      sel.appendChild(opt);
    });

    // Auto-seleziona il predefinito (se esiste e nessun profilo è già attivo)
    if (!profiloAttivoId) {
      const pred = profiliList.find(p => p.predefinito == 1);
      if (pred) {
        sel.value = pred.id;
        selezionaProfilo();
      }
    } else {
      // Ri-seleziona quello attivo dopo un aggiornamento della lista
      sel.value = profiloAttivoId;
      document.getElementById('btn-del-profilo').style.display =
        profiliList.some(p => p.id == profiloAttivoId) ? '' : 'none';
    }
  } catch(e) { /* nessun profilo disponibile — form vuoto */ }
}

// Popola i campi del form Step 1 con i dati del profilo selezionato nel select
function selezionaProfilo() {
  const id = document.getElementById('profilo-sel').value;
  profiloAttivoId = id ? parseInt(id) : null;
  const p = profiliList.find(pr => pr.id == id) || null;

  document.getElementById('btn-del-profilo').style.display = p ? '' : 'none';
  if (!p) return;

  document.getElementById('cfg_cuc').value       = p.cuc             || '';
  document.getElementById('cfg_nome').value      = p.ragione_sociale || '';
  document.getElementById('cfg_iban').value      = p.iban_az         || '';
  document.getElementById('cfg_abi').value       = p.abi             || '02008';
  document.getElementById('cfg_causale').value   = p.causale         || 'SALA';
  document.getElementById('cfg_descr').value     = p.descr           || 'Stipendio';
  document.getElementById('cfg_formato').value   = p.formato_xml     || '00.04.01';
  document.getElementById('cfg_indirizzo').value = p.indirizzo       || '';
  document.getElementById('cfg_localita').value  = p.localita        || '';
  sincronizzaSelectBanca(p.abi || '02008');
}

// Quando si sceglie la banca dal dropdown → compila ABI
function setBancaAbi(abi) {
  if (abi) document.getElementById('cfg_abi').value = abi;
}

// Quando si scrive l'ABI a mano → sincronizza il dropdown banca (o resetta se non trovata)
function sincronizzaSelectBanca(abi) {
  const sel = document.getElementById('cfg_banca');
  let trovata = false;
  for (const opt of sel.options) {
    if (opt.value === abi) { sel.value = abi; trovata = true; break; }
  }
  if (!trovata) sel.value = '';
}

function openSalvaProfiloModal() {
  const p = profiliList.find(pr => pr.id == profiloAttivoId) || null;
  document.getElementById('sp-id').value           = p ? p.id : '';
  document.getElementById('sp-nome').value          = p ? p.nome : '';
  document.getElementById('sp-predefinito').checked = p ? p.predefinito == 1 : false;
  document.getElementById('sp-title').textContent  =
    p ? 'Aggiorna profilo' : 'Salva nuovo profilo';
  document.getElementById('sp-err').style.display  = 'none';
  document.getElementById('sp-err').textContent    = '';
  document.getElementById('povl-profilo').classList.add('open');
  setTimeout(() => document.getElementById('sp-nome').focus(), 60);
}

function chiudiProfiloModal() {
  document.getElementById('povl-profilo').classList.remove('open');
}

async function salvaProfiloModal() {
  const btn  = document.getElementById('btn-sp-salva');
  const nome = document.getElementById('sp-nome').value.trim();

  if (!nome) {
    const err = document.getElementById('sp-err');
    err.textContent = '❌ Il nome del profilo è obbligatorio.';
    err.style.display = 'block';
    document.getElementById('sp-nome').focus();
    return;
  }

  btn.disabled = true;
  btn.innerHTML = '<span class="spn"></span> Salvataggio…';

  const fd = new FormData();
  fd.append('action',          'salva_profilo');
  fd.append('csrf_token',      CSRF);
  fd.append('id',              document.getElementById('sp-id').value);
  fd.append('nome',            nome);
  fd.append('predefinito',     document.getElementById('sp-predefinito').checked ? '1' : '0');
  fd.append('cuc',             document.getElementById('cfg_cuc').value.trim());
  fd.append('ragione_sociale', document.getElementById('cfg_nome').value.trim());
  fd.append('iban_az',         document.getElementById('cfg_iban').value.replace(/\s/g,'').toUpperCase());
  fd.append('abi',             document.getElementById('cfg_abi').value.trim());
  fd.append('causale',         document.getElementById('cfg_causale').value);
  fd.append('descr',           document.getElementById('cfg_descr').value.trim());
  fd.append('formato_xml',     document.getElementById('cfg_formato').value);
  fd.append('indirizzo',       document.getElementById('cfg_indirizzo').value.trim());
  fd.append('localita',        document.getElementById('cfg_localita').value.trim());

  try {
    const res = await fetch('api.php', {
      method: 'POST', body: fd, credentials: 'same-origin'
    }).then(r => r.json());

    if (!res.ok) {
      const err = document.getElementById('sp-err');
      err.textContent = '❌ ' + res.error;
      err.style.display = 'block';
    } else {
      chiudiProfiloModal();
      profiloAttivoId = res.id;
      await caricaProfili();
      document.getElementById('profilo-sel').value = res.id;
      toastIdx('✅ ' + res.messaggio);
    }
  } catch(e) {
    const err = document.getElementById('sp-err');
    err.textContent = '❌ Errore di rete.';
    err.style.display = 'block';
  }

  btn.disabled = false;
  btn.innerHTML = '💾 Salva';
}

async function eliminaProfiloCorrente() {
  const p = profiliList.find(pr => pr.id == profiloAttivoId);
  if (!p) return;
  if (!confirm(`Eliminare il profilo "${p.nome}"?\nL'operazione è irreversibile.`)) return;

  const fd = new FormData();
  fd.append('action',     'elimina_profilo');
  fd.append('csrf_token', CSRF);
  fd.append('id',         p.id);

  try {
    const res = await fetch('api.php', {
      method: 'POST', body: fd, credentials: 'same-origin'
    }).then(r => r.json());

    if (res.ok) {
      profiloAttivoId = null;
      document.getElementById('profilo-sel').value = '';
      document.getElementById('btn-del-profilo').style.display = 'none';
      await caricaProfili();
      toastIdx('🗑 ' + res.messaggio);
    } else {
      alert('Errore: ' + res.error);
    }
  } catch(e) { alert('Errore di rete.'); }
}

// Chiudi i modali cliccando fuori o con Escape
document.getElementById('povl-profilo').addEventListener('click', function(e) {
  if (e.target === this) chiudiProfiloModal();
});
document.getElementById('povl-dip').addEventListener('click', function(e) {
  if (e.target === this) chiudiModaleModificaDip();
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') { chiudiProfiloModal(); chiudiModaleModificaDip(); }
});

// ══ Modifica dipendente (da scheda Importi) ═══════════════════════
// Variabili modulo per il modal di modifica: tengono traccia della riga TR
// attiva nella tabella importi e dell'IBAN originale del dipendente.
// Module-level vars for the edit modal: track the active TR row in the
// amounts table and the original employee IBAN.
//
// _dipModalRow:     riferimento al TR che ha aperto il modal → aggiornato dopo il salvataggio
//                   reference to the TR that opened the modal → updated after save
// _dipModalOldIban: IBAN prima della modifica → inviato come 'old_iban' all'API
//                   IBAN before edit → sent as 'old_iban' to the API
let _dipModalRow     = null;
let _dipModalOldIban = '';

async function apriModaleModificaDip(tr) {
  _dipModalRow     = tr;
  _dipModalOldIban = tr.dataset.iban || '';

  const err = document.getElementById('dm-err');
  err.style.display = 'none';
  err.textContent   = '';
  // Svuota i campi mentre carica
  ['dm-iban','dm-matr','dm-rs','dm-rs2','dm-gr','dm-bic','dm-ta','dm-note']
    .forEach(id => { document.getElementById(id).value = ''; });
  document.getElementById('dm-cp').value = 'STIP';
  document.getElementById('dm-mp').value = '0';
  document.getElementById('povl-dip').classList.add('open');

  try {
    const isBoni  = S.tipoDistinta === 'BONI';
    const action  = isBoni ? 'singolo_fornitore' : 'singolo';
    const r = await fetch(
      'api.php?action=' + action + '&iban=' + encodeURIComponent(_dipModalOldIban),
      { credentials: 'same-origin' }
    );
    const d = await r.json();
    if (!d.ok) throw new Error(d.error || 'Voce non trovata');
    const p = d.dipendente;

    document.getElementById('dm-iban').value = p.iban              || '';
    document.getElementById('dm-matr').value = p.matr              || '';
    document.getElementById('dm-rs').value   = p.ragione_sociale   || '';
    document.getElementById('dm-rs2').value  = p.ragione_sociale_2 || '';
    document.getElementById('dm-cp').value   = p.cod_prodotto      || (isBoni ? 'BONI' : 'STIP');
    document.getElementById('dm-ta').value   = p.tipo_anag         || 'E';
    document.getElementById('dm-gr').value   = p.gruppo            || '';
    document.getElementById('dm-bic').value  = p.bic               || '';
    document.getElementById('dm-mp').value   = p.mod_pagamento     || '0';
    document.getElementById('dm-note').value = p.note              || '';

    setTimeout(() => document.getElementById('dm-iban').focus(), 60);
  } catch(e) {
    err.textContent   = '❌ Impossibile caricare i dati: ' + e.message;
    err.style.display = 'block';
  }
}

function chiudiModaleModificaDip() {
  document.getElementById('povl-dip').classList.remove('open');
  _dipModalRow     = null;
  _dipModalOldIban = '';
}

async function salvaModaleModificaDip() {
  const btn = document.getElementById('btn-dm-salva');
  const err = document.getElementById('dm-err');
  err.style.display = 'none';

  const newIban = document.getElementById('dm-iban').value.replace(/\s/g,'').toUpperCase();
  const newMatr = document.getElementById('dm-matr').value.trim();
  const newNome = document.getElementById('dm-rs').value.trim();

  const fd = new FormData();
  fd.append('action',            S.tipoDistinta === 'BONI' ? 'aggiorna_fornitore' : 'aggiorna');
  fd.append('csrf_token',        CSRF);
  fd.append('old_iban',          _dipModalOldIban);
  fd.append('iban',              newIban);
  fd.append('matr',              newMatr);
  fd.append('ragione_sociale',   newNome);
  fd.append('ragione_sociale_2', document.getElementById('dm-rs2').value.trim());
  fd.append('cod_prodotto',      document.getElementById('dm-cp').value);
  fd.append('tipo_anag',         document.getElementById('dm-ta').value.trim() || 'E');
  fd.append('gruppo',            document.getElementById('dm-gr').value.trim());
  fd.append('bic',               document.getElementById('dm-bic').value.trim());
  fd.append('mod_pagamento',     document.getElementById('dm-mp').value);
  fd.append('note',              document.getElementById('dm-note').value.trim());

  btn.disabled     = true;
  btn.textContent  = '⏳ Salvataggio…';

  try {
    const res = await fetch('api.php', {
      method: 'POST', body: fd, credentials: 'same-origin'
    }).then(r => r.json());

    if (!res.ok) {
      err.textContent   = '❌ ' + res.error;
      err.style.display = 'block';
      return;
    }

    // Aggiorna la riga nella tabella importi
    if (_dipModalRow) {
      _dipModalRow.dataset.iban = newIban;
      const matrInp = _dipModalRow.querySelector('.matr-inp');
      const nomeInp = _dipModalRow.querySelector('.nome-inp');
      const ibanInp = _dipModalRow.querySelector('.iban-inp');
      if (matrInp) matrInp.value = newMatr;
      if (nomeInp) nomeInp.value = newNome;
      if (ibanInp) ibanInp.value = newIban;
    }

    chiudiModaleModificaDip();
    toastIdx('✅ Anagrafica aggiornata.');

  } catch(e) {
    err.textContent   = '❌ Errore di rete.';
    err.style.display = 'block';
  }

  btn.disabled    = false;
  btn.textContent = '💾 Salva anagrafica';
}

// Mostra un toast di notifica per 3.5 secondi in basso alla pagina.
// Shows a notification toast for 3.5 seconds at the bottom of the page.
// isErr=true → sfondo rosso (errore) / red background (error)
// isErr=false → sfondo verde scuro (successo/info) / dark green background (success/info)
function toastIdx(msg, isErr = false) {
  const t = document.getElementById('toast-idx');
  t.textContent = msg;
  t.style.background = isErr ? 'var(--red)' : 'var(--green-dark)';
  t.style.display = 'block';
  setTimeout(() => t.style.display = 'none', 3500);
}

// ── Inizializzazione ──────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  // Data di default = domani
  const domani = new Date();
  domani.setDate(domani.getDate() + 1);
  document.getElementById('cfg_data').value = domani.toISOString().split('T')[0];
  // Inizializza UI in modalità STIP (aggiorna label, colonne, ecc.)
  setTipoDistinta('STIP');
  // Aggiungi 3 righe vuote nella tabella manuale
  for (let i = 0; i < 3; i++) aggiungiRiga();
  // Carica i profili aziendali (Step 1) e i gruppi (Step 2)
  caricaProfili();
  caricaGruppiStep2();
  // Controlla se c'è una distinta precaricata da storico (♻️ Riusa)
  const riusaRaw = sessionStorage.getItem('riusa_distinta');
  if (riusaRaw) {
    try {
      S.riusaData = JSON.parse(riusaRaw);
      sessionStorage.removeItem('riusa_distinta');
      setTipoDistinta(S.riusaData.tipo);
      setTimeout(() => toastIdx('♻️ Distinta precaricata: completa i parametri aziendali e procedi allo Step 3.'), 500);
    } catch(e) {
      sessionStorage.removeItem('riusa_distinta');
    }
  }
});
</script>

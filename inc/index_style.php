<style>
/* ────────────────────────────────────────────────────────────────
   RESET E VARIABILI CSS
   ──────────────────────────────────────────────────────────────── */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}

:root{
  /* Palette Connexia — redesign premium */
  --green:      #FF6B35;   /* Arancione primario */
  --green2:     #FF8C61;   /* Arancione chiaro */
  --green3:     #fff8f5;   /* Sfondo arancione chiarissimo */
  --green-dark: #E55A28;   /* Arancione scuro */
  --gold:       #004E89;   /* Blu Connexia */
  --gold2:      #3b82f6;   /* Blu chiaro */
  /* Neutri */
  --navy:       #004E89;   /* Blu secondario */
  --gray-bg:    #f8fafc;
  --border:     #e2e8f0;
  --muted:      #64748b;
  --text:       #1e293b;
  --white:      #ffffff;
  /* Feedback */
  --red:        #c62828;
  --amber:      #e65100;
  /* Misc */
  --shadow:     0 2px 12px rgba(0,0,0,.08);
  --mono:       'IBM Plex Mono', monospace;
  --sans:       'Poppins', sans-serif;
}

html{font-family:var(--sans);background:var(--gray-bg);color:var(--text);min-height:100vh}

/* ────────────────────────────────────────────────────────────────
   TOPBAR — con logo INTHEGRA
   ──────────────────────────────────────────────────────────────── */
.topbar{
  background:var(--white);border-bottom:1px solid var(--border);
  display:flex;align-items:center;padding:0 24px;height:60px;gap:16px;
  position:sticky;top:0;z-index:100;box-shadow:0 1px 4px rgba(0,0,0,.06)
}
.topbar img{height:34px;width:auto}
.topbar-logo-txt{font-size:18px;font-weight:700;color:var(--green);
  letter-spacing:.08em;display:none}
.topbar-divider{width:1px;height:28px;background:var(--border)}
.topbar-title{font-size:12px;color:var(--muted);font-weight:600;
  letter-spacing:.04em;text-transform:uppercase}
.topbar-nav{margin-left:auto;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.topbar-nav a{text-decoration:none;font-size:12px;font-weight:600;
  padding:6px 12px;border-radius:5px;color:var(--green);
  border:1px solid transparent;transition:all .15s}
.topbar-nav a:hover{background:var(--green3);border-color:#a5d6a7}
.topbar-nav .nav-user{color:var(--muted);font-weight:400;font-size:11px;
  padding:4px 8px;border:none}
.topbar-nav a.logout{color:var(--muted);border-color:var(--border)}
.topbar-nav a.logout:hover{color:var(--red);border-color:#ef9a9a;background:#ffebee}
.green-bar{height:3px;background:linear-gradient(90deg,var(--green-dark),var(--green2))}

/* ────────────────────────────────────────────────────────────────
   LAYOUT PAGINA
   ──────────────────────────────────────────────────────────────── */
.page{max-width:880px;margin:0 auto;padding:28px 20px 80px}

/* ────────────────────────────────────────────────────────────────
   BARRA NAVIGAZIONE STEP — sticky sotto topbar
   ──────────────────────────────────────────────────────────────── */
.step-nav{
  background:var(--white);border-bottom:1px solid var(--border);
  position:sticky;top:60px;z-index:99;
  box-shadow:0 2px 6px rgba(0,0,0,.04)
}
.step-nav-inner{
  max-width:880px;margin:0 auto;padding:0 20px;
  display:flex;align-items:stretch
}
.snav-btn{
  display:flex;align-items:center;justify-content:center;gap:9px;
  flex:1;padding:11px 10px;
  background:none;border:none;border-bottom:2px solid transparent;
  margin-bottom:-1px;cursor:pointer;
  font-family:var(--sans);font-size:12px;font-weight:600;
  color:var(--muted);transition:all .15s;white-space:nowrap
}
.snav-btn:hover{color:var(--green)}
.snav-btn.active{color:var(--green);border-bottom-color:var(--green)}
.snav-btn.done{color:var(--green2)}
.snav-num{
  width:22px;height:22px;border-radius:50%;display:flex;align-items:center;
  justify-content:center;font-family:var(--mono);font-size:10px;font-weight:600;
  background:var(--gray-bg);border:1.5px solid var(--border);color:var(--muted);
  flex-shrink:0;transition:all .2s
}
.snav-btn.active .snav-num{background:var(--green);border-color:var(--green);color:#fff}
.snav-btn.done   .snav-num{background:var(--green2);border-color:var(--green2);color:#fff}
.snav-sep{
  display:flex;align-items:center;color:var(--border);
  font-size:16px;padding:0 2px;flex-shrink:0;pointer-events:none
}
@media(max-width:580px){
  .snav-num{display:none}
  .snav-btn{padding:11px 6px;font-size:11px}
  .snav-sep{padding:0 1px;font-size:12px}
}

/* ────────────────────────────────────────────────────────────────
   PANEL (card di ogni step)
   ──────────────────────────────────────────────────────────────── */
.panel{background:var(--white);border:1px solid var(--border);border-radius:8px;
  overflow:hidden;display:none;box-shadow:var(--shadow)}
.panel.active{display:block}
.panel-head{padding:18px 26px;border-bottom:1px solid var(--border);
  display:flex;align-items:center;gap:14px}
.panel-icon{width:36px;height:36px;border-radius:6px;background:var(--green3);
  border:1px solid #a5d6a7;display:flex;align-items:center;
  justify-content:center;font-size:16px;flex-shrink:0}
.panel-head h2{font-size:15px;font-weight:700;color:var(--navy)}
.panel-head p {font-size:12px;color:var(--muted);margin-top:2px}
.panel-body{padding:26px}

/* ────────────────────────────────────────────────────────────────
   FORM ELEMENTS
   ──────────────────────────────────────────────────────────────── */
.field-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}
.field-grid.single{grid-template-columns:1fr}
.field-grid.triple{grid-template-columns:1fr 1fr 1fr}
@media(max-width:600px){.field-grid,.field-grid.triple{grid-template-columns:1fr}}
.field{display:flex;flex-direction:column;gap:6px}
label{font-size:11px;font-weight:600;text-transform:uppercase;
  letter-spacing:.07em;color:var(--muted)}
label .req{color:var(--red);margin-left:2px}
input[type=text],input[type=date],select,textarea{
  background:var(--white);border:1px solid var(--border);color:var(--text);
  border-radius:5px;padding:10px 12px;font-family:var(--sans);font-size:13px;
  width:100%;outline:none;transition:border-color .15s}
input:focus,select:focus{border-color:var(--green)}
.hint{font-size:11px;color:var(--muted);font-family:var(--mono);margin-top:2px}
input.mono{font-family:var(--mono);letter-spacing:.05em}

/* ────────────────────────────────────────────────────────────────
   DB STATUS CARD (Step 2)
   ──────────────────────────────────────────────────────────────── */
.db-status-card{
  border:2px solid var(--border);border-radius:8px;padding:28px;
  text-align:center;background:var(--gray-bg);transition:border-color .2s
}
.db-status-card.ok{border-color:#a5d6a7;background:var(--green3)}
.db-status-card.warn{border-color:#ffcc80;background:#fff3e0}
.db-status-icon{font-size:40px;margin-bottom:12px;display:block}
.db-status-count{font-size:36px;font-weight:700;color:var(--green-dark);
  font-family:var(--mono);line-height:1;margin:8px 0}
.db-status-label{font-size:14px;color:var(--muted);margin-bottom:16px}
.db-status-link{display:inline-flex;align-items:center;gap:6px;
  color:var(--green);font-size:13px;font-weight:600;text-decoration:none;
  padding:7px 14px;border:1px solid var(--green);border-radius:5px;
  background:var(--white);transition:all .15s;margin-top:8px}
.db-status-link:hover{background:var(--green);color:var(--white)}

/* ────────────────────────────────────────────────────────────────
   FILE DROPZONE (Step 3 CSV)
   ──────────────────────────────────────────────────────────────── */
.dropzone{border:1.5px dashed var(--border);border-radius:6px;padding:28px;
  text-align:center;cursor:pointer;transition:all .2s;position:relative}
.dropzone:hover,.dropzone.dragover{border-color:var(--green);background:var(--green3)}
.dropzone input[type=file]{position:absolute;inset:0;opacity:0;
  cursor:pointer;width:100%;height:100%}
.dropzone-icon{font-size:26px;margin-bottom:8px;display:block}
.dropzone-text{font-size:13px;color:var(--muted)}
.dropzone-text strong{color:var(--green)}
.dropzone-hint{font-size:11px;color:#aaa;margin-top:6px;font-family:var(--mono)}
.dropzone.has-file{border-color:var(--green2);background:var(--green3)}
.file-name{display:none;font-size:12px;font-family:var(--mono);
  color:var(--green-dark);margin-top:8px;word-break:break-all}
.dropzone.has-file .file-name{display:block}

/* ────────────────────────────────────────────────────────────────
   TAB SWITCHER (Step 3 — manuale / CSV)
   ──────────────────────────────────────────────────────────────── */
.tab-switcher{display:flex;border:1px solid var(--border);border-radius:6px;
  overflow:hidden;width:fit-content;margin-bottom:18px}
.tab-btn{padding:8px 16px;font-size:12px;font-family:var(--sans);font-weight:600;
  background:transparent;border:none;cursor:pointer;color:var(--muted);transition:all .15s}
.tab-btn.active{background:var(--green);color:var(--white)}

/* ────────────────────────────────────────────────────────────────
   TABELLA IMPORTI MANUALE
   ──────────────────────────────────────────────────────────────── */
.tbl-wrap{overflow-x:auto;border-radius:6px;border:1px solid var(--border)}
table.importi-tbl{width:100%;border-collapse:collapse;font-family:var(--mono);font-size:13px}
table.importi-tbl th{background:var(--navy);padding:10px 12px;text-align:left;
  font-size:10px;text-transform:uppercase;letter-spacing:.08em;
  color:var(--white);font-weight:600;border-bottom:1px solid var(--border)}
table.importi-tbl td{padding:3px 5px;border-bottom:1px solid var(--border)}
table.importi-tbl tr:last-child td{border-bottom:none}
table.importi-tbl input{background:transparent;border:none;outline:none;
  color:var(--text);font-family:var(--mono);font-size:13px;width:100%;
  padding:6px 8px;border-radius:4px;transition:background .1s}
table.importi-tbl input:focus{background:var(--gray-bg)}
table.importi-tbl input.from-db{
  background:var(--green3);color:var(--green-dark);
  cursor:default;font-weight:600}
table.importi-tbl input.from-db:focus{background:#d0edd1}
table.importi-tbl tr.tbl-group-sep td{
  background:var(--navy);color:var(--white);font-size:10px;font-weight:700;
  text-transform:uppercase;letter-spacing:.07em;padding:5px 12px;
  pointer-events:none}
.btn-del{background:none;border:none;cursor:pointer;color:var(--muted);
  font-size:13px;padding:4px 8px;border-radius:4px;transition:color .15s}
.btn-del:hover{color:var(--red)}
.btn-add-row{display:flex;align-items:center;gap:8px;margin-top:10px;
  padding:7px 14px;background:none;border:1px dashed var(--border);
  border-radius:5px;color:var(--muted);font-size:12px;cursor:pointer;
  transition:all .15s;width:100%;font-family:var(--sans);font-weight:600}
.btn-add-row:hover{border-color:var(--green);color:var(--green)}

/* ────────────────────────────────────────────────────────────────
   BOTTONI
   ──────────────────────────────────────────────────────────────── */
.btn-row{display:flex;align-items:center;justify-content:space-between;
  margin-top:26px;gap:10px}
.btn-row.right{justify-content:flex-end}
.btn{padding:10px 22px;border-radius:5px;font-size:13px;font-weight:600;
  cursor:pointer;border:none;transition:all .15s;font-family:var(--sans);
  display:inline-flex;align-items:center;gap:7px}
.btn-primary{background:var(--green);color:var(--white)}
.btn-primary:hover{background:var(--green2)}
.btn-primary:disabled{opacity:.45;cursor:not-allowed}
.btn-ghost{background:transparent;border:1px solid var(--border);color:var(--muted)}
.btn-ghost:hover{border-color:var(--muted);color:var(--text)}
.btn-success{background:#2e7b32;color:#fff}
.btn-success:hover{background:#1b5e20}

/* ────────────────────────────────────────────────────────────────
   RIEPILOGO (Step 4)
   ──────────────────────────────────────────────────────────────── */
.summary{background:var(--gray-bg);border:1px solid var(--border);
  border-radius:6px;padding:18px 22px;display:grid;
  grid-template-columns:1fr 1fr;gap:14px}
.summary-item label{display:block;font-size:10px;text-transform:uppercase;
  letter-spacing:.08em;color:var(--muted);margin-bottom:3px}
.summary-item span{font-family:var(--mono);font-size:13px;color:var(--text);word-break:break-all}
.summary-item.full{grid-column:1/-1}

/* ────────────────────────────────────────────────────────────────
   ALERT / PROGRESS / RESULT
   ──────────────────────────────────────────────────────────────── */
.alert{padding:11px 14px;border-radius:5px;font-size:13px;
  display:flex;align-items:flex-start;gap:8px;margin-bottom:16px}
.alert-warn{background:#fff3e0;border:1px solid #ffcc80;color:var(--amber)}
.alert-ok  {background:var(--green3);border:1px solid #a5d6a7;color:var(--green-dark)}
.alert-err {background:#ffebee;border:1px solid #ef9a9a;color:var(--red)}

.progress-wrap{display:none;padding:28px 0;text-align:center}
.progress-wrap.show{display:block}
.progress-track{height:4px;background:var(--border);border-radius:4px;overflow:hidden;margin:12px 0}
.progress-fill{height:100%;background:var(--green);border-radius:4px;width:0%;transition:width .3s}
.progress-label{font-size:12px;color:var(--muted);font-family:var(--mono)}

.result-box{text-align:center;padding:32px 20px}
.result-icon{font-size:46px;margin-bottom:14px;display:block}
.result-box h3{font-size:17px;font-weight:700;color:var(--navy);margin-bottom:6px}
.result-box p{font-size:13px;color:var(--muted);margin-bottom:24px}
.result-stats{display:flex;gap:16px;justify-content:center;margin-bottom:28px;flex-wrap:wrap}
.stat-pill{background:var(--gray-bg);border:1px solid var(--border);
  padding:10px 18px;border-radius:6px;text-align:center}
.stat-pill .v{font-family:var(--mono);font-size:19px;color:var(--navy);font-weight:600}
.stat-pill .l{font-size:10px;color:var(--muted);text-transform:uppercase;
  letter-spacing:.07em;margin-top:2px}

/* ────────────────────────────────────────────────────────────────
   RIEPILOGO IMPORTI (Step 4)
   ──────────────────────────────────────────────────────────────── */
.riep-header{display:flex;align-items:center;justify-content:space-between;
  margin-bottom:10px;gap:10px;flex-wrap:wrap}
.riep-title{font-size:12px;font-weight:700;text-transform:uppercase;
  letter-spacing:.07em;color:var(--muted);margin:0}
.riep-actions{display:flex;gap:8px}
.btn-sm{font-size:12px !important;padding:6px 12px !important}
table.riep-tbl{width:100%;border-collapse:collapse;font-family:var(--mono);font-size:13px}
table.riep-tbl th{background:var(--navy);padding:10px 12px;text-align:left;
  font-size:10px;text-transform:uppercase;letter-spacing:.08em;
  color:var(--white);font-weight:600}
table.riep-tbl td{padding:7px 12px;border-bottom:1px solid var(--border);
  color:var(--text)}
table.riep-tbl tbody tr:last-child td{border-bottom:none}
table.riep-tbl tbody tr:hover td{background:var(--gray-bg)}
table.riep-tbl tfoot tr.riep-total td{
  background:var(--green3);color:var(--green-dark);font-weight:700;
  border-top:2px solid var(--green2);padding:9px 12px;font-size:13px}

/* Riga attiva (focus su un qualsiasi input della riga) */
table.importi-tbl tr.row-active td{
  background:#f0f8f0}
table.importi-tbl tr.row-active input.from-db{
  background:#c8e6c9}

/* Evidenziazione errore importo mancante */
table.importi-tbl input.importo-err{
  background:#ffebee !important;
  box-shadow:0 0 0 2px #ef9a9a;
  border-radius:4px}

/* ────────────────────────────────────────────────────────────────
   PRINT — mostra solo riepilogo step 4
   ──────────────────────────────────────────────────────────────── */
@media print {
  .topbar,.step-nav,.green-bar,footer,
  #btn-row-riep,#genera-row,.btn-row{display:none !important}
  .panel:not(#step4){display:none !important}
  #step4{box-shadow:none;border:none;padding:0}
  #step4 .panel-head{padding-bottom:12px}
  table.riep-tbl{font-size:11px}
}

/* ────────────────────────────────────────────────────────────────
   FOOTER
   ──────────────────────────────────────────────────────────────── */
footer{max-width:880px;margin:0 auto;padding:0 20px 32px;
  display:flex;justify-content:space-between;font-size:11px;color:#aaa;
  font-family:var(--mono);margin-top:32px;flex-wrap:wrap;gap:8px}

/* OR divider */
.or-divider{display:flex;align-items:center;gap:10px;margin:16px 0;
  color:var(--muted);font-size:11px;text-transform:uppercase;letter-spacing:.08em}
.or-divider::before,.or-divider::after{content:'';flex:1;height:1px;background:var(--border)}

/* CSV preview */
pre.csv-example{background:var(--gray-bg);border:1px solid var(--border);
  border-radius:5px;padding:12px;font-size:12px;color:var(--muted);
  overflow-x:auto;line-height:1.6;font-family:var(--mono)}

/* ────────────────────────────────────────────────────────────────
   SELETTORE TIPO DISTINTA (Step 1)
   ──────────────────────────────────────────────────────────────── */
.tipo-bar{display:flex;gap:8px;margin-bottom:22px;flex-wrap:wrap}
.tipo-btn{flex:1;min-width:160px;padding:11px 16px;border-radius:7px;
  border:2px solid var(--border);background:var(--white);
  font-family:var(--sans);font-size:13px;font-weight:600;
  color:var(--muted);cursor:pointer;transition:all .18s;text-align:center}
.tipo-btn:hover{border-color:var(--green);color:var(--green-dark)}
.tipo-btn.active{border-color:var(--green);background:var(--green3);
  color:var(--green-dark)}

/* ────────────────────────────────────────────────────────────────
   COLONNA CAUSALE nelle tabelle (Step 3 e Step 4)
   ──────────────────────────────────────────────────────────────── */
.causale-inp{width:100%;padding:5px 8px;border:1px solid var(--border);
  border-radius:4px;font-size:12px;font-family:var(--sans)}
.causale-inp:focus{outline:none;border-color:var(--green)}
.causale-inp.importo-err{border-color:var(--red);background:#fff5f5}

/* ────────────────────────────────────────────────────────────────
   BARRA PROFILI (Step 1)
   ──────────────────────────────────────────────────────────────── */
.profile-bar{background:var(--gray-bg);border:1px solid var(--border);
  border-radius:7px;padding:12px 16px;margin-bottom:22px;
  display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.profile-bar-lbl{font-size:11px;font-weight:700;text-transform:uppercase;
  letter-spacing:.07em;color:var(--muted);white-space:nowrap;flex-shrink:0}
.profile-bar select{flex:1;min-width:200px;padding:8px 10px;
  border:1px solid var(--border);border-radius:5px;
  font-family:var(--sans);font-size:13px;outline:none;
  background:var(--white);color:var(--text);cursor:pointer}
.profile-bar select:focus{border-color:var(--green)}
.btn-icon{background:var(--white);border:1px solid var(--border);border-radius:5px;
  padding:7px 11px;cursor:pointer;font-size:14px;line-height:1;
  transition:all .15s;color:var(--text)}
.btn-icon:hover{border-color:var(--green);color:var(--green)}
.btn-icon.del:hover{border-color:#ef9a9a;color:var(--red);background:#fff5f5}
.profile-divider{border:none;border-top:1px solid var(--border);margin:0 -26px 22px}

/* ── Modal overlay profilo ── */
.povl{position:fixed;inset:0;background:rgba(0,0,0,.45);
  display:none;align-items:center;justify-content:center;z-index:1000;padding:20px}
.povl.open{display:flex}
.pcard{background:var(--white);border-radius:10px;width:100%;max-width:440px;
  box-shadow:0 8px 40px rgba(0,0,0,.2)}
.pcard-strip{height:3px;background:linear-gradient(90deg,var(--green-dark),var(--green2));
  border-radius:10px 10px 0 0}
.pcard-head{padding:18px 24px;border-bottom:1px solid var(--border);
  display:flex;align-items:center;justify-content:space-between}
.pcard-head h3{font-size:15px;font-weight:700;color:var(--green-dark);margin:0}
.pcard-close{background:none;border:none;font-size:20px;cursor:pointer;
  color:#aaa;line-height:1;padding:0 4px;transition:color .15s}
.pcard-close:hover{color:var(--red)}
.pcard-body{padding:20px 24px}
.pcard-foot{padding:14px 24px;border-top:1px solid var(--border);
  display:flex;justify-content:flex-end;gap:10px}
.pfield{display:flex;flex-direction:column;gap:5px;margin-bottom:14px}
.pfield label{font-size:11px;font-weight:700;text-transform:uppercase;
  letter-spacing:.07em;color:var(--muted)}
.pfield input[type=text]{padding:9px 12px;border:1px solid var(--border);
  border-radius:5px;font-family:var(--sans);font-size:13px;
  outline:none;transition:border-color .15s;width:100%}
.pfield input:focus{border-color:var(--green)}
.pcheck{display:flex;align-items:center;gap:8px;cursor:pointer;
  font-size:13px;color:var(--text);user-select:none}
.pcheck input{accent-color:var(--green);width:15px;height:15px}
.perr{padding:10px 14px;border-radius:5px;background:#ffebee;
  border:1px solid #ef9a9a;color:var(--red);font-size:13px;
  margin-bottom:14px;display:none}
.pselect{padding:9px 12px;border:1px solid var(--border);border-radius:5px;
  font-family:var(--sans);font-size:13px;width:100%;outline:none;
  transition:border-color .15s;background:var(--white)}
.pselect:focus{border-color:var(--green)}
.ptextarea{padding:9px 12px;border:1px solid var(--border);border-radius:5px;
  font-family:var(--sans);font-size:13px;width:100%;resize:vertical;
  outline:none;transition:border-color .15s}
.ptextarea:focus{border-color:var(--green)}
.btn-edit-dip{background:none;border:none;cursor:pointer;font-size:13px;
  padding:3px 5px;border-radius:4px;opacity:.55;transition:opacity .15s,background .15s}
.btn-edit-dip:hover{opacity:1;background:var(--green3)}

/* ── Spinner per salvataggio ── */
.spn{display:inline-block;width:14px;height:14px;
  border:2px solid rgba(255,255,255,.4);border-top-color:#fff;
  border-radius:50%;animation:spnr .7s linear infinite;vertical-align:middle}
@keyframes spnr{to{transform:rotate(360deg)}}

/* ── Toast (index) ── */
#toast-idx{position:fixed;bottom:28px;right:28px;color:#fff;
  padding:12px 20px;border-radius:8px;font-size:13px;font-weight:600;
  box-shadow:0 4px 16px rgba(0,0,0,.2);display:none;z-index:9999;max-width:340px}

/* ────────────────────────────────────────────────────────────────
   SEZIONE GRUPPI (Step 3)
   ──────────────────────────────────────────────────────────────── */
.gruppi-section{margin-top:18px;border:1px solid var(--border);
  border-radius:8px;padding:18px 20px;background:var(--gray-bg)}
.gruppi-section h3{font-size:12px;font-weight:700;text-transform:uppercase;
  letter-spacing:.07em;color:var(--muted);margin-bottom:12px}
.gruppi-grid{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px}
.cb-gruppo-label{display:inline-flex;align-items:center;gap:6px;
  background:var(--white);border:1px solid var(--border);border-radius:5px;
  padding:6px 10px;font-size:12px;cursor:pointer;transition:all .15s;
  user-select:none}
.cb-gruppo-label:hover{border-color:var(--green);color:var(--green)}
.cb-gruppo-label input[type=checkbox]{accent-color:var(--green);cursor:pointer}
.cb-gruppo-label.checked{border-color:var(--green2);background:var(--green3);
  color:var(--green-dark);font-weight:600}
.modalita-row{display:flex;gap:20px;flex-wrap:wrap;padding-top:12px;
  border-top:1px solid var(--border);margin-top:4px}
.modalita-opt{display:flex;align-items:center;gap:7px;font-size:13px;
  cursor:pointer;color:var(--text)}
.modalita-opt input[type=radio]{accent-color:var(--green);cursor:pointer}

/* ────────────────────────────────────────────────────────────────
   MOBILE RESPONSIVE — layout cellulare (≤ 640 px)
   ──────────────────────────────────────────────────────────────── */
@media(max-width:640px){

  /* ── Topbar: min-height evita il clip quando la nav va a capo ── */
  .topbar{height:auto;min-height:52px;padding:6px 14px;flex-wrap:wrap;gap:6px}
  .topbar img{height:28px}
  .topbar-divider{display:none}
  .topbar-title{display:none}
  .nav-user{display:none}
  .topbar-nav{gap:4px}
  .topbar-nav a{padding:5px 9px;font-size:11px}

  /* ── Pannello: padding ridotto ── */
  .panel-body{padding:14px}
  .panel-head{padding:12px 14px}
  .panel-head h2{font-size:14px}

  /* ── Field grid: forza colonna singola anche con inline style ── */
  .field-grid,
  .field-grid.triple,
  .field-grid.single{grid-template-columns:1fr !important}

  /* ── Profile bar ── */
  .profile-bar{flex-wrap:wrap;padding:10px 12px}
  .profile-bar select{min-width:0;width:100%}

  /* ── Btn-row: bottoni impilati a piena larghezza ── */
  .btn-row{flex-direction:column-reverse;gap:8px}
  .btn-row .btn{width:100%;justify-content:center}
  .btn-row.right{flex-direction:column;align-items:stretch}

  /* ── Summary box Step 4: 1 colonna ── */
  .summary{grid-template-columns:1fr}
  .summary-item.full{grid-column:1}

  /* ── Riepilogo header compatto ── */
  .riep-header{flex-direction:column;align-items:flex-start;gap:6px}
  .riep-actions{width:100%;display:flex;gap:6px}

  /* ── Modal pcard: piena larghezza ── */
  .povl{padding:10px}
  .pcard{max-width:100%}
  .pcard-body{padding:14px 16px}
  .pcard-foot{padding:12px 16px}
  /* Griglia 2-col del modal dipendente → 1 colonna su mobile */
  .dip-form-grid{grid-template-columns:1fr !important}
  .dip-form-grid [style*="grid-column"]{grid-column:1 !important}

  /* ── Toast: esteso su tutta la larghezza ── */
  #toast-idx{left:14px;right:14px;bottom:14px;max-width:none}

  /* ── Modalità XML: stacked ── */
  .modalita-row{flex-direction:column;gap:10px}

  /* ── Footer ── */
  footer{flex-direction:column;gap:4px}

  /* ══════════════════════════════════════════════════════════════
     TABELLA IMPORTI — CARD LAYOUT SU MOBILE
     Ogni riga diventa una card con griglia a 3 colonne:
       col1=auto  col2=1fr  col3=auto
     Aree:
       matr | importo | del
       nome | nome    | nome
       iban | iban    | edit
     ══════════════════════════════════════════════════════════════ */
  #tab-manual .tbl-wrap{overflow-x:visible;border:none;border-radius:0}

  table.importi-tbl,
  table.importi-tbl tbody{display:block}
  table.importi-tbl thead{display:none}

  table.importi-tbl tr:not(.tbl-group-sep){
    display:grid;
    grid-template-areas:
      "matr  importo  del"
      "nome  nome     nome"
      "iban  iban     edit";
    grid-template-columns:auto 1fr auto;
    row-gap:4px;
    column-gap:8px;
    border:1px solid var(--border);
    border-radius:6px;
    margin-bottom:8px;
    padding:8px 10px;
    background:var(--white)
  }

  table.importi-tbl td{
    display:flex;
    align-items:center;
    border-bottom:none;
    padding:2px 0;
    min-width:0
  }

  /* Mappa ogni cella alla sua area (ordine DOM: 1=edit, 2=matr, 3=nome, 4=iban, 5=importo, 6=del) */
  table.importi-tbl td:nth-child(1){grid-area:edit;justify-content:flex-end}
  table.importi-tbl td:nth-child(2){grid-area:matr;gap:5px;align-items:center}
  table.importi-tbl td:nth-child(3){grid-area:nome;flex-direction:column;align-items:flex-start;gap:2px}
  table.importi-tbl td:nth-child(4){grid-area:iban;flex-direction:column;align-items:flex-start;gap:2px}
  table.importi-tbl td:nth-child(5){grid-area:importo;justify-content:flex-end;align-items:center}
  table.importi-tbl td:nth-child(6){grid-area:del;justify-content:flex-end}

  /* Mini-etichette (usano ::before sul flex-container della cella) */
  table.importi-tbl td:nth-child(2)::before{
    content:"MATR";
    font-size:9px;font-weight:700;text-transform:uppercase;
    letter-spacing:.07em;color:var(--muted);flex-shrink:0
  }
  table.importi-tbl td:nth-child(3)::before{
    content:"Nome";
    font-size:9px;font-weight:700;text-transform:uppercase;
    letter-spacing:.07em;color:var(--muted)
  }
  table.importi-tbl td:nth-child(4)::before{
    content:"IBAN";
    font-size:9px;font-weight:700;text-transform:uppercase;
    letter-spacing:.07em;color:var(--muted)
  }

  /* Dimensioni input su mobile */
  table.importi-tbl .matr-inp{width:56px;flex-shrink:0}
  table.importi-tbl .nome-inp,
  table.importi-tbl .iban-inp{width:100%;font-size:12px}
  table.importi-tbl .importo-inp{width:88px;text-align:right}

  /* Riga separatore gruppo */
  table.importi-tbl tr.tbl-group-sep{display:block;border-radius:4px;margin-bottom:4px}

  /* Bottone aggiungi riga */
  .btn-add-row{font-size:13px;padding:10px 14px}

  /* ══════════════════════════════════════════════════════════════
     TABELLA RIEPILOGO Step 4 — CARD LAYOUT SU MOBILE
     Aree griglia: nome/importo riga 1 · matr/iban riga 2
     ══════════════════════════════════════════════════════════════ */
  #riep-importi-section .tbl-wrap{overflow-x:visible;border:none;border-radius:0}

  table.riep-tbl,
  table.riep-tbl tbody{display:block}
  table.riep-tbl thead{display:none}

  table.riep-tbl tbody tr{
    display:grid;
    grid-template-areas:
      "nome   nome   importo"
      "matr   iban   iban";
    grid-template-columns:auto 1fr auto;
    gap:4px 8px;
    border:1px solid var(--border);
    border-radius:6px;
    margin-bottom:6px;
    padding:8px 10px
  }

  table.riep-tbl td{border-bottom:none;padding:2px 0;display:block;min-width:0}
  table.riep-tbl td:nth-child(1){grid-area:matr;font-size:11px}
  table.riep-tbl td:nth-child(2){grid-area:nome;font-weight:600}
  table.riep-tbl td:nth-child(3){grid-area:iban;font-size:11px;word-break:break-all;white-space:normal}
  table.riep-tbl td:nth-child(4){grid-area:importo;text-align:right;font-weight:600}

  table.riep-tbl td:nth-child(1)::before{
    content:"MATR ";
    font-size:9px;font-weight:700;text-transform:uppercase;
    letter-spacing:.07em;color:var(--muted)
  }
  table.riep-tbl td:nth-child(3)::before{
    content:"IBAN ";
    font-size:9px;font-weight:700;text-transform:uppercase;
    letter-spacing:.07em;color:var(--muted)
  }

  /* Riga totale nel tfoot */
  table.riep-tbl tfoot{display:block}
  table.riep-tbl tfoot tr.riep-total{
    display:flex;align-items:center;
    border-radius:6px;margin-top:4px;
    background:var(--green3);border-top:2px solid var(--green2)
  }
  table.riep-tbl tfoot tr.riep-total td{
    display:block;padding:10px 12px;border:none;background:transparent;
    color:var(--green-dark);font-weight:700;font-size:13px
  }
  table.riep-tbl tfoot tr.riep-total td:first-child{flex:1}
}
</style>

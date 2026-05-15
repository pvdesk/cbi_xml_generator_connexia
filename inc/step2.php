<!-- ══ STEP 2: ANAGRAFICA DATABASE ═════════════════════════════ -->
<div class="panel" id="step2">
  <div class="panel-head">
    <div class="panel-icon">🗄️</div>
    <div>
      <h2>Anagrafica Dipendenti</h2>
      <p>I dati vengono letti dal database — aggiorna l'anagrafica prima di procedere se necessario</p>
    </div>
  </div>
  <div class="panel-body">

    <!-- Card con stato del DB -->
    <div class="db-status-card <?= $nDipendenti > 0 ? 'ok' : 'warn' ?>" id="db-status-card">
      <span class="db-status-icon"><?= $nDipendenti > 0 ? '✅' : '⚠️' ?></span>
      <div class="db-status-count" id="db-count"><?= $nDipendenti ?></div>
      <div class="db-status-label">
        <?= $nDipendenti > 0
          ? 'dipendenti in anagrafica — pronti per la generazione XML'
          : 'Nessun dipendente in anagrafica — importa il file XLS prima di procedere' ?>
      </div>
      <a href="anagrafica.php" class="db-status-link" target="_blank">
        👥 Gestisci Anagrafica →
      </a>
    </div>

    <?php if ($nDipendenti === 0): ?>
    <div class="alert alert-warn" style="margin-top:16px">
      ⚠️ <span>L'anagrafica è vuota. Vai nella pagina <strong>Anagrafica</strong> per importare il file XLS esportato dal portale CBI o aggiungere i dipendenti manualmente.</span>
    </div>
    <?php endif; ?>

    <div class="btn-row">
      <button class="btn btn-ghost" onclick="goStep(1)">← Indietro</button>
      <button class="btn btn-primary" onclick="validaDb()" id="btn-step2">
        <?= $nDipendenti > 0 ? 'Continua con ' . $nDipendenti . ' dipendenti →' : 'Aggiorna e Continua →' ?>
      </button>
    </div>
  </div>
</div>

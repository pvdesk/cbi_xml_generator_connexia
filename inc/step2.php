<!-- ══ STEP 2: ANAGRAFICA DATABASE ═════════════════════════════ -->
<div class="panel" id="step2">
  <div class="panel-head">
    <div class="panel-icon">🗄️</div>
    <div>
      <h2 id="step2-title">Anagrafica Dipendenti</h2>
      <p id="step2-desc">I dati vengono letti dal database — aggiorna l'anagrafica prima di procedere se necessario</p>
    </div>
  </div>
  <div class="panel-body">

    <!-- Card STIP -->
    <div id="db-card-stip">
      <div class="db-status-card <?= $nDipendenti > 0 ? 'ok' : 'warn' ?>" id="db-status-card">
        <span class="db-status-icon"><?= $nDipendenti > 0 ? '✅' : '⚠️' ?></span>
        <div class="db-status-count" id="db-count"><?= $nDipendenti ?></div>
        <div class="db-status-label" id="db-label">
          <?= $nDipendenti > 0
            ? 'dipendenti in anagrafica — pronti per la generazione XML'
            : 'Nessun dipendente in anagrafica — aggiungili prima di procedere' ?>
        </div>
        <a href="anagrafica.php" class="db-status-link" id="db-link" target="_blank">
          👥 Gestisci Anagrafica →
        </a>
      </div>
      <?php if ($nDipendenti === 0): ?>
      <div class="alert alert-warn" style="margin-top:16px">
        ⚠️ <span>L'anagrafica è vuota. Vai in <strong>Dipendenti</strong> per aggiungere i dati.</span>
      </div>
      <?php endif; ?>
    </div>

    <!-- Card BONI (nascosta di default) -->
    <div id="db-card-boni" style="display:none">
      <div class="db-status-card <?= $nFornitori > 0 ? 'ok' : 'warn' ?>" id="db-status-card-boni">
        <span class="db-status-icon"><?= $nFornitori > 0 ? '✅' : '⚠️' ?></span>
        <div class="db-status-count" id="db-count-boni"><?= $nFornitori ?></div>
        <div class="db-status-label">
          <?= $nFornitori > 0
            ? 'fornitori in anagrafica — pronti per la generazione XML'
            : 'Nessun fornitore in anagrafica — aggiungili prima di procedere' ?>
        </div>
        <a href="anagrafica_fornitori.php" class="db-status-link" target="_blank">
          🏢 Gestisci Fornitori →
        </a>
      </div>
      <?php if ($nFornitori === 0): ?>
      <div class="alert alert-warn" style="margin-top:16px">
        ⚠️ <span>L'anagrafica fornitori è vuota. Vai in <strong>Fornitori</strong> per aggiungere i dati.</span>
      </div>
      <?php endif; ?>
    </div>

    <div class="btn-row">
      <button class="btn btn-ghost" onclick="goStep(1)">← Indietro</button>
      <button class="btn btn-primary" onclick="validaDb()" id="btn-step2">
        <?= $nDipendenti > 0 ? 'Continua con ' . $nDipendenti . ' dipendenti →' : 'Aggiorna e Continua →' ?>
      </button>
    </div>
  </div>
</div>

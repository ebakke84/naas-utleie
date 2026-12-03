<?php
// Returhåndtering: alle retursaker, med faner for åpne, til kontroll, hos leverandør og lukkede
$f = ['stage' => get('stage', 'apne'), 'kunde' => (int)get('kunde') ?: null, 'reason' => get('reason'), 'outcome' => get('outcome'), 'q' => get('q')];
if (!in_array($f['stage'], ['apne', 'kontroll', 'leverandor', 'lukket', 'alle'], true)) $f['stage'] = 'apne';
$rows = return_list($f, 500);

$c = q1("SELECT SUM(stage = 'kontroll') AS kontroll, SUM(stage = 'leverandor') AS lev,
        SUM(stage != 'lukket' AND julianday('now') - julianday(COALESCE(sent_date, opened_date)) > 30) AS gamle,
        SUM(stage = 'lukket' AND closed_date >= date('now', '-90 days')) AS lukket90
    FROM returns");
$custs = [];
foreach (q('SELECT DISTINCT c.id, c.number, c.name FROM returns r JOIN customers c ON c.id = r.customer_id ORDER BY c.number') as $x) $custs[$x['id']] = $x['number'] . ' ' . $x['name'];
$tabs = ['apne' => 'Åpne', 'kontroll' => 'Til kontroll', 'leverandor' => 'Hos leverandør', 'lukket' => 'Lukket', 'alle' => 'Alle'];
$keep = array_filter(['kunde' => $f['kunde'], 'reason' => $f['reason'], 'outcome' => $f['outcome'], 'q' => $f['q']]);

page_head('Retur', 'retur', 'Returer fra kunder, kontroll og RMA');
?>
<div class="tiles">
  <a class="tile" href="<?= h(url('retur', ['stage' => 'kontroll'])) ?>"><b><?= (int)$c['kontroll'] ?></b><span>Til kontroll</span></a>
  <a class="tile" href="<?= h(url('retur', ['stage' => 'leverandor'])) ?>"><b><?= (int)$c['lev'] ?></b><span>Hos leverandør (RMA)</span></a>
  <a class="tile" href="<?= h(url('retur', ['stage' => 'apne'])) ?>"><b><?= (int)$c['gamle'] ?></b><span>Åpne over 30 dager</span></a>
  <a class="tile" href="<?= h(url('retur', ['stage' => 'lukket'])) ?>"><b><?= (int)$c['lukket90'] ?></b><span>Lukket siste 90 dager</span></a>
</div>

<div class="cardhead">
  <nav class="seg" aria-label="Status">
<?php foreach ($tabs as $k => $label): ?>
    <a href="<?= h(url('retur', ['stage' => $k] + $keep)) ?>" class="<?= $f['stage'] === $k ? 'on' : '' ?>"><?= h($label) ?></a>
<?php endforeach; ?>
  </nav>
  <div class="bar">
    <a class="btn" href="<?= h(url('eksport', ['type' => 'retur', 'stage' => $f['stage']] + $keep)) ?>">Eksporter CSV</a>
    <?php if (can('tekniker')): ?><a class="btn primary" href="<?= h(url('retur_ny')) ?>">Ny retur</a><?php endif; ?>
  </div>
</div>

<form class="card filters" method="get" action="index.php">
  <input type="hidden" name="p" value="retur">
  <input type="hidden" name="stage" value="<?= h($f['stage']) ?>">
  <label>Kunde <?= select('kunde', $custs, $f['kunde'] ?? '', 'Alle kunder') ?></label>
  <label>Årsak <?= select('reason', RETURN_REASONS, $f['reason'], 'Alle årsaker') ?></label>
  <label>Utfall <?= select('outcome', RETURN_OUTCOMES, $f['outcome'], 'Alle utfall') ?></label>
  <label>Tekst <input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="Serienr, RMA-nr, leverandør, kunde"></label>
  <div class="bar"><button type="submit" class="primary">Filtrer</button><a class="btn" href="<?= h(url('retur', ['stage' => $f['stage']])) ?>">Nullstill</a></div>
</form>

<div class="card">
<?php if (!$rows): ?>
  <p class="empty"><?= $f['stage'] === 'apne' && !$keep ? 'Ingen åpne retursaker.' : 'Ingen retursaker passer filteret.' ?></p>
<?php else: ?>
  <div class="scroll"><table class="list">
  <thead><tr><th>Sak</th><th>Mottatt</th><th>Enhet</th><th>Fra kunde / site</th><th>Årsak</th><th>Status</th><th>RMA-nr</th><th class="r">Dager</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
  <tr>
    <td><a href="<?= h(url('retur_sak', ['id' => $r['id']])) ?>">#<?= (int)$r['id'] ?></a></td>
    <td class="nowrap"><?= h(fmt_date($r['opened_date'])) ?></td>
    <td><a class="mono" href="<?= h(url('enhet', ['id' => $r['device_id']])) ?>"><?= h($r['serial']) ?></a> <span class="muted"><?= h($r['type'] . ' ' . $r['model']) ?></span>
      <?php if ($r['replaced_by_serial']): ?><div class="muted small">Erstattet av <a class="mono" href="<?= h(url('enhet', ['id' => $r['replaced_by']])) ?>"><?= h($r['replaced_by_serial']) ?></a></div><?php endif; ?></td>
    <td><?php if ($r['customer_id']): ?><a href="<?= h(url('kunde', ['id' => $r['customer_id']])) ?>"><?= h($r['cust_number'] . ' ' . $r['customer']) ?></a><?= $r['site'] ? ' <span class="muted">/</span> ' . h($r['site']) : '' ?><?php else: ?><span class="muted">Lager</span><?php endif; ?></td>
    <td><?= h(RETURN_REASONS[$r['reason']] ?? $r['reason']) ?></td>
    <td class="nowrap"><?= return_stage_tag($r) ?></td>
    <td class="mono"><?= h($r['rma_number']) ?><?= $r['vendor'] !== '' ? ' <span class="muted">' . h($r['vendor']) . '</span>' : '' ?></td>
    <td class="r<?= $r['stage'] !== 'lukket' && $r['days'] > 30 ? ' warnnum' : '' ?>"><?= (int)$r['days'] ?></td>
  </tr>
<?php endforeach; ?>
  </tbody></table></div>
  <?php if (count($rows) === 500): ?><p class="muted small">Viser de 500 nyeste. Bruk filteret eller eksporter for alle.</p><?php endif; ?>
<?php endif; ?>
</div>
<?php page_foot();

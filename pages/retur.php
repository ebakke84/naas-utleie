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
$tabs = tl(['apne' => 'Åpne', 'kontroll' => 'Til kontroll', 'leverandor' => 'Hos leverandør', 'lukket' => 'Lukket', 'alle' => 'Alle']);
$keep = array_filter(['kunde' => $f['kunde'], 'reason' => $f['reason'], 'outcome' => $f['outcome'], 'q' => $f['q']]);

page_head(t('Retur'), 'retur', t('Returer fra kunder, kontroll og RMA'));
?>
<div class="tiles">
  <a class="tile" href="<?= h(url('retur', ['stage' => 'kontroll'])) ?>"><b><?= (int)$c['kontroll'] ?></b><span><?= t('Til kontroll') ?></span></a>
  <a class="tile" href="<?= h(url('retur', ['stage' => 'leverandor'])) ?>"><b><?= (int)$c['lev'] ?></b><span><?= t('Hos leverandør (RMA)') ?></span></a>
  <a class="tile" href="<?= h(url('retur', ['stage' => 'apne'])) ?>"><b><?= (int)$c['gamle'] ?></b><span><?= t('Åpne over 30 dager') ?></span></a>
  <a class="tile" href="<?= h(url('retur', ['stage' => 'lukket'])) ?>"><b><?= (int)$c['lukket90'] ?></b><span><?= t('Lukket siste 90 dager') ?></span></a>
</div>

<div class="cardhead">
  <nav class="seg" aria-label="<?= h(t('Status')) ?>">
<?php foreach ($tabs as $k => $label): ?>
    <a href="<?= h(url('retur', ['stage' => $k] + $keep)) ?>" class="<?= $f['stage'] === $k ? 'on' : '' ?>"><?= h($label) ?></a>
<?php endforeach; ?>
  </nav>
  <div class="bar">
    <a class="btn" href="<?= h(url('eksport', ['type' => 'retur', 'stage' => $f['stage']] + $keep)) ?>"><?= t('Eksporter CSV') ?></a>
    <?php if (can('tekniker')): ?><a class="btn primary" href="<?= h(url('retur_ny')) ?>"><?= t('Ny retur') ?></a><?php endif; ?>
  </div>
</div>

<form class="card filters" method="get" action="index.php">
  <input type="hidden" name="p" value="retur">
  <input type="hidden" name="stage" value="<?= h($f['stage']) ?>">
  <label><?= t('Kunde') ?> <?= select('kunde', $custs, $f['kunde'] ?? '', t('Alle kunder')) ?></label>
  <label><?= t('Årsak') ?> <?= select('reason', tl(RETURN_REASONS), $f['reason'], t('Alle årsaker')) ?></label>
  <label><?= t('Utfall') ?> <?= select('outcome', tl(RETURN_OUTCOMES), $f['outcome'], t('Alle utfall')) ?></label>
  <label><?= t('Tekst') ?> <input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="<?= h(t('Serienr, RMA-nr, leverandør, kunde')) ?>"></label>
  <div class="bar"><button type="submit" class="primary"><?= t('Filtrer') ?></button><a class="btn" href="<?= h(url('retur', ['stage' => $f['stage']])) ?>"><?= t('Nullstill') ?></a></div>
</form>

<div class="card">
<?php if (!$rows): ?>
  <p class="empty"><?= $f['stage'] === 'apne' && !$keep ? t('Ingen åpne retursaker.') : t('Ingen retursaker passer filteret.') ?></p>
<?php else: ?>
  <div class="scroll"><table class="list">
  <thead><tr><th><?= t('Sak') ?></th><th><?= t('Mottatt') ?></th><th><?= t('Enhet') ?></th><th><?= t('Fra kunde / site') ?></th><th><?= t('Årsak') ?></th><th><?= t('Status') ?></th><th><?= t('RMA-nr') ?></th><th class="r"><?= t('Dager') ?></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
  <tr>
    <td><a href="<?= h(url('retur_sak', ['id' => $r['id']])) ?>">#<?= (int)$r['id'] ?></a></td>
    <td class="nowrap"><?= h(fmt_date($r['opened_date'])) ?></td>
    <td><a class="mono" href="<?= h(url('enhet', ['id' => $r['device_id']])) ?>"><?= h($r['serial']) ?></a> <span class="muted"><?= h(t($r['type']) . ' ' . $r['model']) ?></span>
      <?php if ($r['replaced_by_serial']): ?><div class="muted small"><?= t('Erstattet av') ?> <a class="mono" href="<?= h(url('enhet', ['id' => $r['replaced_by']])) ?>"><?= h($r['replaced_by_serial']) ?></a></div><?php endif; ?></td>
    <td><?php if ($r['customer_id']): ?><a href="<?= h(url('kunde', ['id' => $r['customer_id']])) ?>"><?= h($r['cust_number'] . ' ' . $r['customer']) ?></a><?= $r['site'] ? ' <span class="muted">/</span> ' . h($r['site']) : '' ?><?php else: ?><span class="muted"><?= t('Lager') ?></span><?php endif; ?></td>
    <td><?= h(tv(RETURN_REASONS, $r['reason'])) ?></td>
    <td class="nowrap"><?= return_stage_tag($r) ?></td>
    <td class="mono"><?= h($r['rma_number']) ?><?= $r['vendor'] !== '' ? ' <span class="muted">' . h($r['vendor']) . '</span>' : '' ?></td>
    <td class="r<?= $r['stage'] !== 'lukket' && $r['days'] > 30 ? ' warnnum' : '' ?>"><?= (int)$r['days'] ?></td>
  </tr>
<?php endforeach; ?>
  </tbody></table></div>
  <?php if (count($rows) === 500): ?><p class="muted small"><?= t('Viser de 500 nyeste. Bruk filteret eller eksporter for alle.') ?></p><?php endif; ?>
<?php endif; ?>
</div>
<?php page_foot();

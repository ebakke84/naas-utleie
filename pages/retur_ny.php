<?php
// Ny retur: ta én eller flere enheter ut av drift (fra kunde eller lager). Enheter velges fra site/enhet, eller skannes inn.
$ids = array_values(array_unique(array_filter(array_map('intval', (array)($_REQUEST['devices'] ?? [])))));
$from = (int)($_REQUEST['fra'] ?? 0);
$scan = (string)($_POST['scan'] ?? '');
$f = ['reason' => '', 'condition' => 'ukjent', 'to' => 'kontroll', 'rma_number' => '', 'vendor' => '', 'notes' => '', 'date' => today()];
$errs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f = return_post() + ['date' => post('date')];
    // Skannede serienumre legges til listen
    $missing = [];
    foreach (preg_split('/[\s,;]+/', strtoupper($scan), -1, PREG_SPLIT_NO_EMPTY) as $sn) {
        $id = qv('SELECT id FROM devices WHERE serial = ?', [$sn]);
        if ($id) $ids[] = (int)$id; else $missing[] = $sn;
    }
    $ids = array_values(array_unique($ids));
    if ($missing) $errs[] = t('Fant ikke serienummer: %s', implode(', ', $missing));
}
if (count($ids) > 500) { flash(t('Maks 500 enheter om gangen.'), 'err'); redirect(url('retur')); }
$devices = $ids ? q(DEVICE_LIST_SQL . ' WHERE d.id IN (' . implode(',', $ids) . ') ORDER BY t.sort, m.name, d.serial') : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errs) {
    if (!$devices) $errs[] = t('Velg eller skann minst én enhet.');
    elseif (!valid_date($f['date'])) $errs[] = t('Ugyldig dato.');
    elseif ($f['date'] > today()) $errs[] = t('Returdatoen kan ikke være fram i tid.');
    if (!$errs) {
        $db = db();
        $db->beginTransaction();
        $made = [];
        foreach ($devices as $d) {
            [$rid, $e] = return_open((int)$d['id'], $f['date'], $f['to'], $f);
            if ($e) $errs[] = $e; else $made[] = $rid;
        }
        if ($errs) $db->rollBack();
        else {
            $db->commit();
            $n = count($made);
            flash($n === 1 ? t('Retursak #%1$d er opprettet for %2$s.', $made[0], $devices[0]['serial']) : t('%d retursaker er opprettet.', $n));
            redirect($n === 1 ? url('retur_sak', ['id' => $made[0]]) : url('retur'));
        }
    }
}
$back = $from ? url('site', ['id' => $from]) : (count($ids) === 1 ? url('enhet', ['id' => $ids[0]]) : url('retur'));

page_head(t('Ny retur'), 'retur');
?>
<div class="crumb"><a href="<?= h(url('retur')) ?>"><?= t('Retur') ?></a> / <?= t('Ny retur') ?></div>
<form class="card" method="post" action="<?= h(url('retur_ny')) ?>">
  <h2><?= h(count($devices) === 1 ? t('Retur av %s', $devices[0]['serial']) : ($devices ? t('Retur av %d enheter', count($devices)) : t('Ny retur'))) ?></h2>
  <p class="muted small"><?= t('Enheten tas ut av drift og får en retursak. Står den hos en kunde, avsluttes plasseringen på siten. Saken følges opp under %s til den er kontrollert, sendt til leverandør eller kassert.', a(url('retur'), t('Retur'))) ?></p>
  <?= csrf_field() ?>
  <?php foreach ($ids as $i): ?><input type="hidden" name="devices[]" value="<?= $i ?>"><?php endforeach; ?>
  <?php if ($from): ?><input type="hidden" name="fra" value="<?= $from ?>"><?php endif; ?>
  <?php if ($errs): ?><div class="flash err"><?= implode('<br>', array_map('h', $errs)) ?></div><?php endif; ?>
  <div class="grid">
    <label><?= t('Dato mottatt') ?> <input type="date" name="date" value="<?= h($f['date']) ?>" max="<?= h(today()) ?>" required></label>
    <?php return_fields($f); ?>
    <label class="wide"><?= t('Skann eller lim inn serienumre') ?><?= $devices ? ' ' . h(t('(i tillegg til listen under)')) : '' ?>
      <textarea class="scanbox" name="scan" rows="<?= $devices ? 2 : 5 ?>" placeholder="<?= h(t('Ett serienummer per linje')) ?>" spellcheck="false"><?= h($scan) ?></textarea></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit"><?= t('Opprett retur') ?></button><a class="btn" href="<?= h($back) ?>"><?= t('Avbryt') ?></a></div>
</form>
<?php if ($devices): ?>
<h2><?= t('Enheter i returen') ?></h2>
<div class="card"><?php device_table($devices, ['kunde', 'status']); ?></div>
<?php endif; ?>
<?php page_foot();

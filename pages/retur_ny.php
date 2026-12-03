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
    if ($missing) $errs[] = 'Fant ikke serienummer: ' . implode(', ', $missing);
}
if (count($ids) > 500) { flash('Maks 500 enheter om gangen.', 'err'); redirect(url('retur')); }
$devices = $ids ? q(DEVICE_LIST_SQL . ' WHERE d.id IN (' . implode(',', $ids) . ') ORDER BY t.sort, m.name, d.serial') : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errs) {
    if (!$devices) $errs[] = 'Velg eller skann minst én enhet.';
    elseif (!valid_date($f['date'])) $errs[] = 'Ugyldig dato.';
    elseif ($f['date'] > today()) $errs[] = 'Returdatoen kan ikke være fram i tid.';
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
            flash($n === 1 ? 'Retursak #' . $made[0] . ' er opprettet for ' . $devices[0]['serial'] . '.' : $n . ' retursaker er opprettet.');
            redirect($n === 1 ? url('retur_sak', ['id' => $made[0]]) : url('retur'));
        }
    }
}
$back = $from ? url('site', ['id' => $from]) : (count($ids) === 1 ? url('enhet', ['id' => $ids[0]]) : url('retur'));

page_head('Ny retur', 'retur');
?>
<div class="crumb"><a href="<?= h(url('retur')) ?>">Retur</a> / Ny retur</div>
<form class="card" method="post" action="<?= h(url('retur_ny')) ?>">
  <h2><?= count($devices) === 1 ? 'Retur av ' . h($devices[0]['serial']) : ($devices ? 'Retur av ' . count($devices) . ' enheter' : 'Ny retur') ?></h2>
  <p class="muted small">Enheten tas ut av drift og får en retursak. Står den hos en kunde, avsluttes plasseringen på siten. Saken følges opp under <a href="<?= h(url('retur')) ?>">Retur</a> til den er kontrollert, sendt til leverandør eller kassert.</p>
  <?= csrf_field() ?>
  <?php foreach ($ids as $i): ?><input type="hidden" name="devices[]" value="<?= $i ?>"><?php endforeach; ?>
  <?php if ($from): ?><input type="hidden" name="fra" value="<?= $from ?>"><?php endif; ?>
  <?php if ($errs): ?><div class="flash err"><?= implode('<br>', array_map('h', $errs)) ?></div><?php endif; ?>
  <div class="grid">
    <label>Dato mottatt <input type="date" name="date" value="<?= h($f['date']) ?>" max="<?= h(today()) ?>" required></label>
    <?php return_fields($f); ?>
    <label class="wide">Skann eller lim inn serienumre<?= $devices ? ' (i tillegg til listen under)' : '' ?>
      <textarea class="scanbox" name="scan" rows="<?= $devices ? 2 : 5 ?>" placeholder="Ett serienummer per linje" spellcheck="false"><?= h($scan) ?></textarea></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit">Opprett retur</button><a class="btn" href="<?= h($back) ?>">Avbryt</a></div>
</form>
<?php if ($devices): ?>
<h2>Enheter i returen</h2>
<div class="card"><?php device_table($devices, ['kunde', 'status']); ?></div>
<?php endif; ?>
<?php page_foot();

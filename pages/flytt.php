<?php
// Flytt én eller flere enheter til en site (fra annen site eller fra lager). Retur og RMA går via retur_ny.
$ids = array_values(array_unique(array_filter(array_map('intval', (array)($_REQUEST['devices'] ?? [])))));
$from = (int)($_REQUEST['fra'] ?? 0);
$back = $from ? url('site', ['id' => $from]) : (count($ids) === 1 ? url('enhet', ['id' => $ids[0]]) : url('utstyr'));
if (!$ids) { flash(t('Velg minst én enhet.'), 'warn'); redirect($back); }
if (count($ids) > 500) { flash(t('Maks 500 enheter om gangen.'), 'err'); redirect($back); }

$in = implode(',', $ids);
$devices = q(DEVICE_LIST_SQL . " WHERE d.id IN ($in) ORDER BY t.sort, m.name, d.serial");
$blocked = array_filter($devices, fn($d) => !in_array($d['status'], ['utplassert', 'lager'], true));
if ($blocked) {
    flash(t('Kan ikke flyttes fordi de er i retur eller utrangert: %s. Avslutt retursaken først.', implode(', ', array_column($blocked, 'serial'))), 'warn');
    redirect($back);
}
$sites = site_options();
$f = ['status' => 'utplassert', 'site_id' => '', 'date' => today(), 'comment' => ''];
$errs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($f) as $k) $f[$k] = post($k);
    $f['status'] = 'utplassert';
    if (!isset($sites[$f['site_id']])) $errs[] = t('Velg site.');
    elseif (!valid_date($f['date'])) $errs[] = t('Ugyldig dato.');
    elseif ($f['date'] > date('Y-m-d', strtotime('+1 year'))) $errs[] = t('Datoen er for langt fram i tid.');
    if (!$errs) {
        $db = db();
        $db->beginTransaction();
        foreach ($devices as $d) {
            $e = device_place((int)$d['id'], $f['status'], $f['site_id'] !== '' ? (int)$f['site_id'] : null, $f['date'], $f['comment']);
            if ($e) $errs[] = $d['serial'] . ': ' . $e;
        }
        if ($errs) { $db->rollBack(); }
        else {
            $db->commit();
            $n = count($devices);
            flash($n === 1 ? t('%1$s er flyttet til %2$s.', $devices[0]['serial'], $sites[$f['site_id']]) : t('%1$d enheter er flyttet til %2$s.', $n, $sites[$f['site_id']]));
            redirect($f['status'] === 'utplassert' ? url('site', ['id' => $f['site_id']]) : ($n === 1 ? url('enhet', ['id' => $devices[0]['id']]) : ($from ? url('site', ['id' => $from]) : url('lager'))));
        }
    }
}
page_head(t('Flytt utstyr'), 'utstyr');
?>
<form class="card" method="post" action="<?= h(url('flytt')) ?>">
  <h2><?= h(count($devices) === 1 ? t('Flytt %s', $devices[0]['serial']) : t('Flytt %d enheter', count($devices))) ?></h2>
  <?= csrf_field() ?>
  <?php foreach ($ids as $i): ?><input type="hidden" name="devices[]" value="<?= $i ?>"><?php endforeach; ?>
  <?php if ($from): ?><input type="hidden" name="fra" value="<?= $from ?>"><?php endif; ?>
  <?php if ($errs): ?><div class="flash err"><?= implode('<br>', array_map('h', $errs)) ?></div><?php endif; ?>
  <div class="grid">
    <label class="wide"><?= t('Til site') ?> <?= select('site_id', $sites, $f['site_id'], t('Velg kunde og site')) ?></label>
    <label><?= t('Dato') ?> <input type="date" name="date" value="<?= h($f['date']) ?>" required></label>
    <label class="wide"><?= t('Kommentar (f.eks. «Flyttet fra 2. til 3. etasje» eller «Defekt PoE-port»)') ?> <input name="comment" value="<?= h($f['comment']) ?>" maxlength="500"></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit"><?= t('Flytt') ?></button><a class="btn" href="<?= h($back) ?>"><?= t('Avbryt') ?></a></div>
  <p class="muted small"><?= t('Skal utstyret tilbake fra kunden (til lager, kontroll, RMA eller kassering)? Bruk %s i stedet, så får det en retursak med historikk.', '<a href="' . h(url('retur_ny', ['devices' => $ids, 'fra' => $from ?: null])) . '">' . h(t('Retur')) . '</a>') ?></p>
</form>
<h2><?= t('Enheter som flyttes') ?></h2>
<div class="card"><?php device_table($devices, ['kunde', 'status']); ?></div>
<?php page_foot();

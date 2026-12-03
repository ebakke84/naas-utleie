<?php
// Flytt én eller flere enheter til en site (fra annen site eller fra lager). Retur og RMA går via retur_ny.
$ids = array_values(array_unique(array_filter(array_map('intval', (array)($_REQUEST['devices'] ?? [])))));
$from = (int)($_REQUEST['fra'] ?? 0);
$back = $from ? url('site', ['id' => $from]) : (count($ids) === 1 ? url('enhet', ['id' => $ids[0]]) : url('utstyr'));
if (!$ids) { flash('Velg minst én enhet.', 'warn'); redirect($back); }
if (count($ids) > 500) { flash('Maks 500 enheter om gangen.', 'err'); redirect($back); }

$in = implode(',', $ids);
$devices = q(DEVICE_LIST_SQL . " WHERE d.id IN ($in) ORDER BY t.sort, m.name, d.serial");
$blocked = array_filter($devices, fn($d) => !in_array($d['status'], ['utplassert', 'lager'], true));
if ($blocked) {
    flash('Kan ikke flyttes fordi de er i retur eller utrangert: ' . implode(', ', array_column($blocked, 'serial')) . '. Avslutt retursaken først.', 'warn');
    redirect($back);
}
$sites = site_options();
$f = ['status' => 'utplassert', 'site_id' => '', 'date' => today(), 'comment' => ''];
$errs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($f) as $k) $f[$k] = post($k);
    $f['status'] = 'utplassert';
    if (!isset($sites[$f['site_id']])) $errs[] = 'Velg site.';
    elseif (!valid_date($f['date'])) $errs[] = 'Ugyldig dato.';
    elseif ($f['date'] > date('Y-m-d', strtotime('+1 year'))) $errs[] = 'Datoen er for langt fram i tid.';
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
            $what = $f['status'] === 'utplassert' ? 'flyttet til ' . $sites[$f['site_id']] : 'satt til «' . DEVICE_STATUS[$f['status']] . '»';
            flash(($n === 1 ? $devices[0]['serial'] . ' er ' : $n . ' enheter er ') . $what . '.');
            redirect($f['status'] === 'utplassert' ? url('site', ['id' => $f['site_id']]) : ($n === 1 ? url('enhet', ['id' => $devices[0]['id']]) : ($from ? url('site', ['id' => $from]) : url('lager'))));
        }
    }
}
page_head('Flytt utstyr', 'utstyr');
?>
<form class="card" method="post" action="<?= h(url('flytt')) ?>">
  <h2><?= count($devices) === 1 ? 'Flytt ' . h($devices[0]['serial']) : 'Flytt ' . count($devices) . ' enheter' ?></h2>
  <?= csrf_field() ?>
  <?php foreach ($ids as $i): ?><input type="hidden" name="devices[]" value="<?= $i ?>"><?php endforeach; ?>
  <?php if ($from): ?><input type="hidden" name="fra" value="<?= $from ?>"><?php endif; ?>
  <?php if ($errs): ?><div class="flash err"><?= implode('<br>', array_map('h', $errs)) ?></div><?php endif; ?>
  <div class="grid">
    <label class="wide">Til site <?= select('site_id', $sites, $f['site_id'], 'Velg kunde og site') ?></label>
    <label>Dato <input type="date" name="date" value="<?= h($f['date']) ?>" required></label>
    <label class="wide">Kommentar (f.eks. «Flyttet fra 2. til 3. etasje» eller «Defekt PoE-port») <input name="comment" value="<?= h($f['comment']) ?>" maxlength="500"></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit">Flytt</button><a class="btn" href="<?= h($back) ?>">Avbryt</a></div>
  <p class="muted small">Skal utstyret tilbake fra kunden (til lager, kontroll, RMA eller kassering)? Bruk <a href="<?= h(url('retur_ny', ['devices' => $ids, 'fra' => $from ?: null])) ?>">Retur</a> i stedet, så får det en retursak med historikk.</p>
</form>
<h2>Enheter som flyttes</h2>
<div class="card"><?php device_table($devices, ['kunde', 'status']); ?></div>
<?php page_foot();

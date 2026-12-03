<?php
// Legg utstyr fra lager ut på en site
$sid = (int)($_REQUEST['site'] ?? 0);
$s = q1("SELECT s.*, c.number, c.name AS customer FROM sites s JOIN customers c ON c.id = s.customer_id WHERE s.id = ? AND s.active = 1 AND c.status = 'aktiv'", [$sid]);
if (!$s) { flash('Siten finnes ikke eller er avsluttet.', 'err'); redirect(url('kunder')); }
$f = ['date' => today(), 'comment' => ''];
$errs = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f['date'] = post('date'); $f['comment'] = post('comment');
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['devices'] ?? [])))));
    if (!$ids) $errs[] = 'Velg minst én enhet.';
    elseif (!valid_date($f['date'])) $errs[] = 'Ugyldig dato.';
    if (!$errs) {
        $db = db();
        $db->beginTransaction();
        foreach ($ids as $i) {
            $serial = qv("SELECT serial FROM devices WHERE id = ? AND status = 'lager'", [$i]);
            $e = $serial === false ? 'er ikke på lager lenger' : device_place($i, 'utplassert', $sid, $f['date'], $f['comment']);
            if ($e) $errs[] = ($serial ?: '#' . $i) . ': ' . $e;
        }
        if ($errs) $db->rollBack();
        else {
            $db->commit();
            flash(count($ids) . (count($ids) === 1 ? ' enhet' : ' enheter') . ' lagt ut på ' . $s['name'] . '.');
            redirect(url('site', ['id' => $sid]));
        }
    }
}
$type = (int)get('type');
$stock = q(DEVICE_LIST_SQL . " WHERE d.status = 'lager'" . ($type ? ' AND t.id = ' . $type : '') . ' ORDER BY t.sort, m.name, d.serial');
$types = [];
foreach (q('SELECT id, name FROM device_types ORDER BY sort, name') as $t) $types[$t['id']] = $t['name'];
page_head('Legg til utstyr', 'kunder', $s['number'] . ' ' . $s['customer'] . ' / ' . $s['name']);
?>
<div class="crumb"><a href="<?= h(url('kunder')) ?>">Kunder</a> / <a href="<?= h(url('kunde', ['id' => $s['customer_id']])) ?>"><?= h($s['number'] . ' ' . $s['customer']) ?></a> / <a href="<?= h(url('site', ['id' => $sid])) ?>"><?= h($s['name']) ?></a></div>
<form class="bar" method="get" action="index.php">
  <input type="hidden" name="p" value="utplasser"><input type="hidden" name="site" value="<?= $sid ?>">
  <?= select('type', $types, $type ?: '', 'Alle typer') ?><button type="submit">Vis</button>
  <a class="btn" href="<?= h(url('enhet_ny', ['site' => $sid])) ?>">Registrer nytt utstyr rett hit</a>
</form>
<form method="post" action="<?= h(url('utplasser', ['site' => $sid])) ?>">
  <?= csrf_field() ?>
  <?php if ($errs): ?><div class="flash err"><?= implode('<br>', array_map('h', $errs)) ?></div><?php endif; ?>
  <div class="card"><?php device_table($stock, ['velg'], 'Ingen enheter på lager.'); ?></div>
  <?php if ($stock): ?>
  <div class="card">
    <div class="grid">
      <label>Startdato <input type="date" name="date" value="<?= h($f['date']) ?>" required></label>
      <label class="wide">Kommentar <input name="comment" value="<?= h($f['comment']) ?>" maxlength="500"></label>
    </div>
    <div class="form-actions"><button class="primary" type="submit">Legg ut valgte på <?= h($s['name']) ?></button><a class="btn" href="<?= h(url('site', ['id' => $sid])) ?>">Avbryt</a></div>
  </div>
  <?php endif; ?>
</form>
<?php page_foot();

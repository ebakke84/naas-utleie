<?php
// Legg utstyr fra lager ut på en site. Tre måter som kan kombineres:
//  1) antall per modell (plukker de som har ligget lengst på lager først)
//  2) skann eller lim inn serienumre
//  3) kryss av enkeltenheter i lagerlisten
$sid = (int)($_REQUEST['site'] ?? 0);
$s = q1("SELECT s.*, c.number, c.name AS customer FROM sites s JOIN customers c ON c.id = s.customer_id WHERE s.id = ? AND s.active = 1 AND c.status = 'aktiv'", [$sid]);
if (!$s) { flash(t('Siten finnes ikke eller er avsluttet.'), 'err'); redirect(url('kunder')); }

$f = ['date' => today(), 'comment' => '', 'scan' => '', 'qty' => []];
$errs = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f['date'] = post('date'); $f['comment'] = post('comment'); $f['scan'] = post('scan');
    $f['qty'] = array_filter(array_map('intval', (array)($_POST['qty'] ?? [])), fn($n) => $n > 0);
    $ids = array_map('intval', (array)($_POST['devices'] ?? []));

    // 2) Skannede / innlimte serienumre
    foreach (preg_split('/[\s,;]+/', strtoupper($f['scan']), -1, PREG_SPLIT_NO_EMPTY) as $serial) {
        $d = q1('SELECT id, status FROM devices WHERE serial = ?', [$serial]);
        if (!$d) $errs[] = t('%s: finnes ikke i registeret (registrer den først)', $serial);
        elseif ($d['status'] !== 'lager') $errs[] = t('%1$s: er ikke på lager (%2$s)', $serial, tv(DEVICE_STATUS, $d['status']));
        else $ids[] = (int)$d['id'];
    }
    $ids = array_values(array_unique(array_filter($ids)));

    // 1) Antall per modell – eldste på lager først, og ikke de som allerede er valgt
    foreach ($f['qty'] as $mid => $n) {
        $not = $ids ? ' AND id NOT IN (' . implode(',', $ids) . ')' : '';
        $pick = array_column(q("SELECT id FROM devices WHERE status = 'lager' AND model_id = ?$not ORDER BY since, id LIMIT " . (int)$n, [(int)$mid]), 'id');
        if (count($pick) < $n) {
            $name = qv('SELECT name FROM models WHERE id = ?', [(int)$mid]) ?: '#' . (int)$mid;
            $errs[] = t('%1$s: ba om %2$d, men bare %3$d ledig på lager', $name, $n, count($pick));
        }
        $ids = array_merge($ids, array_map('intval', $pick));
    }

    if (!$ids && !$errs) $errs[] = t('Velg minst én enhet.');
    if (!valid_date($f['date'])) $errs[] = t('Ugyldig dato.');
    if (!$errs) {
        $db = db();
        $db->beginTransaction();
        foreach ($ids as $i) {
            $serial = qv("SELECT serial FROM devices WHERE id = ? AND status = 'lager'", [$i]);
            $e = $serial === false ? t('er ikke på lager lenger') : device_place($i, 'utplassert', $sid, $f['date'], $f['comment']);
            if ($e) $errs[] = ($serial ?: '#' . $i) . ': ' . $e;
        }
        if ($errs) $db->rollBack();
        else {
            $db->commit();
            $serials = array_column(q('SELECT serial FROM devices WHERE id IN (' . implode(',', $ids) . ') ORDER BY serial'), 'serial');
            flash(tn(count($ids), '%1$d enhet lagt ut på %2$s: %3$s', '%1$d enheter lagt ut på %2$s: %3$s', $s['name'], implode(', ', $serials)));
            redirect(url('site', ['id' => $sid]));
        }
    }
}

$byModel = q("SELECT m.id, m.vendor, m.name, m.sku, t.name AS type, COUNT(d.id) AS n
    FROM devices d JOIN models m ON m.id = d.model_id JOIN device_types t ON t.id = m.type_id
    WHERE d.status = 'lager' GROUP BY m.id ORDER BY t.sort, m.vendor, m.name");
$stock = q(DEVICE_LIST_SQL . " WHERE d.status = 'lager' ORDER BY t.sort, m.name, d.since, d.serial");
$checked = array_flip(array_map('intval', (array)($_POST['devices'] ?? [])));

page_head(t('Legg til utstyr'), 'kunder', $s['number'] . ' ' . $s['customer'] . ' / ' . $s['name']);
?>
<div class="crumb"><a href="<?= h(url('kunder')) ?>"><?= t('Kunder') ?></a> / <a href="<?= h(url('kunde', ['id' => $s['customer_id']])) ?>"><?= h($s['number'] . ' ' . $s['customer']) ?></a> / <a href="<?= h(url('site', ['id' => $sid])) ?>"><?= h($s['name']) ?></a> / <?= t('Legg til utstyr') ?></div>
<?php if ($errs): ?><div class="flash err"><?= implode('<br>', array_map('h', $errs)) ?></div><?php endif; ?>
<?php if (!$stock): ?>
<div class="card">
  <p class="empty"><?= t('Ingen enheter på lager.') ?><br>
  <?= t('%1$s i stedet, eller %2$s først.', a(url('enhet_ny', ['site' => $sid]), t('Registrer utstyret rett på %s', $s['name'])), a(url('enhet_ny'), t('fyll opp lageret'))) ?></p>
</div>
<?php else: ?>
<form method="post" action="<?= h(url('utplasser', ['site' => $sid])) ?>">
  <?= csrf_field() ?>
  <div class="card">
    <h2><?= t('Plukk fra lager') ?></h2>
    <p class="muted small"><?= t('Skriv antall per modell, så plukkes de som har ligget lengst på lager. Eller skann/lim inn serienumrene på boksene du tar med. Begge kan brukes samtidig.') ?></p>
    <table class="list admin"><thead><tr><th><?= t('Type') ?></th><th><?= t('Modell') ?></th><th class="r"><?= t('På lager') ?></th><th class="r"><?= t('Antall') ?></th></tr></thead><tbody>
<?php foreach ($byModel as $m): ?>
      <tr>
        <td><?= h(t($m['type'])) ?></td>
        <td><?= h(trim($m['vendor'] . ' ' . $m['name'])) ?> <span class="muted mono small"><?= h($m['sku']) ?></span></td>
        <td class="r"><?= (int)$m['n'] ?></td>
        <td class="r"><input class="tiny" type="number" name="qty[<?= (int)$m['id'] ?>]" min="0" max="<?= (int)$m['n'] ?>" value="<?= h((string)($f['qty'][$m['id']] ?? '')) ?>" placeholder="0" aria-label="<?= h(t('Antall %s', $m['name'])) ?>"></td>
      </tr>
<?php endforeach; ?>
    </tbody></table>
    <label class="scanbox"><?= t('Skann eller lim inn serienumre (ett per linje, eller med mellomrom/komma)') ?>
      <textarea name="scan" rows="3" class="mono" autocomplete="off"><?= h($f['scan']) ?></textarea></label>
    <div class="grid">
      <label><?= t('Startdato') ?> <input type="date" name="date" value="<?= h($f['date']) ?>" required></label>
      <label class="wide"><?= t('Kommentar') ?> <input name="comment" value="<?= h($f['comment']) ?>" maxlength="500"></label>
    </div>
    <div class="form-actions"><button class="primary" type="submit"><?= h(t('Legg ut på %s', $s['name'])) ?></button><a class="btn" href="<?= h(url('site', ['id' => $sid])) ?>"><?= t('Avbryt') ?></a></div>
  </div>
  <details class="card"<?= $checked ? ' open' : '' ?>>
    <summary><?= h(t('Eller velg enkeltenheter (%d på lager)', count($stock))) ?></summary>
    <input type="search" class="filterbox" data-filter="#lagerliste" placeholder="<?= h(t('Filtrer på serienr, MAC eller modell')) ?>" aria-label="<?= h(t('Filtrer lagerlisten')) ?>">
    <div id="lagerliste"><?php device_table($stock, ['velg']); ?></div>
    <div class="form-actions"><button class="primary" type="submit"><?= h(t('Legg ut valgte på %s', $s['name'])) ?></button></div>
  </details>
</form>
<?php endif; ?>
<?php page_foot();

<?php
// Legg utstyr fra lager ut på en site. Tre måter som kan kombineres:
//  1) antall per modell (plukker de som har ligget lengst på lager først)
//  2) skann eller lim inn serienumre
//  3) kryss av enkeltenheter i lagerlisten
$sid = (int)($_REQUEST['site'] ?? 0);
$s = q1("SELECT s.*, c.number, c.name AS customer FROM sites s JOIN customers c ON c.id = s.customer_id WHERE s.id = ? AND s.active = 1 AND c.status = 'aktiv'", [$sid]);
if (!$s) { flash('Siten finnes ikke eller er avsluttet.', 'err'); redirect(url('kunder')); }

$f = ['date' => today(), 'comment' => '', 'scan' => '', 'qty' => []];
$errs = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f['date'] = post('date'); $f['comment'] = post('comment'); $f['scan'] = post('scan');
    $f['qty'] = array_filter(array_map('intval', (array)($_POST['qty'] ?? [])), fn($n) => $n > 0);
    $ids = array_map('intval', (array)($_POST['devices'] ?? []));

    // 2) Skannede / innlimte serienumre
    foreach (preg_split('/[\s,;]+/', strtoupper($f['scan']), -1, PREG_SPLIT_NO_EMPTY) as $serial) {
        $d = q1('SELECT id, status FROM devices WHERE serial = ?', [$serial]);
        if (!$d) $errs[] = $serial . ': finnes ikke i registeret (registrer den først)';
        elseif ($d['status'] !== 'lager') $errs[] = $serial . ': er ikke på lager (' . DEVICE_STATUS[$d['status']] . ')';
        else $ids[] = (int)$d['id'];
    }
    $ids = array_values(array_unique(array_filter($ids)));

    // 1) Antall per modell – eldste på lager først, og ikke de som allerede er valgt
    foreach ($f['qty'] as $mid => $n) {
        $not = $ids ? ' AND id NOT IN (' . implode(',', $ids) . ')' : '';
        $pick = array_column(q("SELECT id FROM devices WHERE status = 'lager' AND model_id = ?$not ORDER BY since, id LIMIT " . (int)$n, [(int)$mid]), 'id');
        if (count($pick) < $n) {
            $name = qv('SELECT name FROM models WHERE id = ?', [(int)$mid]) ?: '#' . (int)$mid;
            $errs[] = $name . ': ba om ' . $n . ', men bare ' . count($pick) . ' ledig på lager';
        }
        $ids = array_merge($ids, array_map('intval', $pick));
    }

    if (!$ids && !$errs) $errs[] = 'Velg minst én enhet.';
    if (!valid_date($f['date'])) $errs[] = 'Ugyldig dato.';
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
            $serials = array_column(q('SELECT serial FROM devices WHERE id IN (' . implode(',', $ids) . ') ORDER BY serial'), 'serial');
            flash(count($ids) . (count($ids) === 1 ? ' enhet' : ' enheter') . ' lagt ut på ' . $s['name'] . ': ' . implode(', ', $serials));
            redirect(url('site', ['id' => $sid]));
        }
    }
}

$byModel = q("SELECT m.id, m.vendor, m.name, m.sku, t.name AS type, COUNT(d.id) AS n
    FROM devices d JOIN models m ON m.id = d.model_id JOIN device_types t ON t.id = m.type_id
    WHERE d.status = 'lager' GROUP BY m.id ORDER BY t.sort, m.vendor, m.name");
$stock = q(DEVICE_LIST_SQL . " WHERE d.status = 'lager' ORDER BY t.sort, m.name, d.since, d.serial");
$checked = array_flip(array_map('intval', (array)($_POST['devices'] ?? [])));

page_head('Legg til utstyr', 'kunder', $s['number'] . ' ' . $s['customer'] . ' / ' . $s['name']);
?>
<div class="crumb"><a href="<?= h(url('kunder')) ?>">Kunder</a> / <a href="<?= h(url('kunde', ['id' => $s['customer_id']])) ?>"><?= h($s['number'] . ' ' . $s['customer']) ?></a> / <a href="<?= h(url('site', ['id' => $sid])) ?>"><?= h($s['name']) ?></a> / Legg til utstyr</div>
<?php if ($errs): ?><div class="flash err"><?= implode('<br>', array_map('h', $errs)) ?></div><?php endif; ?>
<?php if (!$stock): ?>
<div class="card">
  <p class="empty">Ingen enheter på lager.<br>
  <a href="<?= h(url('enhet_ny', ['site' => $sid])) ?>">Registrer utstyret rett på <?= h($s['name']) ?></a> i stedet, eller <a href="<?= h(url('enhet_ny')) ?>">fyll opp lageret</a> først.</p>
</div>
<?php else: ?>
<form method="post" action="<?= h(url('utplasser', ['site' => $sid])) ?>">
  <?= csrf_field() ?>
  <div class="card">
    <h2>Plukk fra lager</h2>
    <p class="muted small">Skriv antall per modell, så plukkes de som har ligget lengst på lager. Eller skann/lim inn serienumrene på boksene du tar med. Begge kan brukes samtidig.</p>
    <table class="list admin"><thead><tr><th>Type</th><th>Modell</th><th class="r">På lager</th><th class="r">Antall</th></tr></thead><tbody>
<?php foreach ($byModel as $m): ?>
      <tr>
        <td><?= h($m['type']) ?></td>
        <td><?= h(trim($m['vendor'] . ' ' . $m['name'])) ?> <span class="muted mono small"><?= h($m['sku']) ?></span></td>
        <td class="r"><?= (int)$m['n'] ?></td>
        <td class="r"><input class="tiny" type="number" name="qty[<?= (int)$m['id'] ?>]" min="0" max="<?= (int)$m['n'] ?>" value="<?= h((string)($f['qty'][$m['id']] ?? '')) ?>" placeholder="0" aria-label="Antall <?= h($m['name']) ?>"></td>
      </tr>
<?php endforeach; ?>
    </tbody></table>
    <label class="scanbox">Skann eller lim inn serienumre (ett per linje, eller med mellomrom/komma)
      <textarea name="scan" rows="3" class="mono" autocomplete="off"><?= h($f['scan']) ?></textarea></label>
    <div class="grid">
      <label>Startdato <input type="date" name="date" value="<?= h($f['date']) ?>" required></label>
      <label class="wide">Kommentar <input name="comment" value="<?= h($f['comment']) ?>" maxlength="500"></label>
    </div>
    <div class="form-actions"><button class="primary" type="submit">Legg ut på <?= h($s['name']) ?></button><a class="btn" href="<?= h(url('site', ['id' => $sid])) ?>">Avbryt</a></div>
  </div>
  <details class="card"<?= $checked ? ' open' : '' ?>>
    <summary>Eller velg enkeltenheter (<?= count($stock) ?> på lager)</summary>
    <input type="search" class="filterbox" data-filter="#lagerliste" placeholder="Filtrer på serienr, MAC eller modell" aria-label="Filtrer lagerlisten">
    <div id="lagerliste"><?php device_table($stock, ['velg']); ?></div>
    <div class="form-actions"><button class="primary" type="submit">Legg ut valgte på <?= h($s['name']) ?></button></div>
  </details>
</form>
<?php endif; ?>
<?php page_foot();

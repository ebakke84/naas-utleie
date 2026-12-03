<?php
// Kundeliste
$status = get('status', 'aktiv');
$qtxt = get('q');
$where = []; $args = [];
if (in_array($status, ['aktiv', 'avsluttet'], true)) { $where[] = 'c.status = ?'; $args[] = $status; }
if ($qtxt !== '') { $where[] = '(c.number LIKE ? OR c.name LIKE ? OR c.org_nr LIKE ?)'; array_push($args, "%$qtxt%", "%$qtxt%", "%$qtxt%"); }
$rows = q("SELECT c.*,
        (SELECT COUNT(*) FROM sites s WHERE s.customer_id = c.id AND s.active = 1) AS sites,
        (SELECT COUNT(*) FROM devices d JOIN sites s ON s.id = d.site_id WHERE s.customer_id = c.id AND d.status = 'utplassert') AS devices,
        (SELECT MIN(p.from_date) FROM placements p JOIN sites s ON s.id = p.site_id WHERE s.customer_id = c.id) AS first_date
    FROM customers c" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY c.number', $args);
page_head('Kunder', 'kunder');
?>
<div class="cardhead">
  <form class="bar" method="get" action="index.php">
    <input type="hidden" name="p" value="kunder">
    <?= select('status', ['aktiv' => 'Aktive', 'avsluttet' => 'Avsluttede', 'alle' => 'Alle'], $status) ?>
    <input type="search" name="q" value="<?= h($qtxt) ?>" placeholder="Kundenr, navn eller org.nr">
    <button type="submit">Filtrer</button>
  </form>
  <div class="bar">
    <a class="btn" href="<?= h(url('eksport', ['type' => 'kunder'])) ?>">Eksporter CSV</a>
    <?php if (can('tekniker')): ?><a class="btn primary" href="<?= h(url('kunde_rediger')) ?>">Ny kunde</a><?php endif; ?>
  </div>
</div>
<div class="card">
<?php if (!$rows): ?><p class="empty">Ingen kunder.</p><?php else: ?>
<div class="scroll"><table class="list">
<thead><tr><th>Kundenr</th><th>Navn</th><th>Kontakt</th><th class="r">Siter</th><th class="r">Enheter</th><th>Kunde siden</th><th>Status</th></tr></thead>
<tbody>
<?php foreach ($rows as $c): ?>
<tr>
  <td class="mono"><a href="<?= h(url('kunde', ['id' => $c['id']])) ?>"><?= h($c['number']) ?></a></td>
  <td><a href="<?= h(url('kunde', ['id' => $c['id']])) ?>"><?= h($c['name']) ?></a></td>
  <td class="muted"><?= h($c['contact_name']) ?></td>
  <td class="r"><?= (int)$c['sites'] ?></td>
  <td class="r"><?= (int)$c['devices'] ?></td>
  <td class="nowrap"><?= h(fmt_date($c['first_date'])) ?></td>
  <td><span class="tag <?= $c['status'] === 'aktiv' ? 'new' : '' ?>"><?= h(ucfirst($c['status'])) ?></span></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</div>
<?php page_foot();

<?php
// Globalt søk: kunder, siter og enheter
$qtxt = get('q');
$res = ['kunder' => [], 'siter' => [], 'enheter' => []];
if (mb_strlen($qtxt) >= 2) {
    $like = '%' . $qtxt . '%';
    $res['kunder'] = q('SELECT * FROM customers WHERE number LIKE ? OR name LIKE ? OR org_nr LIKE ? OR contact_name LIKE ? OR email LIKE ? ORDER BY status, number LIMIT 50', [$like, $like, $like, $like, $like]);
    $res['siter'] = q('SELECT s.*, c.number, c.name AS customer FROM sites s JOIN customers c ON c.id = s.customer_id
        WHERE s.name LIKE ? OR s.address LIKE ? OR s.city LIKE ? OR s.contact_name LIKE ? ORDER BY c.number, s.name LIMIT 50', [$like, $like, $like, $like]);
    $mac = preg_replace('/[^0-9a-f]/', '', strtolower($qtxt));
    $macLike = strlen($mac) >= 4 ? '%' . $mac . '%' : "\0";
    $res['enheter'] = q(DEVICE_LIST_SQL . " WHERE d.serial LIKE ? OR d.asset_tag LIKE ? OR replace(d.mac, ':', '') LIKE ? OR m.name LIKE ? OR m.sku LIKE ?
        ORDER BY d.status = 'utrangert', t.sort, d.serial LIMIT 200", [$like, $like, $macLike, $like, $like]);
    // Eksakt treff på kundenummer eller serienummer → rett dit
    $hits = count($res['kunder']) + count($res['siter']) + count($res['enheter']);
    if ($hits === 1 && count($res['kunder']) === 1 && $res['kunder'][0]['number'] === $qtxt) redirect(url('kunde', ['id' => $res['kunder'][0]['id']]));
    if ($hits === 1 && count($res['enheter']) === 1 && strcasecmp($res['enheter'][0]['serial'], $qtxt) === 0) redirect(url('enhet', ['id' => $res['enheter'][0]['id']]));
}
page_head(t('Søk'), 'sok', $qtxt !== '' ? t('Søk etter «%s»', $qtxt) : '');
?>
<form class="card bar" method="get" action="index.php">
  <input type="hidden" name="p" value="sok">
  <input type="search" name="q" value="<?= h($qtxt) ?>" placeholder="<?= h(t('Kundenr, kundenavn, site, adresse, serienr, MAC, modell')) ?>" autofocus>
  <button class="primary" type="submit"><?= t('Søk') ?></button>
</form>
<?php if (mb_strlen($qtxt) < 2): ?>
<p class="empty"><?= t('Skriv minst to tegn.') ?></p>
<?php elseif (!$res['kunder'] && !$res['siter'] && !$res['enheter']): ?>
<p class="empty"><?= h(t('Ingen treff på «%s».', $qtxt)) ?></p>
<?php else: ?>
<?php if ($res['kunder']): ?>
<h2><?= h(t('Kunder (%d)', count($res['kunder']))) ?></h2>
<div class="card"><table class="list"><tbody>
<?php foreach ($res['kunder'] as $c): ?>
  <tr><td class="mono"><a href="<?= h(url('kunde', ['id' => $c['id']])) ?>"><?= h($c['number']) ?></a></td><td><a href="<?= h(url('kunde', ['id' => $c['id']])) ?>"><?= h($c['name']) ?></a></td><td class="muted"><?= h($c['contact_name']) ?></td><td><?= $c['status'] === 'aktiv' ? '' : '<span class="tag">' . h(t('Avsluttet')) . '</span>' ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<?php if ($res['siter']): ?>
<h2><?= h(t('Siter (%d)', count($res['siter']))) ?></h2>
<div class="card"><table class="list"><tbody>
<?php foreach ($res['siter'] as $s): ?>
  <tr><td><a href="<?= h(url('site', ['id' => $s['id']])) ?>"><?= h($s['name']) ?></a></td><td><?= h($s['number'] . ' ' . $s['customer']) ?></td><td class="muted"><?= h(trim($s['address'] . ' ' . $s['city'])) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<?php if ($res['enheter']): ?>
<h2><?= h(t('Enheter (%d)', count($res['enheter']))) ?></h2>
<div class="card"><?php device_table($res['enheter'], ['kunde', 'status']); ?></div>
<?php endif; ?>
<?php endif; ?>
<?php page_foot();

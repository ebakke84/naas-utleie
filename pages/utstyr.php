<?php
// Alle enheter, med filtre
const PER_PAGE = 100;
$fType = (int)get('type'); $fModel = (int)get('modell'); $fStatus = get('status'); $fCust = (int)get('kunde'); $qtxt = get('q');
$where = []; $args = [];
if ($fType) { $where[] = 't.id = ?'; $args[] = $fType; }
if ($fModel) { $where[] = 'm.id = ?'; $args[] = $fModel; }
if (isset(DEVICE_STATUS[$fStatus])) { $where[] = 'd.status = ?'; $args[] = $fStatus; }
if ($fCust) { $where[] = 'c.id = ?'; $args[] = $fCust; }
if ($qtxt !== '') {
    $mac = preg_replace('/[^0-9a-f]/', '', strtolower($qtxt));
    $where[] = "(d.serial LIKE ? OR d.asset_tag LIKE ? OR m.name LIKE ? OR replace(d.mac, ':', '') LIKE ?)";
    array_push($args, "%$qtxt%", "%$qtxt%", "%$qtxt%", '%' . ($mac !== '' ? $mac : $qtxt) . '%');
}
$w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$total = (int)qv('SELECT COUNT(*) FROM devices d JOIN models m ON m.id = d.model_id JOIN device_types t ON t.id = m.type_id
    LEFT JOIN sites s ON s.id = d.site_id LEFT JOIN customers c ON c.id = s.customer_id' . $w, $args);
$page = max(1, (int)get('side', '1'));
$pages = max(1, (int)ceil($total / PER_PAGE));
$page = min($page, $pages);
$rows = q(DEVICE_LIST_SQL . $w . ' ORDER BY t.sort, m.name, d.serial LIMIT ' . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE), $args);

$types = [];
foreach (q('SELECT id, name FROM device_types ORDER BY sort, name') as $t) $types[$t['id']] = t($t['name']);
$custs = [];
foreach (q("SELECT id, number, name FROM customers ORDER BY number") as $c) $custs[$c['id']] = $c['number'] . ' ' . $c['name'];
$filter = ['type' => $fType ?: null, 'modell' => $fModel ?: null, 'status' => $fStatus ?: null, 'kunde' => $fCust ?: null, 'q' => $qtxt ?: null];

page_head(t('Utstyr'), 'utstyr');
?>
<form class="card filters" method="get" action="index.php">
  <input type="hidden" name="p" value="utstyr">
  <label><?= t('Type') ?> <?= select('type', $types, $fType ?: '', t('Alle typer')) ?></label>
  <label><?= t('Modell') ?> <?= select('modell', model_options(false), $fModel ?: '', t('Alle modeller')) ?></label>
  <label><?= t('Status') ?> <?= select('status', tl(DEVICE_STATUS), $fStatus, t('Alle statuser')) ?></label>
  <label><?= t('Kunde') ?> <?= select('kunde', $custs, $fCust ?: '', t('Alle kunder')) ?></label>
  <label><?= t('Tekst') ?> <input type="search" name="q" value="<?= h($qtxt) ?>" placeholder="<?= h(t('Serienr, MAC, modell')) ?>"></label>
  <div class="bar"><button type="submit" class="primary"><?= t('Filtrer') ?></button><a class="btn" href="<?= h(url('utstyr')) ?>"><?= t('Nullstill') ?></a></div>
</form>
<div class="cardhead">
  <h2><?= h(tn($total, '%d enhet', '%d enheter')) ?></h2>
  <div class="bar">
    <a class="btn" href="<?= h(url('levetid')) ?>"><?= t('Levetid') ?></a>
    <a class="btn" href="<?= h(url('eksport', ['type' => 'utstyr', 'type_id' => $fType ?: null] + array_filter($filter, fn($k) => $k !== 'type', ARRAY_FILTER_USE_KEY))) ?>"><?= t('Eksporter CSV') ?></a>
    <?php if (can('tekniker')): ?><a class="btn primary" href="<?= h(url('enhet_ny')) ?>"><?= t('Registrer utstyr') ?></a><?php endif; ?>
  </div>
</div>
<div class="card"><?php device_table($rows, ['kunde', 'status'], t('Ingen enheter passer filteret.')); ?></div>
<?php if ($pages > 1): ?>
<div class="pager">
  <?php if ($page > 1): ?><a class="btn small" href="<?= h(url('utstyr', array_filter($filter) + ['side' => $page - 1])) ?>"><?= t('← Forrige') ?></a><?php endif; ?>
  <span><?= h(t('Side %1$d av %2$d', $page, $pages)) ?></span>
  <?php if ($page < $pages): ?><a class="btn small" href="<?= h(url('utstyr', array_filter($filter) + ['side' => $page + 1])) ?>"><?= t('Neste →') ?></a><?php endif; ?>
</div>
<?php endif; ?>
<?php page_foot();

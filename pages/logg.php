<?php
// Revisjonslogg
const PER_PAGE = 100;
$qtxt = get('q'); $entity = get('entitet');
$where = []; $args = [];
if ($qtxt !== '') { $where[] = '(summary LIKE ? OR user_name LIKE ?)'; array_push($args, "%$qtxt%", "%$qtxt%"); }
if ($entity !== '') { $where[] = 'entity = ?'; $args[] = $entity; }
$w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$total = (int)qv('SELECT COUNT(*) FROM audit' . $w, $args);
$pages = max(1, (int)ceil($total / PER_PAGE));
$page = min(max(1, (int)get('side', '1')), $pages);
$rows = q('SELECT * FROM audit' . $w . ' ORDER BY id DESC LIMIT ' . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE), $args);
$entities = [];
foreach (q('SELECT DISTINCT entity FROM audit ORDER BY entity') as $e) $entities[$e['entity']] = t(ucfirst($e['entity']));
$link = fn(array $a) => url('logg', array_filter(['q' => $qtxt, 'entitet' => $entity]) + $a);
$href = function (array $a): string {
    $map = ['kunde' => 'kunde', 'site' => 'site', 'enhet' => 'enhet'];
    return isset($map[$a['entity']]) && $a['entity_id'] ? url($map[$a['entity']], ['id' => $a['entity_id']]) : '';
};
page_head(t('Revisjonslogg'), 'admin');
?>
<div class="crumb"><a href="<?= h(url('admin')) ?>"><?= t('Admin') ?></a> / <?= t('Revisjonslogg') ?></div>
<form class="card bar" method="get" action="index.php">
  <input type="hidden" name="p" value="logg">
  <?= select('entitet', $entities, $entity, t('Alt')) ?>
  <input type="search" name="q" value="<?= h($qtxt) ?>" placeholder="<?= h(t('Søk i hendelser eller bruker')) ?>">
  <button type="submit"><?= t('Filtrer') ?></button>
</form>
<div class="card">
<?php if (!$rows): ?><p class="empty"><?= t('Ingen hendelser.') ?></p><?php else: ?>
  <div class="scroll"><table class="list admin"><thead><tr><th><?= t('Tid') ?></th><th><?= t('Bruker') ?></th><th><?= t('Hva') ?></th><th><?= t('Hendelse') ?></th></tr></thead><tbody>
<?php foreach ($rows as $a): $d = $a['details'] !== '' ? json_decode($a['details'], true) : []; $hr = $href($a); ?>
  <tr>
    <td class="nowrap"><?= h(fmt_dt($a['ts'])) ?></td>
    <td><?= h($a['user_name']) ?></td>
    <td><span class="tag"><?= h(t($a['action'])) ?></span> <?= h(t($a['entity'])) ?></td>
    <td><?= $hr ? '<a href="' . h($hr) . '">' . h($a['summary']) . '</a>' : h($a['summary']) ?>
      <?php if ($d && $a['action'] === 'endre'): ?><div class="diff"><?php foreach ($d as $k => [$x, $y]): ?><?= h($k) ?>: <?= h((string)$x) ?> → <?= h((string)$y) ?><br><?php endforeach; ?></div><?php endif; ?></td>
  </tr>
<?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
</div>
<?php if ($pages > 1): ?>
<div class="pager">
  <?php if ($page > 1): ?><a class="btn small" href="<?= h($link(['side' => $page - 1])) ?>"><?= t('← Nyere') ?></a><?php endif; ?>
  <span><?= h(t('Side %1$d av %2$d', $page, $pages)) ?></span>
  <?php if ($page < $pages): ?><a class="btn small" href="<?= h($link(['side' => $page + 1])) ?>"><?= t('Eldre →') ?></a><?php endif; ?>
</div>
<?php endif; ?>
<?php page_foot();

<?php
// Levetid: hvor lenge utplassert utstyr har stått ute, med valgfri grense i år
$basis = get('basis', 'kunde');
if (!isset(AGE_BASIS[$basis])) $basis = 'kunde';
$years = (float)str_replace(',', '.', get('ar', '5'));
if ($years < 0 || $years > 50) $years = 5;
$fType = (int)get('type'); $fCust = (int)get('kunde');

$all = device_ages($basis, $fType, $fCust);
$rows = array_values(array_filter($all, fn($d) => $d['years'] >= $years));

// Fordeling per hele år (0–1, 1–2 … 7+)
$buckets = array_fill(0, 8, 0);
foreach ($all as $d) $buckets[min(7, (int)floor($d['years']))]++;
$maxB = max(1, max($buckets));

$types = [];
foreach (q('SELECT id, name FROM device_types ORDER BY sort, name') as $t) $types[$t['id']] = t($t['name']);
$custs = [];
foreach (q("SELECT id, number, name FROM customers WHERE status = 'aktiv' ORDER BY number") as $c) $custs[$c['id']] = $c['number'] . ' ' . $c['name'];
$keep = array_filter(['basis' => $basis !== 'kunde' ? $basis : null, 'type' => $fType ?: null, 'kunde' => $fCust ?: null]);
$yParam = rtrim(rtrim(number_format($years, 1, '.', ''), '0'), '.');
$yLabel = rtrim(rtrim(fmt_num($years, 1), '0'), ',.');

page_head(t('Levetid'), 'utstyr', t('Hvor lenge utstyret har stått ute hos kunden'));
?>
<div class="crumb"><a href="<?= h(url('utstyr')) ?>"><?= t('Utstyr') ?></a> / <?= t('Levetid') ?></div>
<form class="card filters" method="get" action="index.php">
  <input type="hidden" name="p" value="levetid">
  <label><?= t('Utplassert minst (år)') ?> <input type="number" name="ar" value="<?= h($yParam) ?>" min="0" max="50" step="0.5"></label>
  <label><?= t('Regn fra') ?> <?= select('basis', tl(AGE_BASIS), $basis) ?></label>
  <label><?= t('Type') ?> <?= select('type', $types, $fType ?: '', t('Alle typer')) ?></label>
  <label><?= t('Kunde') ?> <?= select('kunde', $custs, $fCust ?: '', t('Alle kunder')) ?></label>
  <div class="bar"><button type="submit" class="primary"><?= t('Vis') ?></button><a class="btn" href="<?= h(url('levetid')) ?>"><?= t('Nullstill') ?></a></div>
</form>

<div class="card">
  <div class="cardhead"><h2><?= h(t('Fordeling – %d utplasserte enheter', count($all))) ?></h2>
    <nav class="seg" aria-label="<?= h(t('Velg grense')) ?>">
<?php foreach ([1, 2, 3, 4, 5, 6, 7] as $y): ?>
      <a href="<?= h(url('levetid', ['ar' => $y] + $keep)) ?>" class="<?= $years == $y ? 'on' : '' ?>"><?= h(t('%d+ år', $y)) ?></a>
<?php endforeach; ?>
    </nav>
  </div>
  <div class="bars">
<?php foreach ($buckets as $i => $n): ?>
    <a class="barrow<?= $i >= $years ? ' hit' : '' ?>" href="<?= h(url('levetid', ['ar' => $i] + $keep)) ?>">
      <span class="lbl"><?= h($i === 7 ? t('%d+ år', 7) : t('%1$d–%2$d år', $i, $i + 1)) ?></span>
      <span class="track"><span class="fill w<?= (int)round($n / $maxB * 20) * 5 ?>"></span></span>
      <span class="num"><?= $n ?></span>
    </a>
<?php endforeach; ?>
  </div>
</div>

<form method="get" action="index.php">
<div class="cardhead">
  <h2><?= h(t('%1$d enheter utplassert i %2$s år eller mer', count($rows), $yLabel)) ?></h2>
  <div class="bar noprint">
    <a class="btn" href="<?= h(url('eksport', ['type' => 'levetid', 'ar' => $yParam, 'type_id' => $fType ?: null] + array_diff_key($keep, ['type' => 1]))) ?>"><?= t('Eksporter CSV') ?></a>
    <button type="button" data-print><?= t('Skriv ut') ?></button>
    <?php if (can('tekniker') && $rows): ?><button type="submit" name="p" value="retur_ny"><?= t('Retur valgte') ?></button><?php endif; ?>
  </div>
</div>
<div class="card">
<?php if (!$rows): ?><p class="empty"><?= t('Ingen utplasserte enheter har stått ute så lenge.') ?></p><?php else: ?>
  <input type="search" class="filterbox noprint" data-filter="#levetidliste" placeholder="<?= h(t('Filtrer på kunde, site, serienr eller modell')) ?>" aria-label="<?= h(t('Filtrer listen')) ?>">
  <div class="scroll" id="levetidliste"><table class="list">
  <thead><tr><?php if (can('tekniker')): ?><th class="chk noprint"><input type="checkbox" data-checkall aria-label="<?= h(t('Velg alle')) ?>"></th><?php endif; ?>
    <th><?= t('Kunde / site') ?></th><th><?= t('Type') ?></th><th><?= t('Modell') ?></th><th><?= t('Serienummer') ?></th><th><?= $basis === 'innkjopt' ? t('Innkjøpt') : t('Ute siden') ?></th><th class="r"><?= t('Tid') ?></th><th><?= t('Garanti') ?></th><?php if (can('tekniker')): ?><th class="noprint"></th><?php endif; ?></tr></thead><tbody>
<?php foreach ($rows as $d): ?>
  <tr>
    <?php if (can('tekniker')): ?><td class="chk noprint"><input type="checkbox" name="devices[]" value="<?= (int)$d['id'] ?>" aria-label="<?= h(t('Velg %s', $d['serial'])) ?>"></td><?php endif; ?>
    <td><a href="<?= h(url('kunde', ['id' => $d['customer_id']])) ?>"><?= h($d['cust_number'] . ' ' . $d['customer']) ?></a> <span class="muted">/</span> <a href="<?= h(url('site', ['id' => $d['site_id']])) ?>"><?= h($d['site']) ?></a></td>
    <td><?= h(t($d['type'])) ?></td>
    <td><?= h(trim($d['vendor'] . ' ' . $d['model'])) ?></td>
    <td class="mono"><a href="<?= h(url('enhet', ['id' => $d['id']])) ?>"><?= h($d['serial']) ?></a></td>
    <td class="nowrap"><?= h(fmt_date($d['start'])) ?></td>
    <td class="r nowrap"><span class="tag <?= $d['years'] >= 7 ? 'gone' : ($d['years'] >= 5 ? 'warn' : 'chg') ?>"><?= h(fmt_years($d['years'])) ?></span></td>
    <td class="nowrap"><?= $d['warranty_until'] ? h(fmt_date($d['warranty_until'])) . ($d['warranty_until'] < today() ? ' <span class="tag gone">' . h(t('Utløpt')) . '</span>' : '') : '<span class="muted">–</span>' ?></td>
    <?php if (can('tekniker')): ?><td class="noprint"><a class="btn small" href="<?= h(url('bytte', ['id' => $d['id']])) ?>"><?= t('Bytt') ?></a></td><?php endif; ?>
  </tr>
<?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
</div>
</form>
<p class="muted small"><?= t('Tid hos kunden: hvor lenge enheten har stått hos samme kunde uten opphold, også om den er flyttet mellom kundens siter. Tid på siten: siden siste flytting. Alder fra innkjøp: fra innkjøpsdato, eller registreringsdato om innkjøpsdato mangler.') ?></p>
<?php page_foot();

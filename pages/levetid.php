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
foreach (q('SELECT id, name FROM device_types ORDER BY sort, name') as $t) $types[$t['id']] = $t['name'];
$custs = [];
foreach (q("SELECT id, number, name FROM customers WHERE status = 'aktiv' ORDER BY number") as $c) $custs[$c['id']] = $c['number'] . ' ' . $c['name'];
$keep = array_filter(['basis' => $basis !== 'kunde' ? $basis : null, 'type' => $fType ?: null, 'kunde' => $fCust ?: null]);
$yLabel = rtrim(rtrim(number_format($years, 1, ',', ''), '0'), ',');

page_head('Levetid', 'utstyr', 'Hvor lenge utstyret har stått ute hos kunden');
?>
<div class="crumb"><a href="<?= h(url('utstyr')) ?>">Utstyr</a> / Levetid</div>
<form class="card filters" method="get" action="index.php">
  <input type="hidden" name="p" value="levetid">
  <label>Utplassert minst (år) <input type="number" name="ar" value="<?= h($yLabel) ?>" min="0" max="50" step="0.5"></label>
  <label>Regn fra <?= select('basis', AGE_BASIS, $basis) ?></label>
  <label>Type <?= select('type', $types, $fType ?: '', 'Alle typer') ?></label>
  <label>Kunde <?= select('kunde', $custs, $fCust ?: '', 'Alle kunder') ?></label>
  <div class="bar"><button type="submit" class="primary">Vis</button><a class="btn" href="<?= h(url('levetid')) ?>">Nullstill</a></div>
</form>

<div class="card">
  <div class="cardhead"><h2>Fordeling – <?= count($all) ?> utplasserte enheter</h2>
    <nav class="seg" aria-label="Velg grense">
<?php foreach ([1, 2, 3, 4, 5, 6, 7] as $y): ?>
      <a href="<?= h(url('levetid', ['ar' => $y] + $keep)) ?>" class="<?= $years == $y ? 'on' : '' ?>"><?= $y ?>+ år</a>
<?php endforeach; ?>
    </nav>
  </div>
  <div class="bars">
<?php foreach ($buckets as $i => $n): ?>
    <a class="barrow<?= $i >= $years ? ' hit' : '' ?>" href="<?= h(url('levetid', ['ar' => $i] + $keep)) ?>">
      <span class="lbl"><?= $i === 7 ? '7+ år' : $i . '–' . ($i + 1) . ' år' ?></span>
      <span class="track"><span class="fill w<?= (int)round($n / $maxB * 20) * 5 ?>"></span></span>
      <span class="num"><?= $n ?></span>
    </a>
<?php endforeach; ?>
  </div>
</div>

<form method="get" action="index.php">
<div class="cardhead">
  <h2><?= count($rows) ?> enheter utplassert i <?= h($yLabel) ?> år eller mer</h2>
  <div class="bar noprint">
    <a class="btn" href="<?= h(url('eksport', ['type' => 'levetid', 'ar' => $yLabel] + $keep)) ?>">Eksporter CSV</a>
    <button type="button" data-print>Skriv ut</button>
    <?php if (can('tekniker') && $rows): ?><button type="submit" name="p" value="retur_ny">Retur valgte</button><?php endif; ?>
  </div>
</div>
<div class="card">
<?php if (!$rows): ?><p class="empty">Ingen utplasserte enheter har stått ute så lenge.</p><?php else: ?>
  <input type="search" class="filterbox noprint" data-filter="#levetidliste" placeholder="Filtrer på kunde, site, serienr eller modell" aria-label="Filtrer listen">
  <div class="scroll" id="levetidliste"><table class="list">
  <thead><tr><?php if (can('tekniker')): ?><th class="chk noprint"><input type="checkbox" data-checkall aria-label="Velg alle"></th><?php endif; ?>
    <th>Kunde / site</th><th>Type</th><th>Modell</th><th>Serienummer</th><th><?= $basis === 'innkjopt' ? 'Innkjøpt' : 'Ute siden' ?></th><th class="r">Tid</th><th>Garanti</th><?php if (can('tekniker')): ?><th class="noprint"></th><?php endif; ?></tr></thead><tbody>
<?php foreach ($rows as $d): ?>
  <tr>
    <?php if (can('tekniker')): ?><td class="chk noprint"><input type="checkbox" name="devices[]" value="<?= (int)$d['id'] ?>" aria-label="Velg <?= h($d['serial']) ?>"></td><?php endif; ?>
    <td><a href="<?= h(url('kunde', ['id' => $d['customer_id']])) ?>"><?= h($d['cust_number'] . ' ' . $d['customer']) ?></a> <span class="muted">/</span> <a href="<?= h(url('site', ['id' => $d['site_id']])) ?>"><?= h($d['site']) ?></a></td>
    <td><?= h($d['type']) ?></td>
    <td><?= h(trim($d['vendor'] . ' ' . $d['model'])) ?></td>
    <td class="mono"><a href="<?= h(url('enhet', ['id' => $d['id']])) ?>"><?= h($d['serial']) ?></a></td>
    <td class="nowrap"><?= h(fmt_date($d['start'])) ?></td>
    <td class="r nowrap"><span class="tag <?= $d['years'] >= 7 ? 'gone' : ($d['years'] >= 5 ? 'warn' : 'chg') ?>"><?= h(fmt_years($d['years'])) ?></span></td>
    <td class="nowrap"><?= $d['warranty_until'] ? h(fmt_date($d['warranty_until'])) . ($d['warranty_until'] < today() ? ' <span class="tag gone">Utløpt</span>' : '') : '<span class="muted">–</span>' ?></td>
    <?php if (can('tekniker')): ?><td class="noprint"><a class="btn small" href="<?= h(url('bytte', ['id' => $d['id']])) ?>">Bytt</a></td><?php endif; ?>
  </tr>
<?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
</div>
</form>
<p class="muted small">Tid hos kunden: hvor lenge enheten har stått hos samme kunde uten opphold, også om den er flyttet mellom kundens siter. Tid på siten: siden siste flytting. Alder fra innkjøp: fra innkjøpsdato, eller registreringsdato om innkjøpsdato mangler.</p>
<?php page_foot();

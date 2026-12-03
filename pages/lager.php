<?php
// Lagerstatus: alt som ikke er utplassert
$sum = q("SELECT t.name AS type, m.id, m.vendor, m.name, m.sku,
        SUM(d.status = 'lager') AS lager, SUM(d.status IN ('kontroll','rma')) AS rma, SUM(d.status = 'utplassert') AS ute
    FROM models m JOIN device_types t ON t.id = m.type_id LEFT JOIN devices d ON d.model_id = m.id
    GROUP BY m.id HAVING COUNT(d.id) > 0 OR m.active = 1 ORDER BY t.sort, m.vendor, m.name");
$stock = q(DEVICE_LIST_SQL . " WHERE d.status = 'lager' ORDER BY t.sort, m.name, d.serial");
$kontroll = (int)qv("SELECT COUNT(*) FROM devices WHERE status = 'kontroll'");
$rma = (int)qv("SELECT COUNT(*) FROM devices WHERE status = 'rma'");
page_head('Lager', 'lager');
?>
<div class="tiles">
  <div class="tile"><b><?= array_sum(array_column($sum, 'lager')) ?></b><span>På lager</span></div>
  <a class="tile" href="<?= h(url('retur', ['stage' => 'kontroll'])) ?>"><b><?= $kontroll ?></b><span>Til kontroll</span></a>
  <a class="tile" href="<?= h(url('retur', ['stage' => 'leverandor'])) ?>"><b><?= $rma ?></b><span>Hos leverandør (RMA)</span></a>
  <div class="tile"><b><?= array_sum(array_column($sum, 'ute')) ?></b><span>Utplassert</span></div>
</div>
<?php if (can('tekniker')): ?>
<div class="card">
  <div class="cardhead">
    <h2>Vareregister</h2>
    <a class="btn primary" href="<?= h(url('enhet_ny')) ?>">Registrer varer på lager</a>
  </div>
  <p class="muted small">Registrer for eksempel 50 brannmurer på lager ved varemottak (lim inn serienumre fra pakkseddelen, eller importer CSV under Admin). Når utstyr skal ut til en kunde, velg siten under og plukk antall eller skann serienumre. Det er valgfritt: utstyr kan også registreres rett på en site uten å gå via lager.</p>
  <form class="row" method="get" action="index.php">
    <input type="hidden" name="p" value="utplasser">
    <?= select('site', site_options(), '', 'Velg kunde og site å plukke til', 'required') ?>
    <button type="submit">Plukk fra lager</button>
  </form>
</div>
<?php endif; ?>
<div class="card">
  <div class="cardhead"><h2>Per modell</h2></div>
<?php if (!$sum): ?><p class="empty">Ingen modeller registrert. Legg til modeller under Admin.</p><?php else: ?>
  <table class="list admin"><thead><tr><th>Type</th><th>Modell</th><th>SKU</th><th class="r">På lager</th><th class="r">I retur</th><th class="r">Utplassert</th></tr></thead><tbody>
<?php foreach ($sum as $m): ?>
  <tr>
    <td><?= h($m['type']) ?></td>
    <td><a href="<?= h(url('utstyr', ['modell' => $m['id']])) ?>"><?= h(trim($m['vendor'] . ' ' . $m['name'])) ?></a></td>
    <td class="mono muted"><?= h($m['sku']) ?></td>
    <td class="r"><?= (int)$m['lager'] ? '<b>' . (int)$m['lager'] . '</b>' : '<span class="muted">0</span>' ?></td>
    <td class="r"><?= (int)$m['rma'] ?></td>
    <td class="r"><?= (int)$m['ute'] ?></td>
  </tr>
<?php endforeach; ?>
  </tbody></table>
<?php endif; ?>
</div>
<form method="get" action="index.php">
<div class="cardhead"><h2>Enheter på lager</h2><?php if (can('tekniker') && $stock): ?><div class="bar"><button type="submit" name="p" value="flytt">Utplasser valgte</button><button type="submit" name="p" value="retur_ny">Til kontroll / kasser valgte</button></div><?php endif; ?></div>
<div class="card">
  <?php if ($stock): ?><input type="search" class="filterbox" data-filter="#lagerliste" placeholder="Filtrer på serienr, MAC eller modell" aria-label="Filtrer lagerlisten"><?php endif; ?>
  <div id="lagerliste"><?php device_table($stock, can('tekniker') ? ['velg', 'status'] : ['status'], 'Lageret er tomt.'); ?></div>
</div>
</form>
<p class="muted small">Enheter som er i retur (til kontroll eller hos leverandør) vises under <a href="<?= h(url('retur')) ?>">Retur</a>, og kommer tilbake hit når de er kontrollert OK eller reparert.</p>
<?php page_foot();

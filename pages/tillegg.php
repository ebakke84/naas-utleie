<?php
// Tillegg i avtaleperioden: beregn nedskrivning og månedspris for utstyr som kommer til underveis, og lagre det på avtalen
$k = q1('SELECT k.*, c.number, c.name AS customer FROM contracts k JOIN customers c ON c.id = k.customer_id WHERE k.id = ?', [(int)get('avtale')]);
if (!$k) { http_response_code(404); exit(t('Fant ikke avtalen.')); }
$kid = (int)$k['id'];
$back = url('kunde', ['id' => $k['customer_id']]) . '#avtaler';
$until = contract_until($k);

$f = ['model_id' => 0, 'qty' => 1, 'unit_cost' => null, 'markup' => 0.0, 'start_date' => max(today(), $k['start_date']), 'notes' => ''];
$err = null;
$r = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('a') === 'slett') {
        $old = q1('SELECT * FROM contract_additions WHERE id = ? AND contract_id = ?', [(int)post('id'), $kid]);
        if ($old) {
            exec_sql('DELETE FROM contract_additions WHERE id = ?', [$old['id']]);
            audit('slett', 'tillegg', (int)$old['id'], 'Slettet tillegg på avtale for ' . $k['number'], $old, null);
            flash(t('Tillegget er slettet.'));
        }
        redirect($back);
    }
    $f = ['model_id' => (int)post('model_id'), 'qty' => (int)post('qty'), 'unit_cost' => num_or_null(post('unit_cost')),
          'markup' => num_or_null(post('markup')) ?? 0.0, 'start_date' => post('start_date'), 'notes' => post('notes')];
    $err = addition_validate($f, $k);
    if (!$err) {
        $r = addition_calc($f['qty'], $f['unit_cost'], $f['months'], $f['markup']);
        if (post('a') === 'lagre') {
            $row = $f + ['monthly_price' => $r['monthly']];
            exec_sql('INSERT INTO contract_additions(contract_id, model_id, qty, unit_cost, markup, start_date, months, monthly_price, notes) VALUES(?,?,?,?,?,?,?,?,?)',
                [$kid, $f['model_id'], $f['qty'], $f['unit_cost'], $f['markup'], $f['start_date'], $f['months'], $r['monthly'], $f['notes']]);
            audit('opprett', 'tillegg', (int)db()->lastInsertId(), 'Tillegg på avtale for ' . $k['number'], null, $row);
            flash(t('Tillegget er lagret på avtalen.'));
            redirect($back);
        }
    }
}
$dec = fn(?float $v): string => $v === null ? '' : str_replace('.', ',', (string)$v);

page_head(t('Tillegg i avtaleperioden'), 'kunder', $k['number'] . ' ' . $k['customer']);
?>
<div class="crumb"><a href="<?= h(url('kunder')) ?>"><?= t('Kunder') ?></a> / <a href="<?= h($back) ?>"><?= h($k['number'] . ' ' . $k['customer']) ?></a> / <?= t('Tillegg i avtaleperioden') ?></div>
<?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
<form class="card" method="post" action="<?= h(url('tillegg', ['avtale' => $kid])) ?>">
  <h2><?= t('Beregn månedspris for nytt utstyr') ?></h2>
  <p class="muted small"><?= h($k['name']) ?>: <?= h(fmt_date($k['start_date'])) ?> – <?= $until ? h(fmt_date((new DateTimeImmutable($until))->modify('-1 day')->format('Y-m-d'))) : h(t('uten bindingstid')) ?>.
    <?= t('Kostprisen fordeles likt på de hele månedene som er igjen, så utstyret er nedskrevet til 0 når avtalen går ut.') ?></p>
  <?= csrf_field() ?>
  <div class="grid">
    <label><?= t('Modell') ?> <?= select('model_id', model_options(), $f['model_id'] ?: '', t('Velg modell'), 'required') ?></label>
    <label><?= t('Antall') ?> <input type="number" name="qty" min="1" max="10000" value="<?= (int)$f['qty'] ?>" required></label>
    <label><?= t('Innkjøpspris per stk (kr)') ?> <input name="unit_cost" value="<?= h($dec($f['unit_cost'])) ?>" inputmode="decimal" required></label>
    <label><?= t('Påslag (%)') ?> <input name="markup" value="<?= h($dec($f['markup'])) ?>" inputmode="decimal"></label>
    <label><?= t('Startdato') ?> <input type="date" name="start_date" value="<?= h($f['start_date']) ?>" required></label>
    <label class="wide"><?= t('Notat') ?> <input name="notes" value="<?= h($f['notes']) ?>" maxlength="500"></label>
  </div>
  <div class="form-actions">
    <button class="<?= $r ? '' : 'primary' ?>" type="submit" name="a" value="beregn"><?= t('Beregn') ?></button>
    <?php if ($r): ?><button class="primary" type="submit" name="a" value="lagre"><?= t('Lagre på avtalen') ?></button><?php endif; ?>
    <a class="btn" href="<?= h($back) ?>"><?= t('Avbryt') ?></a>
  </div>
</form>
<?php if ($r): ?>
<div class="tiles">
  <div class="tile"><b><?= h(fmt_price((float)$r['monthly'])) ?></b><span><?= h(t('per måned (%1$d stk à %2$s)', $f['qty'], fmt_price((float)$r['unit_price']))) ?></span></div>
  <div class="tile"><b><?= (int)$f['months'] ?></b><span><?= t('hele måneder igjen') ?></span></div>
  <div class="tile"><b><?= h(fmt_price($r['cost'])) ?></b><span><?= t('innkjøp totalt') ?></span></div>
  <div class="tile"><b><?= h(fmt_price((float)$r['total'])) ?></b><span><?= t('betalt av kunden i perioden') ?></span></div>
</div>
<div class="card">
  <h2><?= t('Nedskrivning') ?></h2>
  <p class="muted small"><?= t('Restverdien er det som gjenstår av innkjøpet hvis kunden avslutter før tiden. Månedsprisen er rundet opp til hel krone per stk.') ?></p>
  <table class="list admin"><thead><tr><th><?= t('Måned') ?></th><th><?= t('Fra') ?></th><th class="r"><?= t('Nedskrivning') ?></th><th class="r"><?= t('Restverdi ved månedens slutt') ?></th></tr></thead><tbody>
<?php for ($m = 1; $m <= $f['months']; $m++): ?>
  <tr><td><?= $m ?></td><td class="nowrap"><?= h(fmt_date(add_months($f['start_date'], $m - 1))) ?></td><td class="r"><?= h(fmt_price($r['depreciation'])) ?></td><td class="r"><?= h(fmt_price(addition_book_value($r['cost'], $f['months'], $m))) ?></td></tr>
<?php endfor; ?>
  </tbody></table>
</div>
<?php endif; ?>
<?php page_foot();

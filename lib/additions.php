<?php
// NaaS Utleie – tillegg: utstyr som kommer til underveis i en avtale og nedskrives over månedene som er igjen
declare(strict_types=1);

/** Første dag etter avtaleperioden: dagen etter avsluttet dato hvis den er satt, ellers når bindingstiden er ute. Null uten binding. */
function contract_until(array $k): ?string {
    if (!empty($k['end_date'])) return (new DateTimeImmutable($k['end_date']))->modify('+1 day')->format('Y-m-d');
    if ((int)$k['months'] < 1) return null;
    return (new DateTimeImmutable($k['start_date']))->modify('+' . (int)$k['months'] . ' months')->format('Y-m-d');
}

/**
 * Lineær nedskrivning til 0 over $months. Prisen rundes opp til hel krone per stk,
 * så summen av månedsprisene aldri blir lavere enn kostprisen pluss påslag.
 */
function addition_calc(int $qty, float $unitCost, int $months, float $markup): array {
    $unit = (int)ceil(round($unitCost * (1 + $markup / 100) / $months, 6));
    $cost = $qty * $unitCost;
    return ['cost' => $cost, 'depreciation' => $cost / $months, 'unit_price' => $unit, 'monthly' => $unit * $qty, 'total' => $unit * $qty * $months];
}

/** Restverdi etter $elapsed hele måneder. */
function addition_book_value(float $cost, int $months, int $elapsed): float {
    return $cost * (1 - min(max($elapsed, 0), $months) / $months);
}

/** Valider skjemaet mot avtalen og sett $f['months']. Returnerer feilmelding eller null. */
function addition_validate(array &$f, array $contract): ?string {
    $until = contract_until($contract);
    if ($until === null) return t('Avtalen har ingen bindingstid å fordele kostnaden over.');
    if (!q1('SELECT id FROM models WHERE id = ?', [$f['model_id']])) return t('Velg modell.');
    if ($f['qty'] < 1 || $f['qty'] > 10000) return t('Ugyldig antall.');
    if ($f['unit_cost'] === null || $f['unit_cost'] <= 0) return t('Skriv innkjøpspris per stk.');
    if ($f['markup'] < 0 || $f['markup'] > 1000) return t('Ugyldig påslag.');
    if (!valid_date($f['start_date'])) return t('Ugyldig startdato.');
    if ($f['start_date'] < $contract['start_date']) return t('Startdatoen kan ikke være før avtalen startet (%s).', fmt_date($contract['start_date']));
    $f['months'] = $f['start_date'] < $until ? months_between($f['start_date'], $until) : 0;
    if ($f['months'] < 1) return t('Det er mindre enn én hel måned igjen av avtalen på denne datoen.');
    return null;
}

/** Samme dag $n måneder senere, eller siste dag i måneden når dagen ikke finnes (31. januar + 1 = 28./29. februar). */
function add_months(string $date, int $n): string {
    $d = new DateTimeImmutable($date);
    $first = $d->modify('first day of this month')->modify("+$n months");
    return $first->setDate((int)$first->format('Y'), (int)$first->format('n'), min((int)$d->format('j'), (int)$first->format('t')))->format('Y-m-d');
}

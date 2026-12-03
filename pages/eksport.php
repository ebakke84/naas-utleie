<?php
// CSV-eksport, UTF-8 med BOM. Norsk: semikolon og desimalkomma (norsk Excel). Engelsk: komma og desimalpunktum.
$type = get('type');

function csv_dec(float $v, int $d): string { return lang() === 'en' ? number_format($v, $d, '.', '') : number_format($v, $d, ',', ''); }

function csv_out(string $name, array $head, iterable $rows): never {
    $sep = lang() === 'en' ? ',' : ';';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . t($name) . '-' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, $head, $sep, '"', '');
    foreach ($rows as $r) {
        // Hindre formel-injeksjon i Excel
        $r = array_map(fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v, array_values($r));
        fputcsv($o, $r, $sep, '"', '');
    }
    fclose($o);
    exit;
}

if ($type === 'kunder') {
    audit('eksport', 'kunde', null, 'Eksporterte kundeliste');
    csv_out('kunder', tl(['Kundenr', 'Navn', 'Org.nr', 'Kontaktperson', 'E-post', 'Telefon', 'Status', 'Aktive siter', 'Enheter utplassert']),
        q("SELECT c.number, c.name, c.org_nr, c.contact_name, c.email, c.phone, c.status,
            (SELECT COUNT(*) FROM sites s WHERE s.customer_id = c.id AND s.active = 1),
            (SELECT COUNT(*) FROM devices d JOIN sites s ON s.id = d.site_id WHERE s.customer_id = c.id AND d.status = 'utplassert')
           FROM customers c ORDER BY c.number"));
}

if ($type === 'utstyr') {
    $where = []; $args = [];
    if ($v = (int)get('kunde')) { $where[] = 'c.id = ?'; $args[] = $v; }
    if ($v = (int)get('site')) { $where[] = 's.id = ?'; $args[] = $v; }
    if ($v = (int)get('type_id')) { $where[] = 't.id = ?'; $args[] = $v; }
    if ($v = (int)get('modell')) { $where[] = 'm.id = ?'; $args[] = $v; }
    if (isset(DEVICE_STATUS[get('status')])) { $where[] = 'd.status = ?'; $args[] = get('status'); }
    if (($v = get('q')) !== '') { $where[] = '(d.serial LIKE ? OR m.name LIKE ? OR d.mac LIKE ?)'; array_push($args, "%$v%", "%$v%", "%$v%"); }
    $rows = q("SELECT c.number, c.name AS customer, s.name AS site, s.address, s.city, t.name AS type, m.vendor, m.name AS model, m.sku,
            d.serial, d.mac, d.asset_tag, d.status, d.since, d.purchased_on, d.warranty_until, m.monthly_price
        FROM devices d JOIN models m ON m.id = d.model_id JOIN device_types t ON t.id = m.type_id
        LEFT JOIN sites s ON s.id = d.site_id LEFT JOIN customers c ON c.id = s.customer_id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY c.number, s.name, t.sort, m.name, d.serial', $args);
    foreach ($rows as &$r) {
        $r['status'] = tv(DEVICE_STATUS, $r['status']);
        $r['type'] = t($r['type']);
        $r['monthly_price'] = $r['monthly_price'] === null ? '' : csv_dec((float)$r['monthly_price'], 2);
    }
    unset($r);
    audit('eksport', 'enhet', null, 'Eksporterte ' . count($rows) . ' enheter');
    csv_out('utstyr', tl(['Kundenr', 'Kunde', 'Site', 'Adresse', 'Sted', 'Type', 'Produsent', 'Modell', 'SKU', 'Serienummer', 'MAC', 'Inventarnr',
        'Status', 'Siden', 'Innkjøpt', 'Garanti til', 'Pris/mnd']), $rows);
}

if ($type === 'retur') {
    $rows = return_list(['stage' => get('stage', 'alle'), 'kunde' => (int)get('kunde'), 'reason' => get('reason'), 'outcome' => get('outcome'), 'q' => get('q')], 100000);
    audit('eksport', 'retur', null, 'Eksporterte ' . count($rows) . ' retursaker');
    csv_out('retur', tl(['Sak', 'Mottatt', 'Serienummer', 'MAC', 'Type', 'Produsent', 'Modell', 'Kundenr', 'Kunde', 'Site', 'Årsak', 'Tilstand', 'Status',
        'Leverandør', 'RMA-nr', 'Sendt', 'Lukket', 'Utfall', 'Erstattet av (hos kunde)', 'Erstatning fra leverandør', 'Dager', 'Notater']),
        array_map(fn($r) => [$r['id'], $r['opened_date'], $r['serial'], $r['mac'], t($r['type']), $r['model_vendor'], $r['model'], $r['cust_number'], $r['customer'], $r['site'],
            tv(RETURN_REASONS, $r['reason']), tv(RETURN_CONDITIONS, $r['condition']), tv(RETURN_STAGES, $r['stage']),
            $r['vendor'], $r['rma_number'], $r['sent_date'], $r['closed_date'], $r['outcome'] ? tv(RETURN_OUTCOMES, $r['outcome']) : '', $r['replaced_by_serial'], $r['vendor_replacement_serial'],
            $r['days'], $r['notes']], $rows));
}

if ($type === 'levetid') {
    $basis = isset(AGE_BASIS[get('basis')]) ? get('basis') : 'kunde';
    $min = (float)str_replace(',', '.', get('ar', '0'));
    $rows = array_filter(device_ages($basis, (int)get('type_id'), (int)get('kunde')), fn($d) => $d['years'] >= $min);
    audit('eksport', 'enhet', null, 'Eksporterte levetid (' . count($rows) . ' enheter, minst ' . $min . ' år)');
    csv_out('levetid', tl(['Kundenr', 'Kunde', 'Site', 'Type', 'Produsent', 'Modell', 'Serienummer', 'MAC', t('%s fra', t(AGE_BASIS[$basis])), 'År', 'Innkjøpt', 'Garanti til']),
        array_map(fn($d) => [$d['cust_number'], $d['customer'], $d['site'], t($d['type']), $d['vendor'], $d['model'], $d['serial'], $d['mac'], $d['start'],
            csv_dec($d['years'], 1), $d['purchased_on'], $d['warranty_until']], $rows));
}

if ($type === 'historikk' && can('admin')) {
    audit('eksport', 'plassering', null, 'Eksporterte full historikk');
    csv_out('historikk', tl(['Serienummer', 'Type', 'Modell', 'Status', 'Kundenr', 'Kunde', 'Site', 'Fra', 'Til', 'Utført av', 'Kommentar']),
        array_map(fn($r) => [$r['serial'], t($r['type']), $r['model'], tv(DEVICE_STATUS, $r['status']), $r['number'], $r['customer'], $r['site'], $r['from_date'], $r['to_date'], $r['user'], t($r['comment'])],
        q('SELECT d.serial, t.name AS type, m.name AS model, p.status, c.number, c.name AS customer, s.name AS site, p.from_date, p.to_date, u.name AS user, p.comment
           FROM placements p JOIN devices d ON d.id = p.device_id JOIN models m ON m.id = d.model_id JOIN device_types t ON t.id = m.type_id
           LEFT JOIN sites s ON s.id = p.site_id LEFT JOIN customers c ON c.id = s.customer_id LEFT JOIN users u ON u.id = p.user_id
           ORDER BY d.serial, p.from_date, p.id')));
}

http_response_code(400);
exit(t('Ukjent eksport.'));

<?php
// NaaS Utleie – eneste inngang. Alle sider ligger i pages/ og nås via ?p=<side>.
declare(strict_types=1);
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/devices.php';
require __DIR__ . '/lib/returns.php';
require __DIR__ . '/lib/additions.php';
require __DIR__ . '/lib/system.php';

// Side => minste rolle som kreves
const PAGES = [
    'login'      => null,
    'logout'     => null,
    'oversikt'   => 'les',
    'sok'        => 'les',
    'kunder'     => 'les',
    'kunde'      => 'les',
    'kunde_rediger' => 'tekniker',
    'avtale_rediger' => 'tekniker',
    'tillegg'    => 'tekniker',
    'site'       => 'les',
    'site_rediger' => 'tekniker',
    'utstyr'     => 'les',
    'enhet'      => 'les',
    'enhet_ny'   => 'tekniker',
    'enhet_rediger' => 'tekniker',
    'flytt'      => 'tekniker',
    'utplasser'  => 'tekniker',
    'lager'      => 'les',
    'retur'      => 'les',
    'retur_sak'  => 'les',
    'retur_ny'   => 'tekniker',
    'bytte'      => 'tekniker',
    'levetid'    => 'les',
    'eksport'    => 'les',
    'profil'     => 'les',
    'admin'      => 'admin',
    'modeller'   => 'admin',
    'brukere'    => 'admin',
    'import'     => 'admin',
    'logg'       => 'admin',
    'system'     => 'admin',
];

$p = get('p', 'oversikt');
if (!array_key_exists($p, PAGES)) { http_response_code(404); $p = 'oversikt'; }

if (PAGES[$p] !== null) {
    if (!current_user()) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_METHOD'] === 'GET' ? ($_SERVER['REQUEST_URI'] ?? '') : '';
        redirect(url('login'));
    }
    require_role(PAGES[$p]);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_check();

require __DIR__ . '/pages/' . $p . '.php';

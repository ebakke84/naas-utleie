// NaaS Utleie – all JavaScript ligger her (ingen inline-skript, slik at CSP kan være streng)

// Bekreftelse før skjema sendes (data-confirm="Tekst")
document.addEventListener('submit', (e) => {
  const msg = e.target.dataset.confirm;
  if (msg && !window.confirm(msg)) e.preventDefault();
});

// «Velg alle» i tabeller med avkrysning
document.addEventListener('change', (e) => {
  const all = e.target.closest('[data-checkall]');
  if (!all) return;
  all.closest('table').querySelectorAll('tbody input[type=checkbox]').forEach((c) => { c.checked = all.checked; });
});

// Utskrift
document.addEventListener('click', (e) => {
  if (e.target.closest('[data-print]')) window.print();
});

// Hent inn: vis/skjul site-valg avhengig av status
const statusSel = document.getElementById('newstatus');
if (statusSel) {
  const sync = () => {
    const row = document.getElementById('siterow');
    if (row) row.hidden = statusSel.value !== 'utplassert';
  };
  statusSel.addEventListener('change', sync);
  sync();
}

// Lys/mørk-bryter (samme oppførsel som UniFi Spec og UniFi Billing)
const themeBtn = document.getElementById('theme');
if (themeBtn) {
  themeBtn.addEventListener('click', () => {
    const r = document.documentElement;
    const dark = r.dataset.theme ? r.dataset.theme === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches;
    r.dataset.theme = dark ? 'light' : 'dark';
    try { localStorage.setItem('naas-theme', r.dataset.theme); } catch (e) {}
  });
}

// Filtrer rader i en tabell mens man skriver (data-filter="#id-på-beholder")
document.querySelectorAll('[data-filter]').forEach((input) => {
  const box = document.querySelector(input.dataset.filter);
  if (!box) return;
  input.addEventListener('input', () => {
    const q = input.value.toLowerCase().replace(/[:\-.]/g, '');
    box.querySelectorAll('tbody tr').forEach((tr) => {
      tr.hidden = q !== '' && !tr.textContent.toLowerCase().replace(/[:\-.]/g, '').includes(q);
    });
  });
});

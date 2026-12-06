// NaaS Utleie – all JavaScript ligger her (ingen inline-skript, slik at CSP kan være streng)

// Bekreftelse før skjema sendes (data-confirm="Tekst")
document.addEventListener('submit', (e) => {
  const msg = (e.submitter && e.submitter.dataset.confirm) || e.target.dataset.confirm;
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

// Retur: vis RMA-felter bare når enheten går rett til leverandør
const retTo = document.getElementById('retto');
if (retTo) {
  const sync = () => document.querySelectorAll('.rmafield').forEach((el) => { el.hidden = retTo.value !== 'rma'; });
  retTo.addEventListener('change', sync);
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

// Modellfelt: vis type/produsent bare når det skrevne navnet ikke finnes i modellisten (da læres modellen)
document.querySelectorAll('input[data-model]').forEach((input) => {
  const box = document.querySelector(`[data-newmodel="${input.name}"]`);
  const list = document.getElementById('modelslist');
  if (!box || !list) return;
  const norm = (v) => v.trim().replace(/\s+/g, ' ').toLowerCase();
  const known = new Set();
  list.querySelectorAll('option').forEach((o) => {
    known.add(norm(o.value));
    // Modellnavnet uten produsent matcher også, som på serveren
    const parts = o.value.trim().split(' ');
    if (parts.length > 1) known.add(norm(parts.slice(1).join(' ')));
  });
  const sync = () => { const v = norm(input.value); box.hidden = v === '' || known.has(v); };
  input.addEventListener('input', sync);
  sync();
});

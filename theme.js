// Lastes i <head> før siden tegnes, så valgt lys/mørk-modus ikke blinker
try { const t = localStorage.getItem('naas-theme'); if (t) document.documentElement.dataset.theme = t; } catch (e) {}

/* Hallenplan im Vereinsportal: Speichern auf dem Server statt in die lokale daten.js.
   Erfüllt dieselbe Schnittstelle wie der lokale „Speicher“ in js/bearbeiten.js. */
'use strict';

window.HALLENPLAN_SPEICHER = (() => {
  const cfg = window.HALLENPLAN_CFG || {};
  let version = cfg.version || 'start';
  let verbunden = false;

  async function antwort(r) {
    let j = {};
    try { j = await r.json(); } catch (e) { /* keine JSON-Antwort */ }
    if (!r.ok) throw new Error(j.fehler || ('Serverfehler ' + r.status));
    return j;
  }

  // Beim Start des Bearbeitens den aktuellen Stand vom Server holen
  async function lesen() {
    const j = await antwort(await fetch(cfg.lesen, { credentials: 'same-origin', cache: 'no-store' }));
    version = j.version;
    return j.daten || null;   // null = noch nie im Portal gespeichert → angezeigter Stand bleibt
  }

  async function schreiben(daten) {
    const j = await antwort(await fetch(cfg.url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-TSVP-Nonce': cfg.nonce },
      body: JSON.stringify({ version, daten }),
    }));
    version = j.version;
  }

  function herunterladen(daten) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([JSON.stringify(daten, null, 2)], { type: 'application/json' }));
    a.download = 'hallenplan-daten.json'; a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  }

  return {
    unterstuetzt: () => true,
    verbinden: async () => { verbunden = true; return true; },
    lesen,
    schreiben,
    herunterladen,
    aktiv: () => verbunden,
  };
})();

/* Hallenplan – Auswertung: Hallenstunden je Abteilung und Ort in einem Zeitraum.
   Gezählt wird jeder einzelne Termin im Zeitraum (Wochenplan nach Saison, plus Einzeltermine).
   Abgesagte und durch Sperrungen ausgefallene Termine werden getrennt ausgewiesen. */
'use strict';

const Auswertung = (() => {
  const $ = s => document.querySelector(s);
  const heute = new Date();
  const st = { preset: 'schuljahr', von: '', bis: '', andere: false };

  function presets() {
    const j = heute.getFullYear();
    const sj = heute.getMonth() >= 7 ? j : j - 1;   // Schuljahr beginnt am 01.08.
    return {
      schuljahr: { name: `Schuljahr ${sj}/${String(sj + 1).slice(2)}`, von: `${sj}-08-01`, bis: `${sj + 1}-07-31` },
      jahr: { name: `Kalenderjahr ${j}`, von: `${j}-01-01`, bis: `${j}-12-31` },
      vorjahr: { name: `Kalenderjahr ${j - 1}`, von: `${j - 1}-01-01`, bis: `${j - 1}-12-31` },
      eigen: { name: 'Eigener Zeitraum' },
    };
  }

  const zahl = h => h.toLocaleString('de-DE', { minimumFractionDigits: 0, maximumFractionDigits: 1 });
  const dauer = e => (U.min(e.bis) - U.min(e.von)) / 60;

  function berechnen(von, bis, andere) {
    const d = Plan.get();
    const zeilen = new Map();     // Schlüssel → { name, tsv, orte: {ortId: {ist, aus}}, ist, aus }
    const gruppen = new Map();    // TSV-Gruppen zur Kontrolle der Zuordnung
    const ende = U.datum(bis);
    for (let tag = U.datum(von); tag <= ende; tag = U.plus(tag, 1)) {
      for (const o of d.orte) {
        const sperren = Plan.sperrungenAm(o.id, tag);
        for (const e of Plan.belegungenAm(o.id, tag, false)) {
          const tsv = e.art === 'tsv';
          if (!tsv && !andere) continue;
          const abt = tsv ? (Plan.abteilung(e) || 'Nicht zugeordnet') : e.nutzer;
          const key = (tsv ? 't|' : 'x|') + abt;
          if (!zeilen.has(key)) zeilen.set(key, { name: abt, tsv, orte: {}, ist: 0, aus: 0 });
          const z = zeilen.get(key);
          const zo = z.orte[o.id] || (z.orte[o.id] = { ist: 0, aus: 0 });
          const h = dauer(e);
          const ausgefallen = Plan.absageAm(e, tag) || Plan.istBetroffen(e, sperren);
          if (ausgefallen) { zo.aus += h; z.aus += h; } else { zo.ist += h; z.ist += h; }
          if (tsv) {
            const gk = (e.gruppe || e.nutzer) + '|' + abt;
            if (!gruppen.has(gk)) gruppen.set(gk, { gruppe: e.gruppe || e.nutzer, abt, quelle: e.abteilung ? 'fest' : (Plan.abteilungVorschlag(e) ? 'vorschlag' : 'fehlt'), ist: 0 });
            if (!ausgefallen) gruppen.get(gk).ist += h;
          }
        }
      }
    }
    const sortiert = [...zeilen.values()].sort((a, b) => (b.tsv - a.tsv) || (a.name === 'Nicht zugeordnet') - (b.name === 'Nicht zugeordnet') || b.ist - a.ist);
    const orte = d.orte.filter(o => sortiert.some(z => z.orte[o.id]));
    return { zeilen: sortiert, orte, gruppen: [...gruppen.values()].sort((a, b) => a.abt.localeCompare(b.abt, 'de') || a.gruppe.localeCompare(b.gruppe, 'de')) };
  }

  function render(titelEl, el) {
    const p = presets();
    if (st.preset !== 'eigen') { st.von = p[st.preset].von; st.bis = p[st.preset].bis; }
    titelEl.innerHTML = `<h2>Auswertung Hallenstunden</h2><span>${U.tmj(U.datum(st.von))} – ${U.tmj(U.datum(st.bis))}</span>`;
    const r = berechnen(st.von, st.bis, st.andere);
    const summe = (f) => r.zeilen.filter(z => z.tsv).reduce((s, z) => s + f(z), 0);
    const zukunft = st.bis >= U.iso(heute);

    let html = `<div class="ausw-leiste">
      <div class="gruppe">${Object.entries(p).map(([k, v]) => `<button class="chip ${st.preset === k ? 'aktiv' : ''}" data-preset="${k}">${v.name}</button>`).join('')}</div>
      <div class="gruppe">
        <label class="feld-inline">von <input type="date" id="ausw-von" value="${st.von}"></label>
        <label class="feld-inline">bis <input type="date" id="ausw-bis" value="${st.bis}"></label>
      </div>
      <label class="schalter"><input type="checkbox" id="ausw-andere" ${st.andere ? 'checked' : ''}> andere Nutzer zeigen</label>
      <button class="btn" id="ausw-csv">Export für Excel</button>
    </div>`;

    if (!r.zeilen.length) { el.innerHTML = html + '<p class="leer">Keine Belegungen in diesem Zeitraum.</p>'; verdrahten(el, r); return; }

    const zelle = (v) => v.ist || v.aus ? `${zahl(v.ist)}${v.aus ? `<small class="aus" title="ausgefallen (Sperrung/Absage)">−${zahl(v.aus)}</small>` : ''}` : '<span class="null">–</span>';
    html += `<div class="ausw-tabelle-wrap"><table class="ausw-tabelle">
      <thead><tr><th>${st.andere ? 'Abteilung / Nutzer' : 'Abteilung'}</th>${r.orte.map(o => `<th title="${U.esc(o.name)}">${U.esc(o.kurz || o.name)}</th>`).join('')}<th>Summe</th><th>ausgefallen</th></tr></thead><tbody>`;
    let andereBegonnen = false;
    for (const z of r.zeilen) {
      if (!z.tsv && !andereBegonnen) {
        andereBegonnen = true;
        html += `<tr class="summe"><th>Summe TSV Much</th>${r.orte.map(o => `<td>${zahl(r.zeilen.filter(x => x.tsv).reduce((s, x) => s + (x.orte[o.id]?.ist || 0), 0))}</td>`).join('')}<td>${zahl(summe(z => z.ist))}</td><td>${zahl(summe(z => z.aus))}</td></tr>`;
        html += `<tr class="trenner"><th colspan="${r.orte.length + 3}">Andere Nutzer</th></tr>`;
      }
      html += `<tr class="${z.name === 'Nicht zugeordnet' ? 'fehlt' : ''}"><th>${U.esc(z.name)}</th>${r.orte.map(o => `<td>${zelle(z.orte[o.id] || { ist: 0, aus: 0 })}</td>`).join('')}<td class="fett">${zahl(z.ist)}</td><td>${z.aus ? zahl(z.aus) : '<span class="null">–</span>'}</td></tr>`;
    }
    if (!andereBegonnen) html += `<tr class="summe"><th>Summe TSV Much</th>${r.orte.map(o => `<td>${zahl(r.zeilen.filter(x => x.tsv).reduce((s, x) => s + (x.orte[o.id]?.ist || 0), 0))}</td>`).join('')}<td>${zahl(summe(z => z.ist))}</td><td>${zahl(summe(z => z.aus))}</td></tr>`;
    html += '</tbody></table></div>';
    html += `<p class="ausw-hinweis">Angaben in Stunden. Gezählt wird jeder Termin im Zeitraum laut Wochenplan (mit Sommer/Winter-Zeiträumen) und Einzelterminen.
      Termine, die durch eine Sperrung oder Absage ausfallen, stehen unter „ausgefallen“ und sind nicht in der Summe enthalten.
      ${zukunft ? '<b>Der Zeitraum reicht in die Zukunft:</b> Dort sind nur die bereits bekannten Sperrungen berücksichtigt. Schulferien oder Hallenschließungen, die nicht als Sperrung eingetragen sind, werden mitgezählt.' : ''}</p>`;

    // Kontrolle der Abteilungs-Zuordnung
    const offen = r.gruppen.filter(g => g.quelle !== 'fest').length;
    html += `<details class="ausw-zuordnung" ${r.gruppen.some(g => g.quelle === 'fehlt') ? 'open' : ''}>
      <summary>Zuordnung der TSV-Gruppen zu Abteilungen${offen ? ` – ${offen} automatisch bzw. offen, bitte prüfen` : ''}</summary>
      <p class="ausw-hinweis">Automatische Zuordnungen beruhen auf dem Gruppennamen. Ändern: im Bearbeitungsmodus die Belegung anklicken und „Abteilung“ eintragen.</p>
      <table class="ausw-tabelle"><thead><tr><th>Gruppe</th><th>Abteilung</th><th>Zuordnung</th><th>Stunden</th></tr></thead><tbody>
      ${r.gruppen.map(g => `<tr class="${g.quelle === 'fehlt' ? 'fehlt' : ''}"><th>${U.esc(g.gruppe)}</th><td class="links">${U.esc(g.abt)}</td><td class="links">${{ fest: 'eingetragen', vorschlag: 'automatisch', fehlt: 'fehlt' }[g.quelle]}</td><td>${zahl(g.ist)}</td></tr>`).join('')}
      </tbody></table></details>`;

    el.innerHTML = html;
    verdrahten(el, r);
  }

  function verdrahten(el, r) {
    el.querySelectorAll('[data-preset]').forEach(b => b.onclick = () => { st.preset = b.dataset.preset; Ansicht.render(); });
    const datumGeaendert = () => {
      const v = $('#ausw-von').value, b = $('#ausw-bis').value;
      if (!v || !b || b < v) return;
      st.preset = 'eigen'; st.von = v; st.bis = b; Ansicht.render();
    };
    $('#ausw-von').onchange = datumGeaendert; $('#ausw-bis').onchange = datumGeaendert;
    $('#ausw-andere').onchange = e => { st.andere = e.target.checked; Ansicht.render(); };
    $('#ausw-csv').onclick = () => csv(r);
  }

  // CSV mit Semikolon und Dezimalkomma, damit Excel es direkt richtig öffnet
  function csv(r) {
    const f = v => (Math.round(v * 10) / 10).toString().replace('.', ',');
    const q = s => '"' + String(s).replace(/"/g, '""') + '"';
    const zeilen = [[`Hallenstunden ${U.tmj(U.datum(st.von))} - ${U.tmj(U.datum(st.bis))}`]];
    zeilen.push(['Abteilung / Nutzer', 'TSV', ...r.orte.map(o => o.name), 'Summe', 'ausgefallen']);
    for (const z of r.zeilen) zeilen.push([z.name, z.tsv ? 'ja' : 'nein', ...r.orte.map(o => f(z.orte[o.id]?.ist || 0)), f(z.ist), f(z.aus)]);
    const text = '﻿' + zeilen.map(z => z.map((v, i) => (i === 0 || isNaN(String(v).replace(',', '.')) ? q(v) : v)).join(';')).join('\r\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([text], { type: 'text/csv;charset=utf-8' }));
    a.download = `Hallenstunden_${st.von}_bis_${st.bis}.csv`; a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  }

  function init() {
    $('#btn-auswertung').hidden = false;
    Ansicht.hooks.auswertung = render;
  }

  return { init, berechnen, st };
})();

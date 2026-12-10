/* Hallenplan – Daten, Berechnung und Darstellung (gemeinsam für Ansicht und Bearbeitung). */
'use strict';

const TAGE = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
const TAGE_KURZ = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
const ARTEN = { tsv: 'TSV Much', schule: 'Schule / OGS', extern: 'Andere Nutzer', oeffentlich: 'Öffentlicher Badebetrieb' };

/* ---------- Hilfsfunktionen ---------- */
const U = {
  min(t) { const [h, m] = String(t).split(':').map(Number); return h * 60 + (m || 0); },
  hhmm(min) { return String(Math.floor(min / 60)).padStart(2, '0') + ':' + String(min % 60).padStart(2, '0'); },
  uhr(t) { return t.replace(':', '.'); },
  iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); },
  datum(s) { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); },
  plus(d, n) { const x = new Date(d); x.setDate(x.getDate() + n); return x; },
  montag(d) { const x = new Date(d.getFullYear(), d.getMonth(), d.getDate()); return U.plus(x, -((x.getDay() + 6) % 7)); },
  wochentag(d) { return (d.getDay() + 6) % 7; },
  tm(d) { return String(d.getDate()).padStart(2, '0') + '.' + String(d.getMonth() + 1).padStart(2, '0') + '.'; },
  tmj(d) { return U.tm(d) + d.getFullYear(); },
  kw(d) { const t = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate())); const n = t.getUTCDay() || 7; t.setUTCDate(t.getUTCDate() + 4 - n); const j = new Date(Date.UTC(t.getUTCFullYear(), 0, 1)); return Math.ceil(((t - j) / 864e5 + 1) / 7); },
  esc(s) { return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); },
  id() { return Math.random().toString(36).slice(2, 10); },
  // "11-15" → "15.11."
  saisonText(s) { if (!s) return ''; const [a, b] = s.split('/'); const f = x => x.split('-').reverse().join('.') + '.'; return f(a) + ' – ' + f(b); },
};

/* ---------- Datenmodell ---------- */
const Plan = (() => {
  let data = null;

  // Kurzform aus daten.js in Objekte umwandeln, fehlende IDs ergänzen
  function normalisieren(roh) {
    const d = JSON.parse(JSON.stringify(roh || {}));
    d.orte = d.orte || [];
    d.abteilungen = d.abteilungen || [];
    let bel = d.belegungen || [];
    if (!Array.isArray(bel)) {
      const liste = [];
      for (const [ort, zeilen] of Object.entries(bel)) {
        for (const z of zeilen) {
          liste.push({ ort, tag: z[0], von: z[1], bis: z[2], nutzer: z[3], gruppe: z[4] || '', art: z[5] || 'extern', saison: z[6] || '', hinweis: z[7] || '', teile: z[8] ? z[8].split('+') : [] });
        }
      }
      bel = liste;
    }
    bel.forEach(b => { if (!b.id) b.id = U.id(); if (!Array.isArray(b.teile)) b.teile = []; });
    d.belegungen = bel;
    d.sperrungen = (d.sperrungen || []).map(s => ({ id: s.id || U.id(), ...s, teile: s.teile || [] }));
    // Einzeltermine: gelten nur an einem Datum. Absagen: ein Wochentermin fällt an einem Datum aus.
    d.einzeltermine = (d.einzeltermine || []).map(e => ({ id: e.id || U.id(), gruppe: '', hinweis: '', art: 'tsv', ...e, teile: e.teile || [] }));
    d.absagen = (d.absagen || []).map(a => ({ id: a.id || U.id(), grund: '', ...a }));
    return d;
  }

  function laden(roh) { data = normalisieren(roh); return data; }
  const get = () => data;
  const ort = id => data.orte.find(o => o.id === id);

  function inSaison(b, datum) {
    if (!b.saison) return true;
    const [von, bis] = b.saison.split('/');
    const md = String(datum.getMonth() + 1).padStart(2, '0') + '-' + String(datum.getDate()).padStart(2, '0');
    return von <= bis ? (md >= von && md <= bis) : (md >= von || md <= bis);
  }

  function belegungenAm(ortId, datum, nurTsv) {
    const tag = U.wochentag(datum);
    const iso = U.iso(datum);
    const woche = data.belegungen.filter(b => b.ort === ortId && b.tag === tag && inSaison(b, datum));
    const einzel = data.einzeltermine.filter(e => e.ort === ortId && e.datum === iso);
    return [...woche, ...einzel]
      .filter(b => !nurTsv || b.art === 'tsv')
      .sort((a, b) => U.min(a.von) - U.min(b.von) || U.min(b.bis) - U.min(a.bis));
  }

  // Abteilung einer TSV-Belegung: fest eingetragen oder anhand von Gruppe/Ort vorgeschlagen
  const ABT_REGELN = [
    [/volley/i, 'Volleyball'], [/badminton/i, 'Badminton'], [/bogen/i, 'Bogensport'],
    [/schwimm|\bWK ?\d|bronze|wassergew|handicap|weiterf/i, 'Schwimmen'],
    [/fu(ß|ss)ball/i, 'Fußball'], [/leichtathletik/i, 'Leichtathletik'],
    [/herzsport|orthop|reha|koronar/i, 'Reha-Sport'], [/turnen|gymnastik|senioren|spiel u/i, 'Turnen'],
  ];
  function abteilungVorschlag(b) {
    if (b.art !== 'tsv') return '';
    if (b.ort === 'bad') return 'Schwimmen';
    const text = (b.gruppe || '') + ' ' + (b.hinweis || '');
    return ABT_REGELN.find(([re]) => re.test(text))?.[1] || '';
  }
  const abteilung = b => b.abteilung || abteilungVorschlag(b);

  const istEinzel = e => !!e.datum;
  const absageAm = (b, datum) => data.absagen.find(a => a.belegung === b.id && a.datum === U.iso(datum));
  const eintrag = id => data.belegungen.find(b => b.id === id) || data.einzeltermine.find(e => e.id === id);

  // Sperrungen eines Ortes an einem Tag, als Minutenbereich
  function sperrungenAm(ortId, datum) {
    const iso = U.iso(datum);
    return data.sperrungen
      .filter(s => s.orte.includes(ortId) && iso >= s.von && iso <= (s.bis || s.von))
      .map(s => ({ s, von: s.zeitVon ? U.min(s.zeitVon) : 0, bis: s.zeitBis ? U.min(s.zeitBis) : 24 * 60, teile: s.orte.length === 1 ? s.teile : [] }));
  }

  // Leere Teil-Liste = ganze Halle (bzw. nicht zugeordnet)
  const teileUeberlappen = (a, b) => !a.length || !b.length || a.some(t => b.includes(t));

  function istBetroffen(b, sperren) {
    const a = U.min(b.von), e = U.min(b.bis);
    return sperren.some(x => a < x.bis && e > x.von && teileUeberlappen(b.teile, x.teile || []));
  }

  // Doppelbelegungen innerhalb einer Halle (nur bei zugeordneten Hallenteilen)
  function konflikte(eintraege) {
    const ids = new Set();
    for (let i = 0; i < eintraege.length; i++) for (let j = i + 1; j < eintraege.length; j++) {
      const a = eintraege[i], b = eintraege[j];
      if (!a.teile.length || !b.teile.length) continue;
      if (U.min(a.von) < U.min(b.bis) && U.min(b.von) < U.min(a.bis) && a.teile.some(t => b.teile.includes(t))) { ids.add(a.id); ids.add(b.id); }
    }
    return ids;
  }

  // Zusammenhängende Läufe von Teil-Indizes, z. B. [0,1] und [2]
  function teilLaeufe(ort, teile) {
    const n = ort.teile.length;
    const idx = (teile || []).map(t => ort.teile.findIndex(x => x.id === t)).filter(i => i >= 0).sort((a, b) => a - b);
    if (!idx.length) return [[0, n - 1, true]];   // nicht zugeordnet → ganze Breite
    const laeufe = [];
    for (const i of idx) {
      const l = laeufe[laeufe.length - 1];
      if (l && l[1] === i - 1) l[1] = i; else laeufe.push([i, i, false]);
    }
    return laeufe;
  }

  function teilText(ortId, teile) {
    const o = ort(ortId);
    if (!o?.teile?.length) return '';
    if (!teile?.length) return '';
    if (teile.length === o.teile.length) return 'ganze Halle';
    return o.teile.filter(t => teile.includes(t.id)).map(t => t.name).join(' + ');
  }

  // Welche Belegungen fallen durch eine Sperrung aus? (für die Seitenleiste)
  function betroffeneGruppen(s, nurTsv) {
    const treffer = new Map();
    const start = U.datum(s.von), ende = U.datum(s.bis || s.von);
    for (let d = start, n = 0; d <= ende && n < 120; d = U.plus(d, 1), n++) {
      for (const ortId of s.orte) {
        const sp = [{ von: s.zeitVon ? U.min(s.zeitVon) : 0, bis: s.zeitBis ? U.min(s.zeitBis) : 1440, teile: s.orte.length === 1 ? (s.teile || []) : [] }];
        for (const b of belegungenAm(ortId, d, nurTsv)) {
          if (istBetroffen(b, sp) && !absageAm(b, d)) {
            const name = b.gruppe ? (b.art === 'tsv' ? b.gruppe : b.nutzer + ' – ' + b.gruppe) : b.nutzer;
            const k = b.art + '|' + name;
            if (!treffer.has(k)) treffer.set(k, { name, art: b.art });
          }
        }
      }
    }
    return [...treffer.values()];
  }

  function hatSperrungInWoche(ortId, montag) {
    for (let i = 0; i < 7; i++) if (sperrungenAm(ortId, U.plus(montag, i)).length) return true;
    return false;
  }

  // Überlappende Einträge nebeneinander legen (Spuren)
  function spuren(eintraege) {
    const erg = []; let gruppe = []; let gruppenEnde = -1;
    const abschliessen = () => {
      const spurEnde = [];
      for (const e of gruppe) {
        let i = spurEnde.findIndex(x => x <= U.min(e.von));
        if (i < 0) { i = spurEnde.length; spurEnde.push(0); }
        spurEnde[i] = U.min(e.bis); e._spur = i;
      }
      gruppe.forEach(e => { e._spuren = spurEnde.length; erg.push(e); });
      gruppe = [];
    };
    for (const e of eintraege) {
      if (gruppe.length && U.min(e.von) >= gruppenEnde) abschliessen();
      gruppe.push({ ...e }); gruppenEnde = Math.max(gruppenEnde, U.min(e.bis));
    }
    if (gruppe.length) abschliessen();
    return erg;
  }

  // Position (in %) aller Blöcke einer Spalte: ohne Teile über Spuren, mit Teilen als Unterspalten
  function bloecke(ortObj, eintraege) {
    if (!ortObj?.teile?.length) {
      return spuren(eintraege).map(e => ({ e, links: e._spur * 100 / e._spuren, breite: 100 / e._spuren, unbekannt: false }));
    }
    const gesamt = ortObj.teile.reduce((s, t) => s + (t.breite || 1), 0);
    const off = []; let acc = 0;
    ortObj.teile.forEach(t => { off.push(acc / gesamt * 100); acc += (t.breite || 1); });
    off.push(100);

    // Zeitlich zusammenhängende Gruppen bilden. Enthält eine Gruppe noch nicht zugeordnete
    // Einträge, wird sie ohne Teile nebeneinander gelegt (sonst würden sich Blöcke überdecken).
    const cluster = []; let ende = -1;
    for (const e of eintraege) {
      if (!cluster.length || U.min(e.von) >= ende) cluster.push([]);
      cluster[cluster.length - 1].push(e); ende = Math.max(ende, U.min(e.bis));
    }
    const erg = [];
    for (const c of cluster) {
      const unbekannt = c.some(e => !e.teile.length);
      if (unbekannt) {
        for (const e of spuren(c)) erg.push({ e, links: e._spur * 100 / e._spuren, breite: 100 / e._spuren, unbekannt: !e.teile.length });
        continue;
      }
      const gruppen = new Map();
      for (const e of c) for (const [a, z] of teilLaeufe(ortObj, e.teile)) {
        const k = a + '-' + z;
        if (!gruppen.has(k)) gruppen.set(k, { a, z, liste: [] });
        gruppen.get(k).liste.push(e);
      }
      for (const g of gruppen.values()) {
        const l = off[g.a], b = off[g.z + 1] - off[g.a];
        for (const e of spuren(g.liste)) erg.push({ e, links: l + e._spur * b / e._spuren, breite: b / e._spuren, unbekannt: false });
      }
    }
    return erg;
  }

  function teilOffsets(ortObj) {
    const gesamt = ortObj.teile.reduce((s, t) => s + (t.breite || 1), 0);
    let acc = 0;
    return ortObj.teile.map(t => { const r = { t, links: acc / gesamt * 100, breite: (t.breite || 1) / gesamt * 100 }; acc += (t.breite || 1); return r; });
  }

  return { abteilung, abteilungVorschlag, istEinzel, absageAm, eintrag, laden, get, ort, inSaison, belegungenAm, sperrungenAm, istBetroffen, betroffeneGruppen, hatSperrungInWoche, spuren, normalisieren, konflikte, teilLaeufe, teilText, bloecke, teilOffsets };
})();

/* ---------- Darstellung ---------- */
const Ansicht = (() => {
  const st = {
    modus: 'woche',          // 'woche' = ein Ort, ganze Woche | 'tag' = alle Orte, ein Tag
    ort: null,
    montag: U.montag(new Date()),
    tag: U.wochentag(new Date()),
    nurTsv: false,
  };
  const hooks = {
    eintragKlick: null, sperreKlick: null, leerKlick: null, nachRender: null, auswertung: null,
    sperrAktionen: s => `<div class="aktionen"><button class="btn" data-sperre-zeigen="${s.id}">Im Plan zeigen</button></div>`,
    ausnahmeAktionen: i => `<div class="aktionen"><button class="btn" data-ausnahme-zeigen="${i.datum}|${i.ort}">Im Plan zeigen</button></div>`,
  };
  const $ = s => document.querySelector(s);

  function init() {
    const d = Plan.get();
    st.ort = d.orte[0]?.id;
    const p = new URLSearchParams(location.search);
    if (p.get('ort') && Plan.ort(p.get('ort'))) st.ort = p.get('ort');
    if (p.get('modus') === 'tag') st.modus = 'tag';

    $('#vorher').onclick = () => { st.montag = U.plus(st.montag, -7); render(); };
    $('#nachher').onclick = () => { st.montag = U.plus(st.montag, 7); render(); };
    $('#heute').onclick = () => { st.montag = U.montag(new Date()); st.tag = U.wochentag(new Date()); render(); };
    $('#nurTsv').onchange = e => { st.nurTsv = e.target.checked; render(); };
    $('#drucken').onclick = () => window.print();
    document.querySelectorAll('[data-modus]').forEach(b => b.onclick = () => { st.modus = b.dataset.modus; render(); });
    $('#details-schliessen').onclick = () => $('#details').close();
    // Beim Drehen / Ändern der Fensterbreite zwischen Woche und Einzeltag umschalten
    const mq = window.matchMedia('(max-width: 700px)');
    (mq.addEventListener ? mq.addEventListener('change', () => render()) : mq.addListener(() => render()));
    render();
  }

  function zeitraum(eintraege) {
    let a = 8 * 60, e = 22 * 60;
    for (const x of eintraege) { a = Math.min(a, U.min(x.von)); e = Math.max(e, U.min(x.bis)); }
    return [Math.floor(a / 60) * 60, Math.ceil(e / 60) * 60];
  }

  function render() {
    const d = Plan.get();
    const heute = U.iso(new Date());
    const so = U.plus(st.montag, 6);
    $('#wochenlabel').textContent = `KW ${U.kw(st.montag)} · ${U.tm(st.montag)} – ${U.tmj(so)}`;
    $('#stand').textContent = d.stand ? 'Stand ' + U.tmj(U.datum(d.stand)) : '';
    // Auswertung (nur wenn auswertung.js geladen ist)
    if (st.modus === 'auswertung' && !document.body.classList.contains('bearbeiten')) st.modus = 'woche';   // nur für Bearbeiter
    document.querySelectorAll('[data-modus]').forEach(b => b.classList.toggle('aktiv', b.dataset.modus === st.modus));
    const ausw = st.modus === 'auswertung' && hooks.auswertung;
    $('#legende').hidden = !!ausw; $('#auswahl').hidden = !!ausw; $('#nurTsv').closest('label').hidden = !!ausw;
    if (ausw) {
      hooks.auswertung($('#plantitel'), $('#plan'));
      renderSperrliste(); renderAusnahmen();
      if (hooks.nachRender) hooks.nachRender();
      return;
    }

    // Handy: im Wochenmodus nur einen Tag der gewählten Halle zeigen (Tag per Auswahl)
    const handy = window.matchMedia('(max-width: 700px)').matches;
    const tagAuswahl = () => '<label class="auswahl-feld"><span class="gruppe-label">Tag</span><select id="tagwahl">' + TAGE.map((t, i) =>
        `<option value="${i}" ${i === st.tag ? 'selected' : ''}>${t}, ${U.tm(U.plus(st.montag, i))}${Plan.sperrungenAm(st.ort, U.plus(st.montag, i)).length && st.modus === 'woche' ? ' – Sperrung' : ''}</option>`).join('') + '</select></label>';

    // Auswahl: Orte (Wochenmodus) bzw. Tage (Tagesmodus)
    const auswahl = $('#auswahl');
    if (st.modus === 'woche') {
      auswahl.innerHTML = '<label class="auswahl-feld"><span class="gruppe-label">Halle</span><select id="ortwahl">' + d.orte.map(o =>
        `<option value="${U.esc(o.id)}" ${o.id === st.ort ? 'selected' : ''}>${U.esc(o.name)}${Plan.hatSperrungInWoche(o.id, st.montag) ? ' – Sperrung diese Woche' : ''}</option>`).join('') + '</select></label>'
        + (handy ? tagAuswahl() : '');
      $('#ortwahl').onchange = e => { st.ort = e.target.value; render(); };
      if (handy) $('#tagwahl').onchange = e => { st.tag = +e.target.value; render(); };
    } else {
      auswahl.innerHTML = '<label class="auswahl-feld"><span class="gruppe-label">Tag</span><select id="tagwahl">' + TAGE.map((t, i) =>
        `<option value="${i}" ${i === st.tag ? 'selected' : ''}>${t}, ${U.tm(U.plus(st.montag, i))}</option>`).join('') + '</select></label>';
      $('#tagwahl').onchange = e => { st.tag = +e.target.value; render(); };
    }

    // Spalten festlegen
    let spalten;
    if (st.modus === 'woche') {
      const o = Plan.ort(st.ort);
      $('#plantitel').innerHTML = `<h2>${U.esc(o.name)}</h2><span>Wochenplan</span>`;
      spalten = TAGE.map((t, i) => {
        const dt = U.plus(st.montag, i);
        return { kopf: `${t}<small>${U.tm(dt)}</small>`, ortId: o.id, datum: dt, heute: U.iso(dt) === heute };
      });
      if (handy) {
        spalten = [spalten[st.tag]];
        $('#plantitel').innerHTML = `<h2>${U.esc(o.name)}</h2><span>${TAGE[st.tag]}, ${U.tmj(U.plus(st.montag, st.tag))}</span>`;
      }
    } else {
      const dt = U.plus(st.montag, st.tag);
      $('#plantitel').innerHTML = `<h2>${TAGE[st.tag]}, ${U.tmj(dt)}</h2><span>Alle Orte</span>`;
      spalten = d.orte.map(o => ({ kopf: `${U.esc(o.kurz || o.name)}<small>${U.esc(o.name === o.kurz ? '' : o.name)}</small>`, ortId: o.id, datum: dt, heute: false }));
    }
    spalten.forEach(s => { s.eintraege = Plan.belegungenAm(s.ortId, s.datum, st.nurTsv); s.sperren = Plan.sperrungenAm(s.ortId, s.datum); });

    const [start, ende] = zeitraum(spalten.flatMap(s => s.eintraege));
    // Vormittag (meist Schule) gestaucht, Nachmittag/Abend groß
    const KNICK = 14 * 60, K1 = 0.4, K2 = 1.3;
    const y = m => m <= KNICK ? (Math.max(m, start) - start) * K1 : (Math.max(KNICK, start) - start) * K1 + (m - Math.max(KNICK, start)) * K2;
    const hoehe = y(ende) + 'px';
    const pos = m => y(m) + 'px';
    const linien = []; for (let m = start; m <= ende; m += 60) linien.push(`<div class="stundenlinie" style="top:${pos(m)}"></div>`);

    const spaltenBreite = s => {
      const o = Plan.ort(s.ortId);
      // Woche: alle sieben Tage sollen ohne Querscrollen passen (Wochenende etwas schmaler)
      if (o.teile?.length) return st.modus === 'tag' ? 'minmax(220px, 2fr)' : (s.datum.getDay() % 6 === 0 ? 'minmax(72px, .8fr)' : 'minmax(100px, 1.3fr)');
      return `minmax(${st.modus === 'tag' ? 110 : 80}px, 1fr)`;
    };
    const eintag = handy && st.modus === 'woche';
    let html = `<div class="raster${eintag ? ' raster--eintag' : ''}" style="grid-template-columns: 52px ${eintag ? 'minmax(0, 1fr)' : spalten.map(spaltenBreite).join(' ')}">`;
    html += '<div class="kopfzelle"></div>' + spalten.map(s => {
      const o = Plan.ort(s.ortId);
      const teilkopf = o.teile?.length ? `<div class="teilkopf">${Plan.teilOffsets(o).map(t => `<span style="flex:${t.t.breite || 1}" title="${U.esc(t.t.name)}">${U.esc(t.t.kurz || t.t.name)}</span>`).join('')}</div>` : '';
      return `<div class="kopfzelle ${s.heute ? 'heute' : ''}">${s.kopf}${teilkopf}</div>`;
    }).join('');
    html += `<div class="zeitachse" style="height:${hoehe}">`;
    for (let m = start; m <= ende; m += 60) html += `<span style="top:${pos(m)}">${U.hhmm(m)}</span>`;
    html += '</div>';

    spalten.forEach((s, si) => {
      const o = Plan.ort(s.ortId);
      html += `<div class="spalte ${s.heute ? 'heute' : ''}" style="height:${hoehe}" data-spalte="${si}">` + linien.join('');
      if (o.teile?.length) html += Plan.teilOffsets(o).slice(1).map(t => `<div class="teilgrenze" style="left:${t.links}%"></div>`).join('');
      const konflikt = Plan.konflikte(s.eintraege.filter(e => !Plan.absageAm(e, s.datum)));
      for (const { e, links, breite, unbekannt } of Plan.bloecke(o, s.eintraege)) {
        const a = U.min(e.von), b = U.min(e.bis);
        const abgesagt = Plan.absageAm(e, s.datum);
        const einzel = Plan.istEinzel(e);
        const aus = abgesagt || Plan.istBetroffen(e, s.sperren);
        const titel = e.art === 'tsv' ? (e.gruppe || 'TSV Much') : e.nutzer;
        const unter = e.art === 'tsv' ? '' : e.gruppe;
        const teil = Plan.teilText(e.ort, e.teile);
        const badges = (einzel ? '<span class="badge badge-einzel" title="Gilt nur an diesem Datum">einmalig</span>' : '')
          + (e.saison ? `<span class="badge" title="nur ${U.saisonText(e.saison)}">${U.saisonText(e.saison)}</span>` : '')
          + (e.hinweis ? `<span class="badge">${U.esc(e.hinweis)}</span>` : '')
          + (unbekannt ? '<span class="badge" title="Hallenteil noch nicht zugeordnet">Teil?</span>' : '')
          + (konflikt.has(e.id) ? '<span class="badge badge-konflikt" title="Überschneidung im selben Hallenteil">Doppelt belegt</span>' : '');
        html += `<button type="button" class="eintrag art-${e.art} ${aus ? 'faellt-aus' : ''} ${abgesagt ? 'abgesagt' : ''} ${einzel ? 'einzel' : ''} ${unbekannt ? 'teil-unbekannt' : ''} ${konflikt.has(e.id) ? 'konflikt' : ''}" data-id="${e.id}" data-spalte="${si}"
          style="top:${pos(a)};height:${y(b) - y(a) - 2}px;left:calc(${links}% + 2px);width:calc(${breite}% - 4px);--h:${y(b) - y(a) - 2}px;--w:calc(${breite}% - 4px)"
          aria-label="${U.esc(e.nutzer)}${e.gruppe ? ' – ' + U.esc(e.gruppe) : ''}, ${U.uhr(e.von)}–${U.uhr(e.bis)} Uhr${teil ? ' · ' + U.esc(teil) : ''}">
          <b>${U.esc(titel)}</b>${unter ? U.esc(unter) + '<br>' : ''}<span class="zeit">${U.uhr(e.von)}–${U.uhr(e.bis)}</span>${badges}</button>`;
      }
      for (const x of s.sperren) {
        const a = Math.max(x.von, start), b = Math.min(x.bis, ende);
        if (b <= a) continue;
        const zeit = x.s.zeitVon ? `${U.uhr(x.s.zeitVon)}–${U.uhr(x.s.zeitBis)}` : 'ganztägig';
        // Nur Teile gesperrt → Fläche nur über diesen Teilen
        let flaechen = [[0, 100]];
        if (o.teile?.length && x.teile.length) {
          const offs = Plan.teilOffsets(o);
          flaechen = Plan.teilLaeufe(o, x.teile).map(([i, j]) => [offs[i].links, offs[j].links + offs[j].breite - offs[i].links]);
        }
        const tt = Plan.teilText(s.ortId, x.teile);
        flaechen.forEach(([l, w], k) => {
          html += `<div class="sperre" style="top:${pos(a)};height:${y(b) - y(a)}px;left:${l}%;width:${w}%">${k === 0 ? `<span class="sperre-label" data-sperre="${x.s.id}" title="${U.esc(x.s.grund)} (${zeit}${tt ? ', ' + U.esc(tt) : ''})">Gesperrt: ${U.esc(x.s.grund || zeit)}</span>` : ''}</div>`;
        });
      }
      html += '</div>';
    });
    html += '</div>';
    $('#plan').innerHTML = html;

    $('#plan').querySelectorAll('.eintrag').forEach(el => el.onclick = ev => {
      ev.stopPropagation();
      const b = Plan.eintrag(el.dataset.id);
      const sp = spalten[+el.dataset.spalte];
      (hooks.eintragKlick || zeigeDetails)(b, sp.datum, sp.sperren);
    });
    $('#plan').querySelectorAll('[data-sperre]').forEach(el => el.onclick = ev => {
      ev.stopPropagation();
      const s = Plan.get().sperrungen.find(x => x.id === el.dataset.sperre);
      (hooks.sperreKlick || zeigeSperre)(s);
    });
    if (hooks.leerKlick) {
      $('#plan').querySelectorAll('.spalte').forEach(el => el.onclick = ev => {
        if (ev.target !== el) return;
        const sp = spalten[+el.dataset.spalte];
        // Pixel → Minute (Umkehrung von y)
        const yk = y(Math.max(KNICK, start));
        const roh = ev.offsetY <= yk ? start + ev.offsetY / K1 : Math.max(KNICK, start) + (ev.offsetY - yk) / K2;
        const min = Math.min(Math.round(roh / 15) * 15, ende - 60);
        // Bei Hallen mit Teilen: angeklickten Teil vorschlagen
        const o = Plan.ort(sp.ortId);
        let teil = null;
        if (o.teile?.length) {
          const proz = ev.offsetX / el.offsetWidth * 100;
          teil = Plan.teilOffsets(o).find(t => proz >= t.links && proz < t.links + t.breite)?.t.id || null;
        }
        hooks.leerKlick(sp.ortId, sp.datum, U.hhmm(min), teil);
      });
    }
    renderSperrliste();
    renderAusnahmen();
    if (hooks.nachRender) hooks.nachRender();
  }

  function renderSperrliste() {
    const d = Plan.get();
    const ab = U.iso(U.plus(st.montag, 0));
    const liste = d.sperrungen.filter(s => (s.bis || s.von) >= ab).sort((a, b) => a.von.localeCompare(b.von));
    const heute = U.iso(new Date());
    const el = $('#sperrliste');
    if (!liste.length) { el.innerHTML = '<p class="leer">Keine Sperrungen ab dieser Woche eingetragen.</p>'; return; }
    el.innerHTML = '<ul class="sperrliste">' + liste.map(s => {
      const von = U.datum(s.von), bis = U.datum(s.bis || s.von);
      const wann = s.von === (s.bis || s.von) ? `${TAGE_KURZ[U.wochentag(von)]} ${U.tmj(von)}` : `${U.tm(von)} – ${U.tmj(bis)}`;
      const zeit = s.zeitVon ? `${U.uhr(s.zeitVon)}–${U.uhr(s.zeitBis)} Uhr` : 'ganztägig';
      const wo = s.orte.map(id => Plan.ort(id)?.kurz || id).join(', ');
      const tsv = Plan.betroffeneGruppen(s, true).map(g => U.esc(g.name));
      return `<li class="${(s.bis || s.von) < heute ? 'vergangen' : ''}">
        <div class="wann">${wann} · ${zeit}</div>
        <div class="wo">${U.esc(wo)}${s.grund ? ' – ' + U.esc(s.grund) : ''}</div>
        <div class="betrifft">${tsv.length ? 'Betrifft TSV: <b>' + tsv.join(', ') + '</b>' : 'Keine TSV-Gruppe betroffen'}</div>
        ${hooks.sperrAktionen(s)}</li>`;
    }).join('') + '</ul>';
    el.querySelectorAll('[data-sperre-zeigen]').forEach(b => b.onclick = () => { const s = d.sperrungen.find(x => x.id === b.dataset.sperreZeigen); springeZu(s.von, s.orte[0]); });
  }

  // Einzeltermine und Absagen ab der angezeigten Woche
  function renderAusnahmen() {
    const d = Plan.get();
    const ab = U.iso(st.montag);
    const heute = U.iso(new Date());
    const liste = [
      ...d.einzeltermine.filter(e => e.datum >= ab).map(e => ({ typ: 'einzel', datum: e.datum, ort: e.ort, x: e })),
      ...d.absagen.filter(a => a.datum >= ab).map(a => ({ typ: 'absage', datum: a.datum, ort: Plan.eintrag(a.belegung)?.ort, x: a, b: Plan.eintrag(a.belegung) })).filter(i => i.b),
    ].sort((a, b) => a.datum.localeCompare(b.datum) || (a.typ === 'absage' ? -1 : 1));
    const el = $('#ausnahmeliste');
    if (!el) return;
    if (!liste.length) { el.innerHTML = '<p class="leer">Keine Einzeltermine oder Absagen ab dieser Woche.</p>'; return; }
    el.innerHTML = '<ul class="sperrliste">' + liste.map(i => {
      const dt = U.datum(i.datum);
      const e = i.typ === 'einzel' ? i.x : i.b;
      const name = e.art === 'tsv' ? (e.gruppe || e.nutzer) : e.nutzer + (e.gruppe ? ' – ' + e.gruppe : '');
      return `<li class="${i.typ === 'einzel' ? 'li-einzel' : 'li-absage'} ${i.datum < heute ? 'vergangen' : ''}">
        <div class="wann">${TAGE_KURZ[U.wochentag(dt)]} ${U.tmj(dt)} · ${U.uhr(e.von)}–${U.uhr(e.bis)} Uhr</div>
        <div class="wo">${i.typ === 'einzel' ? 'Einmalig' : 'Abgesagt'}: <b>${U.esc(name)}</b></div>
        <div class="betrifft">${U.esc(Plan.ort(i.ort)?.kurz || '')}${i.x.grund ? ' – ' + U.esc(i.x.grund) : ''}${i.typ === 'einzel' && e.hinweis ? ' – ' + U.esc(e.hinweis) : ''}</div>
        ${hooks.ausnahmeAktionen(i)}</li>`;
    }).join('') + '</ul>';
    el.querySelectorAll('[data-ausnahme-zeigen]').forEach(b => b.onclick = () => { const [datum, ort] = b.dataset.ausnahmeZeigen.split('|'); springeZu(datum, ort); });
  }

  function springeZu(datum, ort) {
    st.montag = U.montag(U.datum(datum));
    st.modus = 'woche'; st.ort = ort; st.tag = U.wochentag(U.datum(datum));
    render();
    const k = document.querySelector('.plan-karte'); if (k && k.scrollIntoView) k.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function zeigeDetails(b, datum, sperren) {
    const abgesagt = Plan.absageAm(b, datum);
    const aus = !abgesagt && Plan.istBetroffen(b, sperren);
    const wann = Plan.istEinzel(b) ? `${TAGE[U.wochentag(U.datum(b.datum))]}, ${U.tmj(U.datum(b.datum))} (einmalig)` : `jeden ${TAGE[b.tag]}`;
    $('#details-inhalt').innerHTML = `<h2>${U.esc(b.gruppe || b.nutzer)}</h2><dl>
      <dt>Nutzer</dt><dd>${U.esc(b.nutzer)}</dd>
      <dt>Ort</dt><dd>${U.esc(Plan.ort(b.ort)?.name)}</dd>
      ${Plan.ort(b.ort)?.teile?.length ? `<dt>Hallenteil</dt><dd>${U.esc(Plan.teilText(b.ort, b.teile) || 'noch nicht zugeordnet')}</dd>` : ''}
      <dt>Zeit</dt><dd>${wann}, ${U.uhr(b.von)} – ${U.uhr(b.bis)} Uhr</dd>
      ${b.saison ? `<dt>Gilt nur</dt><dd>${U.saisonText(b.saison)}</dd>` : ''}
      ${b.hinweis ? `<dt>Hinweis</dt><dd>${U.esc(b.hinweis)}</dd>` : ''}
      ${aus ? `<dt>Am ${U.tm(datum)}</dt><dd><b style="color:var(--fehler)">fällt wegen Sperrung aus</b></dd>` : ''}
      ${abgesagt ? `<dt>Am ${U.tm(datum)}</dt><dd><b style="color:var(--fehler)">abgesagt</b>${abgesagt.grund ? ' – ' + U.esc(abgesagt.grund) : ''}</dd>` : ''}</dl>`;
    $('#details').showModal();
  }

  function zeigeSperre(s) {
    const zeit = s.zeitVon ? `${U.uhr(s.zeitVon)} – ${U.uhr(s.zeitBis)} Uhr` : 'ganztägig';
    const betroffen = Plan.betroffeneGruppen(s, false).map(g => U.esc(g.name)).join(', ') || '–';
    $('#details-inhalt').innerHTML = `<h2>Sperrung</h2><dl>
      <dt>Wann</dt><dd>${U.tmj(U.datum(s.von))}${s.bis && s.bis !== s.von ? ' – ' + U.tmj(U.datum(s.bis)) : ''}, ${zeit}</dd>
      <dt>Wo</dt><dd>${s.orte.map(id => U.esc(Plan.ort(id)?.name)).join('<br>')}${s.orte.length === 1 && s.teile?.length ? '<br>nur ' + U.esc(Plan.teilText(s.orte[0], s.teile)) : ''}</dd>
      <dt>Grund</dt><dd>${U.esc(s.grund || '–')}</dd>
      <dt>Betroffen</dt><dd>${betroffen}</dd></dl>`;
    $('#details').showModal();
  }

  return { init, render, st, hooks, zeigeSperre };
})();

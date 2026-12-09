/* Hallenplan – Sperrliste der Gemeinde (PDF) importieren. Nur im Bearbeitungsmodus (Vorstand).
   Die PDF wird nur im Browser gelesen (pdf.js) und nicht hochgeladen.
   Aufbau der Liste: Spalte „Zeitraum“, je Halle eine Spalte mit „X“, Spalte „Grund“. */
'use strict';

const SperrImport = (() => {
  const $ = s => document.querySelector(s);

  // Spaltenköpfe der Gemeinde-Liste → Ort im Hallenplan (Aula ist kein Ort → überspringen)
  const SPALTEN = [
    { ort: 'th-alt', worte: ['alt'] },
    { ort: 'th-neu', worte: ['neu'] },
    { ort: 'th-mf',  worte: ['feld', 'arien', 'marienfeld'] },
    { ort: 'th-gs',  worte: ['nbad', 'hallenbad'] },
    { ort: 'sh-gs',  worte: ['mtsch', 'gesa', 'gesamtschule'] },
    { ort: 'platz',  worte: ['platz', 'sportplatz'] },
    { ort: 'aula',   worte: ['aula'] },
  ];

  let pdfjs = null;
  async function ladePdfJs() {
    if (pdfjs) return pdfjs;
    try {
      pdfjs = await import(new URL('lib/pdf.min.js', document.baseURI).href);
      pdfjs.GlobalWorkerOptions.workerSrc = new URL('lib/pdf.worker.min.js', document.baseURI).href;
      return pdfjs;
    } catch (e) {
      throw new Error('Der PDF-Leser konnte nicht geladen werden. Der Import funktioniert im Vereinsportal (nicht über Start.bat).');
    }
  }

  /* ---------- PDF lesen: Wörter mit Position ---------- */
  async function woerter(datei) {
    const lib = await ladePdfJs();
    const doc = await lib.getDocument({ data: new Uint8Array(await datei.arrayBuffer()) }).promise;
    const alle = [];
    for (let n = 1; n <= doc.numPages; n++) {
      const seite = await doc.getPage(n);
      const hoehe = seite.getViewport({ scale: 1 }).height;
      for (const it of (await seite.getTextContent()).items) {
        const t = (it.str || '').trim();
        if (!t) continue;
        // y von oben gemessen; Seiten untereinander hängen
        alle.push({ t, x: it.transform[4], w: it.width || 0, y: (n - 1) * 10000 + (hoehe - it.transform[5]) });
      }
    }
    return alle;
  }

  /* ---------- Tabelle erkennen ---------- */
  function tabelle(w) {
    // Spaltenpositionen aus den Überschriften (stehen oft gedreht/zerstückelt da → nur die x-Position nutzen)
    const spalten = [];
    for (const s of SPALTEN) {
      const treffer = w.filter(o => { const k = o.t.toLowerCase().replace(/[^a-zäöü]/g, ''); return k && s.worte.some(x => k === x || k.endsWith(x)); });
      if (!treffer.length) continue;
      const o = treffer.sort((a, b) => a.y - b.y)[0];   // die oberste Fundstelle ist der Spaltenkopf
      spalten.push({ ort: s.ort, x: o.x });
    }
    if (spalten.length < 3) throw new Error('Die Spalten der Hallen wurden nicht erkannt. Ist das die Sperrliste der Gemeinde?');
    spalten.sort((a, b) => a.x - b.x);
    const ersteSpalte = spalten[0].x, letzteSpalte = spalten[spalten.length - 1].x;

    // Zeilen bilden (gleiche Höhe ± 6)
    const zeilen = [];
    for (const o of [...w].sort((a, b) => a.y - b.y || a.x - b.x)) {
      let z = zeilen.find(z => Math.abs(z.y - o.y) <= 6);
      if (!z) { z = { y: o.y, teile: [] }; zeilen.push(z); }
      z.teile.push(o);
    }
    const ergebnis = [];
    let letzteY = -1e9;
    for (const z of zeilen.sort((a, b) => a.y - b.y)) {
      z.teile.sort((a, b) => a.x - b.x);
      if (z.teile.some(o => /vorbehalten|^stand:/i.test(o.t))) continue;
      const zeitraum = z.teile.filter(o => o.x < ersteSpalte - 15 && !/^x$/i.test(o.t)).map(o => o.t).join(' ');
      const kreuze = z.teile.filter(o => /^x$/i.test(o.t));
      const grund = z.teile.filter(o => o.x > letzteSpalte + 35 && !/^x$/i.test(o.t)).map(o => o.t).join(' ').replace(/\/\s+/g, '/');
      if (!/\d{1,2}\.\s?\d{1,2}\./.test(zeitraum)) {
        // umgebrochener Grund direkt unter einer Zeile
        if (!kreuze.length && grund && ergebnis.length && z.y - letzteY <= 16) ergebnis[ergebnis.length - 1].grund += ' ' + grund;
        continue;
      }
      const orte = [...new Set(kreuze.map(k => {
        const kx = k.x + (k.w || 0) / 2;
        return spalten.reduce((best, s) => Math.abs(s.x - kx) < Math.abs(best.x - kx) ? s : best).ort;
      }))];
      ergebnis.push({ text: zeitraum.replace(/(\d)\.\s+(\d)/g, '$1.$2').replace(/\s+/g, ' ').trim(), orte, grund });
      letzteY = z.y;
    }
    return ergebnis;
  }

  /* ---------- Zeitraum verstehen ---------- */
  // Liefert eine oder mehrere Sperrungen {von, bis, zeitVon, zeitBis} oder null
  function zeitraum(text) {
    const t = text.replace(/–/g, '-');
    const datums = [...t.matchAll(/(\d{1,2})\.(\d{1,2})\.(\d{4})?/g)].map(m => ({ d: +m[1], m: +m[2], j: m[3] ? +m[3] : null, pos: m.index, ende: m.index + m[0].length }));
    if (!datums.length) return null;
    const jahrBekannt = datums.find(d => d.j)?.j || new Date().getFullYear();
    for (let i = datums.length - 1; i >= 0; i--) {
      if (!datums[i].j) datums[i].j = datums[i + 1] ? (datums[i].m > datums[i + 1].m ? datums[i + 1].j - 1 : datums[i + 1].j) : jahrBekannt;
    }
    const iso = d => d.j + '-' + String(d.m).padStart(2, '0') + '-' + String(d.d).padStart(2, '0');
    const zeit = s => { const m = s.match(/(\d{1,2})[:.](\d{2})/); return m ? m[1].padStart(2, '0') + ':' + m[2] : ''; };
    const erstes = datums[0], letztes = datums[datums.length - 1];
    const zwischen = datums.length > 1 ? t.slice(erstes.ende, datums[1].pos) : '';
    const danach = t.slice(letztes.ende);

    // „19.11. ab 17:00 Uhr - 22.11.2026 ganztägig“ → erster Tag ab Uhrzeit, Rest ganztägig
    const abErst = zwischen.match(/ab\s*(\d{1,2}[:.]\d{2})/i);
    if (datums.length > 1 && abErst) {
      const liste = [{ von: iso(erstes), bis: iso(erstes), zeitVon: zeit(abErst[1]), zeitBis: '23:59' }];
      const folgeTag = U.iso(U.plus(U.datum(iso(erstes)), 1));
      if (folgeTag <= iso(letztes)) liste.push({ von: folgeTag, bis: iso(letztes), zeitVon: '', zeitBis: '' });
      return liste;
    }
    const von = iso(erstes), bis = iso(letztes);
    const rest = (datums.length > 1 ? zwischen + ' ' : '') + danach;
    const spanne = rest.match(/(\d{1,2}[:.]\d{2})\s*(?:uhr)?\s*(?:-|bis)\s*(?:ca\.?\s*)?(\d{1,2}[:.]\d{2})/i);
    if (spanne) return [{ von, bis, zeitVon: zeit(spanne[1]), zeitBis: zeit(spanne[2]) }];
    const bisZeit = rest.match(/bis\s*(?:ca\.?\s*)?(\d{1,2}[:.]\d{2})/i);
    if (bisZeit) return [{ von, bis, zeitVon: '00:00', zeitBis: zeit(bisZeit[1]) }];
    const abZeit = rest.match(/ab\s*(?:ca\.?\s*)?(\d{1,2}[:.]\d{2})/i);
    if (abZeit) return [{ von, bis, zeitVon: zeit(abZeit[1]), zeitBis: '23:59' }];
    return [{ von, bis, zeitVon: '', zeitBis: '' }];   // ohne Uhrzeit = ganztägig
  }

  /* ---------- Vorschau ---------- */
  let vorschlaege = [];

  function schonDa(v) {
    return Plan.get().sperrungen.some(s => s.von === v.von && s.bis === v.bis && (s.zeitVon || '') === v.zeitVon && (s.zeitBis || '') === v.zeitBis
      && v.orte.every(o => s.orte.includes(o)));
  }

  function zeitText(v) {
    const f = s => s.split('-').reverse().join('.');
    const tage = v.von === v.bis ? f(v.von) : f(v.von) + ' – ' + f(v.bis);
    return tage + ' · ' + (v.zeitVon ? (v.zeitVon === '00:00' ? 'bis ' + v.zeitBis : v.zeitBis === '23:59' ? 'ab ' + v.zeitVon : v.zeitVon + '–' + v.zeitBis) + ' Uhr' : 'ganztägig');
  }

  function vorschau(zeilen) {
    const heute = U.iso(new Date());
    vorschlaege = [];
    for (const z of zeilen) {
      const zeiten = zeitraum(z.text);
      const orte = z.orte.filter(o => o !== 'aula' && Plan.ort(o));
      const nurAula = z.orte.length && !orte.length;
      if (!zeiten) { vorschlaege.push({ z, fehler: 'Zeitraum nicht erkannt', orte, grund: z.grund }); continue; }
      zeiten.forEach(zt => {
        const v = { z, ...zt, orte, grund: z.grund, aula: z.orte.includes('aula') };
        if (nurAula) v.hinweis = 'nur Aula – übersprungen';
        else if (!orte.length) v.hinweis = 'keine Halle angekreuzt';
        else if (v.bis < heute) v.hinweis = 'liegt in der Vergangenheit';
        else if (schonDa(v)) v.hinweis = 'schon eingetragen';
        v.an = !v.hinweis;
        vorschlaege.push(v);
      });
    }
    // Neue Sperrungen zuerst, danach Übersprungenes
    vorschlaege.sort((a, b) => (b.an ? 1 : 0) - (a.an ? 1 : 0));
    zeichnen();
    $('#dlg-import').showModal();
  }

  function zeichnen() {
    const orte = Plan.get().orte;
    const n = vorschlaege.filter(v => v.an && !v.fehler).length;
    $('#import-liste').innerHTML = vorschlaege.length ? vorschlaege.map((v, i) => `
      <tr class="${v.an ? '' : 'aus'}">
        <td><input type="checkbox" data-i="${i}" ${v.an ? 'checked' : ''} ${v.fehler || !v.orte.length ? 'disabled' : ''}></td>
        <td><strong>${U.esc(v.fehler ? v.z.text : zeitText(v))}</strong><small>${U.esc(v.z.text)}</small></td>
        <td>${v.fehler ? '' : orte.map(o => `<label class="imp-ort"><input type="checkbox" data-ort="${i}|${U.esc(o.id)}" ${v.orte.includes(o.id) ? 'checked' : ''}>${U.esc(o.kurz || o.name)}</label>`).join('')}${v.aula ? '<span class="imp-aula">Aula (übersprungen)</span>' : ''}</td>
        <td><input type="text" data-grund="${i}" value="${U.esc(v.grund)}"></td>
        <td>${v.fehler ? `<span class="imp-hinweis fehler">${U.esc(v.fehler)}</span>` : v.hinweis ? `<span class="imp-hinweis">${U.esc(v.hinweis)}</span>` : '<span class="imp-hinweis neu">neu</span>'}</td>
      </tr>`).join('') : '<tr><td colspan="5">In der PDF wurden keine Sperrungen gefunden.</td></tr>';
    $('#import-uebernehmen').textContent = n === 1 ? '1 Sperrung übernehmen' : n + ' Sperrungen übernehmen';
    $('#import-uebernehmen').disabled = !n;
  }

  async function uebernehmen() {
    const d = Plan.get();
    const neu = vorschlaege.filter(v => v.an && !v.fehler && v.orte.length).map(v => ({
      id: U.id(), orte: v.orte, von: v.von, bis: v.bis, zeitVon: v.zeitVon, zeitBis: v.zeitBis, grund: (v.grund || '').trim(), teile: [],
    }));
    if (!neu.length) return;
    d.sperrungen.push(...neu);
    await Bearbeiten.speichern();
    $('#dlg-import').close();
    const tsv = [...new Set(neu.flatMap(s => Plan.betroffeneGruppen(s, true).map(g => g.name)))];
    Bearbeiten.toast(`${neu.length} Sperrung${neu.length === 1 ? '' : 'en'} übernommen.` + (tsv.length ? ` Betroffen: ${tsv.join(', ')}` : ' Keine TSV-Gruppe betroffen.'));
    Ansicht.render();
  }

  /* ---------- Einbau in die Seite ---------- */
  function init() {
    const knopf = document.createElement('button');
    knopf.className = 'btn bearbeiten-only';
    knopf.id = 'btn-import';
    knopf.textContent = 'Sperrliste importieren';
    knopf.title = 'PDF-Sperrliste der Gemeinde einlesen';
    $('#btn-sperre-neu').after(knopf);

    const datei = document.createElement('input');
    datei.type = 'file'; datei.accept = 'application/pdf,.pdf'; datei.hidden = true;
    document.body.append(datei);

    const dlg = document.createElement('dialog');
    dlg.id = 'dlg-import';
    dlg.className = 'dlg-import';
    dlg.innerHTML = `
      <form method="dialog">
        <h2>Sperrliste importieren</h2>
        <p class="imp-info">Bitte prüfen: Angehakte Zeilen werden als Sperrung eingetragen. Hallen und Grund lassen sich hier noch korrigieren.
          Bereits eingetragene und vergangene Termine sind abgewählt, die Aula wird übersprungen.</p>
        <div class="imp-tabelle"><table>
          <thead><tr><th></th><th>Zeitraum</th><th>Hallen</th><th>Grund</th><th></th></tr></thead>
          <tbody id="import-liste"></tbody>
        </table></div>
        <div class="knoepfe">
          <button class="btn" value="abbrechen">Abbrechen</button>
          <button class="btn btn-primaer" id="import-uebernehmen" type="button">Übernehmen</button>
        </div>
      </form>`;
    document.body.append(dlg);

    knopf.onclick = () => { datei.value = ''; datei.click(); };
    datei.onchange = async () => {
      const f = datei.files[0];
      if (!f) return;
      try {
        knopf.disabled = true; knopf.textContent = 'PDF wird gelesen …';
        vorschau(tabelle(await woerter(f)));
      } catch (e) {
        Bearbeiten.toast(e.message || 'Die PDF konnte nicht gelesen werden.', 'fehler');
      } finally {
        knopf.disabled = false; knopf.textContent = 'Sperrliste importieren';
      }
    };
    dlg.addEventListener('change', e => {
      const t = e.target;
      if (t.dataset.i !== undefined) { vorschlaege[+t.dataset.i].an = t.checked; zeichnen(); }
      if (t.dataset.ort) {
        const [i, ort] = t.dataset.ort.split('|'), v = vorschlaege[+i];
        v.orte = t.checked ? [...new Set([...v.orte, ort])] : v.orte.filter(o => o !== ort);
        if (!v.orte.length) v.an = false;
        zeichnen();
      }
    });
    dlg.addEventListener('input', e => { if (e.target.dataset.grund !== undefined) vorschlaege[+e.target.dataset.grund].grund = e.target.value; });
    $('#import-uebernehmen').onclick = uebernehmen;
  }

  return { init, zeitraum, tabelle, woerter };
})();

SperrImport.init();

/* Hallenplan – Bearbeitungsmodus (nur für den Vorstand).
   Speichert direkt in app/daten.js (File System Access API, Edge/Chrome).
   Der Dateizugriff wird in IndexedDB gemerkt, damit man die Datei nur einmal auswählen muss. */
'use strict';

// Im Vereinsportal wird window.HALLENPLAN_SPEICHER (Speichern auf dem Server) gesetzt; lokal bleibt die Dateivariante.
const Speicher = window.HALLENPLAN_SPEICHER || (() => {
  const IDB = 'tsv-hallenplan', STORE = 'handles';
  let handle = null;

  function idb(modus, fn) {
    return new Promise((ok, fehler) => {
      const r = indexedDB.open(IDB, 1);
      r.onupgradeneeded = () => r.result.createObjectStore(STORE);
      r.onerror = () => fehler(r.error);
      r.onsuccess = () => {
        const tx = r.result.transaction(STORE, modus);
        const q = fn(tx.objectStore(STORE));
        tx.oncomplete = () => ok(q && q.result);
        tx.onerror = () => fehler(tx.error);
      };
    });
  }

  const unterstuetzt = () => typeof window.showOpenFilePicker === 'function';

  async function verbinden() {
    if (!handle) handle = await idb('readonly', s => s.get('daten')).catch(() => null);
    if (handle) {
      const p = await handle.requestPermission({ mode: 'readwrite' });
      if (p === 'granted') return true;
    }
    const [h] = await window.showOpenFilePicker({
      id: 'hallenplan', types: [{ description: 'Hallenplan-Daten', accept: { 'text/javascript': ['.js'] } }],
    });
    if (h.name !== 'daten.js') throw new Error('Bitte die Datei „daten.js“ im Ordner „app“ auswählen.');
    if ((await h.requestPermission({ mode: 'readwrite' })) !== 'granted') throw new Error('Kein Schreibzugriff erteilt.');
    handle = h;
    await idb('readwrite', s => s.put(h, 'daten'));
    return true;
  }

  // Liest die aktuelle daten.js (falls sie seit dem Laden der Seite geändert wurde)
  async function lesen() {
    const text = await (await handle.getFile()).text();
    const fake = {};
    new Function('window', text)(fake);
    return fake.HALLENDATEN;
  }

  function serialisieren(d) {
    const zeile = o => '    ' + JSON.stringify(o);
    return `/* Daten des Hallenplans – wird vom Bearbeitungsmodus automatisch geschrieben.
   Gespeichert am ${new Date().toLocaleString('de-DE')} */
window.HALLENDATEN = {
  "version": ${d.version || 1},
  "stand": ${JSON.stringify(d.stand)},
  "abteilungen": ${JSON.stringify(d.abteilungen || [])},
  "orte": [
${d.orte.map(zeile).join(',\n')}
  ],
  "belegungen": [
${d.belegungen.map(zeile).join(',\n')}
  ],
  "sperrungen": [
${d.sperrungen.map(zeile).join(',\n')}
  ],
  "einzeltermine": [
${(d.einzeltermine || []).map(zeile).join(',\n')}
  ],
  "absagen": [
${(d.absagen || []).map(zeile).join(',\n')}
  ]
};
`;
  }

  async function schreiben(d) {
    const w = await handle.createWritable();
    await w.write(serialisieren(d));
    await w.close();
  }

  function herunterladen(d) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([serialisieren(d)], { type: 'text/javascript' }));
    a.download = 'daten.js'; a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  }

  return { unterstuetzt, verbinden, lesen, schreiben, herunterladen, aktiv: () => !!handle };
})();

const Bearbeiten = (() => {
  const $ = s => document.querySelector(s);
  let aktiv = false;

  function toast(text, art = 'ok') {
    const t = document.createElement('div');
    t.className = 'toast ' + art; t.textContent = text;
    $('#toasts').append(t);
    setTimeout(() => t.remove(), art === 'ok' ? 3500 : 7000);
  }

  function status(text, art) { const s = $('#speicherstatus'); s.textContent = text; s.className = 'speicherstatus ' + art; }

  async function speichern() {
    const d = Plan.get();
    d.stand = U.iso(new Date());
    if (!Speicher.aktiv()) { Speicher.herunterladen(d); status('Als Download gespeichert', 'warn'); return; }
    try {
      await Speicher.schreiben(d);
      status('Gespeichert ' + new Date().toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }), 'ok');
    } catch (e) {
      status('Nicht gespeichert', 'warn');
      toast('Speichern fehlgeschlagen: ' + e.message, 'fehler');
    }
  }

  async function starten() {
    if (aktiv) { beenden(); return; }
    if (!Speicher.unterstuetzt()) {
      toast('Dieser Browser kann nicht direkt speichern. Änderungen werden als daten.js heruntergeladen und müssen in den Ordner „app“ kopiert werden.', 'warn');
    } else {
      try {
        await Speicher.verbinden();
        // Stand aus der Datei übernehmen, falls jemand sie inzwischen geändert hat
        const frisch = await Speicher.lesen();
        if (frisch) Plan.laden(frisch);
      } catch (e) {
        if (e.name !== 'AbortError') toast(e.message, 'fehler');
        return;
      }
    }
    aktiv = true;
    document.body.classList.add('bearbeiten');
    $('#btn-bearbeiten').classList.add('aktiv');
    $('#btn-bearbeiten').textContent = 'Bearbeiten beenden';
    status(Speicher.aktiv() ? (window.HALLENPLAN_SPEICHER ? 'Speichert im Vereinsportal' : 'Verbunden mit daten.js') : 'Speichern per Download', Speicher.aktiv() ? 'ok' : 'warn');
    Ansicht.hooks.eintragKlick = (b, datum) => belegungDialog(b, datum);
    Ansicht.hooks.sperreKlick = s => sperrDialog(s);
    Ansicht.hooks.leerKlick = (ortId, datum, zeit, teil) => belegungDialog({ ort: ortId, tag: U.wochentag(datum), von: zeit, bis: U.hhmm(U.min(zeit) + 90), art: 'tsv', nutzer: 'TSV Much', teile: teil ? [teil] : [] }, datum);
    Ansicht.hooks.ausnahmeAktionen = i => i.typ === 'einzel'
      ? `<div class="aktionen"><button class="btn" data-ausnahme-zeigen="${i.datum}|${i.ort}">Im Plan zeigen</button><button class="btn" data-einzel-edit="${i.x.id}">Ändern</button><button class="btn btn-gefahr" data-einzel-loeschen="${i.x.id}">Löschen</button></div>`
      : `<div class="aktionen"><button class="btn" data-ausnahme-zeigen="${i.datum}|${i.ort}">Im Plan zeigen</button><button class="btn" data-absage-zurueck="${i.x.id}">Absage zurücknehmen</button></div>`;
    Ansicht.hooks.sperrAktionen = s => `<div class="aktionen"><button class="btn" data-sperre-zeigen="${s.id}">Im Plan zeigen</button><button class="btn" data-sperre-edit="${s.id}">Ändern</button><button class="btn btn-gefahr" data-sperre-loeschen="${s.id}">Löschen</button></div>`;
    Ansicht.hooks.nachRender = verdrahteListe;
    Ansicht.render();
  }

  function beenden() {
    aktiv = false;
    document.body.classList.remove('bearbeiten');
    $('#btn-bearbeiten').classList.remove('aktiv');
    $('#btn-bearbeiten').textContent = 'Bearbeiten';
    Object.assign(Ansicht.hooks, { eintragKlick: null, sperreKlick: null, leerKlick: null, nachRender: null, sperrAktionen: standardAktionen, ausnahmeAktionen: standardAusnahmeAktionen });
    Ansicht.render();
  }

  function verdrahteListe() {
    document.querySelectorAll('[data-sperre-edit]').forEach(b => b.onclick = () => sperrDialog(Plan.get().sperrungen.find(s => s.id === b.dataset.sperreEdit)));
    document.querySelectorAll('[data-sperre-loeschen]').forEach(b => b.onclick = () => sperreLoeschen(b.dataset.sperreLoeschen));
    const d = Plan.get();
    document.querySelectorAll('[data-einzel-edit]').forEach(b => b.onclick = () => { const e = Plan.eintrag(b.dataset.einzelEdit); belegungDialog(e, U.datum(e.datum)); });
    document.querySelectorAll('[data-einzel-loeschen]').forEach(b => b.onclick = async () => {
      const e = Plan.eintrag(b.dataset.einzelLoeschen);
      if (!confirm(`Einzeltermin „${e.gruppe || e.nutzer}“ am ${U.tmj(U.datum(e.datum))} löschen?`)) return;
      d.einzeltermine.splice(d.einzeltermine.indexOf(e), 1);
      await speichern(); neuZeichnen(); toast('Einzeltermin gelöscht.');
    });
    document.querySelectorAll('[data-absage-zurueck]').forEach(b => b.onclick = async () => {
      d.absagen.splice(d.absagen.findIndex(a => a.id === b.dataset.absageZurueck), 1);
      await speichern(); neuZeichnen(); toast('Absage zurückgenommen. Der Termin findet wieder statt.');
    });
  }

  async function sperreLoeschen(id) {
    const liste = Plan.get().sperrungen;
    const i = liste.findIndex(s => s.id === id);
    if (i < 0) return;
    const s = liste[i];
    const wann = U.tmj(U.datum(s.von)) + (s.bis && s.bis !== s.von ? ' – ' + U.tmj(U.datum(s.bis)) : '');
    if (!confirm(`Sperrung vom ${wann}${s.grund ? ' (' + s.grund + ')' : ''} löschen?`)) return;
    liste.splice(i, 1);
    await speichern(); neuZeichnen(); toast('Sperrung gelöscht.');
  }

  const neuZeichnen = () => Ansicht.render();
  let standardAktionen, standardAusnahmeAktionen;

  /* ---------- Sperrung ---------- */
  function sperrDialog(s) {
    const d = Plan.get();
    const neu = !s;
    const f = $('#form-sperre');
    f.reset();
    $('#sperre-titel').textContent = neu ? 'Sperrung eintragen' : 'Sperrung ändern';
    $('#sperre-orte').innerHTML = d.orte.map(o => `<label><input type="checkbox" name="ort" value="${o.id}"> ${U.esc(o.name)}</label>`).join('');
    const vorschlag = Ansicht.st.modus === 'woche' ? [Ansicht.st.ort] : [];
    const orte = s ? s.orte : vorschlag;
    f.querySelectorAll('[name=ort]').forEach(c => c.checked = orte.includes(c.value));
    f.von.value = s?.von || U.iso(U.plus(Ansicht.st.montag, Ansicht.st.modus === 'tag' ? Ansicht.st.tag : 0));
    f.bis.value = s?.bis && s.bis !== s.von ? s.bis : '';
    f.ganztags.checked = s ? !s.zeitVon : false;
    f.zeitVon.value = s?.zeitVon || '';
    f.zeitBis.value = s?.zeitBis || '';
    f.grund.value = s?.grund || '';
    $('#sperre-loeschen').hidden = neu;
    $('#sperre-weiter').hidden = !neu;
    zeitFelder();
    f.ganztags.onchange = zeitFelder;
    // Hallenteile nur anbieten, wenn genau ein Ort mit Teilen gewählt ist
    const teileAktualisieren = (vorbelegt) => {
      const gewaehlt = [...f.querySelectorAll('[name=ort]:checked')].map(c => Plan.ort(c.value));
      const o = gewaehlt.length === 1 && gewaehlt[0].teile?.length ? gewaehlt[0] : null;
      $('#sperre-teile-feld').hidden = !o;
      const alt = vorbelegt || [...f.querySelectorAll('[name=teil]:checked')].map(c => c.value);
      $('#sperre-teile').innerHTML = o ? o.teile.map(t => `<label><input type="checkbox" name="teil" value="${t.id}" ${alt.includes(t.id) ? 'checked' : ''}> ${U.esc(t.name)}</label>`).join('') : '';
    };
    teileAktualisieren(s?.teile || []);
    $('#sperre-orte').onchange = () => teileAktualisieren();

    const uebernehmen = async (weiter) => {
      const ortIds = [...f.querySelectorAll('[name=ort]:checked')].map(c => c.value);
      if (!ortIds.length) { toast('Bitte mindestens einen Ort auswählen.', 'warn'); return false; }
      if (!f.reportValidity()) return false;
      if (f.bis.value && f.bis.value < f.von.value) { toast('„Bis“ liegt vor „Von“.', 'warn'); return false; }
      if (!f.ganztags.checked && f.zeitBis.value <= f.zeitVon.value) { toast('Die Endzeit muss nach der Startzeit liegen.', 'warn'); return false; }
      const eintrag = {
        id: s?.id || U.id(), orte: ortIds, von: f.von.value, bis: f.bis.value || f.von.value,
        zeitVon: f.ganztags.checked ? '' : f.zeitVon.value, zeitBis: f.ganztags.checked ? '' : f.zeitBis.value,
        grund: f.grund.value.trim(),
        teile: $('#sperre-teile-feld').hidden ? [] : [...f.querySelectorAll('[name=teil]:checked')].map(c => c.value),
      };
      if (eintrag.teile.length && eintrag.teile.length === Plan.ort(ortIds[0]).teile.length) eintrag.teile = [];
      if (neu) d.sperrungen.push(eintrag); else Object.assign(s, eintrag);
      await speichern();
      const tsv = Plan.betroffeneGruppen(eintrag, true).map(g => g.name);
      toast(tsv.length ? `Sperrung gespeichert. Betroffen: ${tsv.join(', ')}` : 'Sperrung gespeichert. Keine TSV-Gruppe betroffen.');
      neuZeichnen();
      if (weiter) { f.von.value = ''; f.bis.value = ''; f.zeitVon.value = ''; f.zeitBis.value = ''; f.von.focus(); }
      return true;
    };
    $('#sperre-speichern').onclick = async e => { e.preventDefault(); if (await uebernehmen(false)) $('#dlg-sperre').close(); };
    $('#sperre-weiter').onclick = async e => { e.preventDefault(); await uebernehmen(true); };
    $('#sperre-loeschen').onclick = async e => {
      e.preventDefault();
      if (!confirm('Diese Sperrung löschen?')) return;
      d.sperrungen.splice(d.sperrungen.indexOf(s), 1);
      await speichern(); neuZeichnen(); $('#dlg-sperre').close(); toast('Sperrung gelöscht.');
    };
    $('#dlg-sperre').showModal();
  }

  function zeitFelder() {
    const f = $('#form-sperre');
    const g = f.ganztags.checked;
    f.zeitVon.disabled = f.zeitBis.disabled = g;
    f.zeitVon.required = f.zeitBis.required = !g;
  }

  /* ---------- Belegung ---------- */
  // b = Wochenbelegung, Einzeltermin oder Vorlage für Neues; datum = angeklickter Tag (Date)
  function belegungDialog(b, datum) {
    const d = Plan.get();
    const neu = !b.id;
    const istEinzel = !neu && Plan.istEinzel(b);
    const istWoche = !neu && !istEinzel;
    const f = $('#form-belegung');
    f.reset();
    $('#belegung-titel').textContent = neu ? 'Termin hinzufügen' : istEinzel ? 'Einzeltermin ändern' : 'Belegung ändern';
    f.datum.value = istEinzel ? b.datum : (datum ? U.iso(datum) : '');
    const absage = istWoche && datum ? Plan.absageAm(b, datum) : null;
    // „Gilt für“: bei Wochenterminen nur anbieten, wenn ein Tag angeklickt wurde
    $('#typ-feld').hidden = istEinzel || (istWoche && !datum);
    $('#typ-einmal-text').textContent = istWoche && datum ? `nur am ${TAGE_KURZ[U.wochentag(datum)]} ${U.tmj(datum)}` : 'nur an einem Datum';
    $('#typ-woche-text').textContent = istWoche ? 'jede Woche (Wochenplan ändern)' : 'jede Woche';
    f.querySelector(`[name=typ][value=${istEinzel ? 'einmal' : 'woche'}]`).checked = true;
    const typ = () => f.querySelector('[name=typ]:checked').value;
    const typAktualisieren = () => {
      const t = typ();
      f.classList.toggle('einmal', t === 'einmal'); f.classList.toggle('woche', t === 'woche');
      $('#belegung-loeschen').hidden = neu || (istWoche && t === 'einmal');
      $('#belegung-absagen').hidden = !(istWoche && datum && t === 'einmal' && !absage);
      $('#belegung-zuruecknehmen').hidden = !absage;
      $('#hinweis-verlegen').hidden = !(istWoche && t === 'einmal');
      $('#absage-grund-feld').hidden = !(istWoche && t === 'einmal' && !absage);
      f.datum.required = t === 'einmal';
    };
    f.querySelectorAll('[name=typ]').forEach(r => r.onchange = typAktualisieren);
    typAktualisieren();
    f.ort.innerHTML = d.orte.map(o => `<option value="${o.id}">${U.esc(o.name)}</option>`).join('');
    f.tag.innerHTML = TAGE.map((t, i) => `<option value="${i}">${t}</option>`).join('');
    f.art.innerHTML = Object.entries(ARTEN).map(([k, v]) => `<option value="${k}">${v}</option>`).join('');
    f.ort.value = b.ort || Ansicht.st.ort; f.tag.value = b.tag ?? 0;
    f.von.value = b.von || ''; f.bis.value = b.bis || '';
    f.nutzer.value = b.nutzer || ''; f.gruppe.value = b.gruppe || '';
    f.art.value = b.art || 'tsv'; f.hinweis.value = b.hinweis || '';
    // Abteilung (nur TSV): fest eingetragen oder Vorschlag
    $('#abteilungsliste').innerHTML = d.abteilungen.map(a => `<option value="${U.esc(a)}">`).join('');
    const vorschlag = Plan.abteilungVorschlag(b);
    f.abteilung.value = b.abteilung || '';
    f.abteilung.placeholder = vorschlag ? `Vorschlag: ${vorschlag}` : 'bitte wählen';
    $('#abteilung-hinweis').textContent = !b.abteilung && vorschlag ? 'Leer lassen = Vorschlag übernehmen' : '';
    const artAktualisieren = () => { $('#abteilung-feld').hidden = f.art.value !== 'tsv'; };
    f.art.onchange = artAktualisieren; artAktualisieren();
    const [sv, sb] = (b.saison || '/').split('/');
    const anzeige = x => x ? x.split('-').reverse().join('.') : '';
    f.saisonVon.value = anzeige(sv); f.saisonBis.value = anzeige(sb);
    const teileAktualisieren = (vorbelegt) => {
      const o = Plan.ort(f.ort.value);
      const hat = !!o.teile?.length;
      $('#belegung-teile-feld').hidden = !hat;
      const alt = vorbelegt || [...f.querySelectorAll('[name=teil]:checked')].map(c => c.value);
      $('#belegung-teile').innerHTML = hat ? o.teile.map(t => `<label><input type="checkbox" name="teil" value="${t.id}" ${alt.includes(t.id) ? 'checked' : ''}> ${U.esc(t.name)}</label>`).join('') : '';
    };
    teileAktualisieren(b.teile || []);
    f.ort.onchange = () => teileAktualisieren([]);

    $('#belegung-speichern').onclick = async e => {
      e.preventDefault();
      if (!f.reportValidity()) return;
      if (f.bis.value <= f.von.value) { toast('Die Endzeit muss nach der Startzeit liegen.', 'warn'); return; }
      if (typ() === 'einmal' && !f.datum.value) { toast('Bitte ein Datum angeben.', 'warn'); return; }
      const parse = x => { const m = x.trim().match(/^(\d{1,2})\.(\d{1,2})\.?$/); return m ? m[2].padStart(2, '0') + '-' + m[1].padStart(2, '0') : null; };
      let saison = '';
      if (f.saisonVon.value.trim() || f.saisonBis.value.trim()) {
        const a = parse(f.saisonVon.value), z = parse(f.saisonBis.value);
        if (!a || !z) { toast('Zeitraum bitte als TT.MM. angeben, z. B. 01.10. bis 31.03.', 'warn'); return; }
        saison = a + '/' + z;
      }
      const eintrag = {
        id: b.id || U.id(), ort: f.ort.value, tag: +f.tag.value, von: f.von.value, bis: f.bis.value,
        nutzer: f.nutzer.value.trim(), gruppe: f.gruppe.value.trim(), art: f.art.value, saison, hinweis: f.hinweis.value.trim(),
        teile: [...f.querySelectorAll('[name=teil]:checked')].map(c => c.value),
        abteilung: f.art.value === 'tsv' ? f.abteilung.value.trim() : '',
      };
      if (eintrag.abteilung && !d.abteilungen.includes(eintrag.abteilung)) { d.abteilungen.push(eintrag.abteilung); d.abteilungen.sort((a, b) => a.localeCompare(b, 'de')); }
      let meldung;
      if (typ() === 'woche') {
        if (neu) d.belegungen.push(eintrag); else Object.assign(b, eintrag);
        meldung = neu ? 'Belegung hinzugefügt (jede Woche).' : 'Wochenplan geändert (gilt für jede Woche).';
      } else {
        const einzel = { id: istEinzel ? b.id : U.id(), ort: eintrag.ort, datum: f.datum.value, von: eintrag.von, bis: eintrag.bis,
          nutzer: eintrag.nutzer, gruppe: eintrag.gruppe, art: eintrag.art, hinweis: eintrag.hinweis, teile: eintrag.teile, abteilung: eintrag.abteilung };
        if (istEinzel) { Object.assign(b, einzel); meldung = 'Einzeltermin geändert.'; }
        else {
          d.einzeltermine.push(einzel);
          if (istWoche && !absage) d.absagen.push({ id: U.id(), belegung: b.id, datum: U.iso(datum), grund: f.absageGrund.value.trim() || 'verlegt' });
          meldung = istWoche ? `Nur am ${U.tmj(datum)} geändert. Der Wochenplan bleibt gleich.` : 'Einzeltermin hinzugefügt.';
        }
      }
      await speichern(); neuZeichnen(); $('#dlg-belegung').close();
      toast(meldung);
    };
    $('#belegung-loeschen').onclick = async e => {
      e.preventDefault();
      if (istEinzel) {
        if (!confirm('Diesen Einzeltermin löschen?')) return;
        d.einzeltermine.splice(d.einzeltermine.indexOf(b), 1);
      } else {
        if (!confirm('Diese Belegung aus dem Wochenplan löschen? Sie entfällt dann in JEDER Woche.')) return;
        d.belegungen.splice(d.belegungen.indexOf(b), 1);
        d.absagen = d.absagen.filter(a => a.belegung !== b.id);
      }
      await speichern(); neuZeichnen(); $('#dlg-belegung').close(); toast(istEinzel ? 'Einzeltermin gelöscht.' : 'Belegung gelöscht.');
    };
    $('#belegung-absagen').onclick = async e => {
      e.preventDefault();
      d.absagen.push({ id: U.id(), belegung: b.id, datum: U.iso(datum), grund: f.absageGrund.value.trim() });
      await speichern(); neuZeichnen(); $('#dlg-belegung').close(); toast(`Termin am ${U.tmj(datum)} abgesagt.`);
    };
    $('#belegung-zuruecknehmen').onclick = async e => {
      e.preventDefault();
      d.absagen.splice(d.absagen.indexOf(absage), 1);
      await speichern(); neuZeichnen(); $('#dlg-belegung').close(); toast('Absage zurückgenommen.');
    };
    $('#dlg-belegung').showModal();
  }

  function init() {
    standardAktionen = Ansicht.hooks.sperrAktionen;
    standardAusnahmeAktionen = Ansicht.hooks.ausnahmeAktionen;
    $('#btn-bearbeiten').hidden = false;
    $('#btn-bearbeiten').onclick = starten;
    $('#btn-sperre-neu').onclick = () => sperrDialog(null);
    $('#btn-belegung-neu').onclick = () => {
      const tag = Ansicht.st.modus === 'tag' ? Ansicht.st.tag : 0;
      belegungDialog({ ort: Ansicht.st.ort, tag, art: 'tsv', nutzer: 'TSV Much' }, U.plus(Ansicht.st.montag, tag));
    };
    document.querySelectorAll('dialog [data-schliessen]').forEach(b => b.onclick = e => { e.preventDefault(); b.closest('dialog').close(); });
  }

  return { init, speichern, toast };   // speichern/toast nutzt auch der PDF-Import (js/import.js)
})();

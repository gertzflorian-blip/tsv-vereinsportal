(function () {
    'use strict';
    var root = document.getElementById('tsvp');
    if (!root) return;

    var euro = function (v) {
        return v.toLocaleString('de-DE', { style: 'currency', currency: 'EUR' });
    };

    var zahl = function (v) { return parseFloat(String(v || '').replace(',', '.')) || 0; };

    function stundenAus(von, bis) {
        if (!von || !bis) return 0;
        var a = von.split(':'), b = bis.split(':');
        var min = (parseInt(b[0], 10) * 60 + parseInt(b[1], 10)) - (parseInt(a[0], 10) * 60 + parseInt(a[1], 10));
        return min > 0 ? Math.round(min / 60 * 100) / 100 : 0;
    }

    function updateSumme(form) {
        if (!form) return;
        if (form.hasAttribute('data-tsvp-abrechnung')) {
            var satz = parseFloat(form.getAttribute('data-satz')) || 0;
            var km = parseFloat(form.getAttribute('data-km')) || 0;
            var h = 0, tage = 0;
            var verg = 0;
            var tageMit = {};
            var teile = {}, teilFolge = [];   // Stunden je Gruppe/Satz für die Aufschlüsselung
            form.querySelectorAll(form.querySelector('[data-tage]') ? '[data-zelle]' : '[data-row]').forEach(function (r) {
                var feldStd = r.querySelector('[data-tag-std]');
                var std = feldStd ? zahl(feldStd.value) : stundenAus(r.querySelector('[name="von[]"]').value, r.querySelector('[name="bis[]"]').value);
                if (std < 0 || std > 12) std = 0;
                var out = r.querySelector('[data-std]');
                if (out) out.textContent = std ? std.toLocaleString('de-DE') : '–';
                var q = r.querySelector('[data-qual]');
                var s = r.hasAttribute('data-satz') ? (parseFloat(r.getAttribute('data-satz')) || 0)
                    : (q ? (parseFloat(q.options[q.selectedIndex].getAttribute('data-satz')) || 0) : satz);
                if (std) {
                    h += std; verg += std * s;
                    var tn = r.querySelector('[data-zelle-name]'); tn = tn ? tn.textContent.trim() : '';
                    var tk = tn + '|' + s;
                    if (!teile[tk]) { teile[tk] = { name: tn, satz: s, h: 0 }; teilFolge.push(tk); }
                    teile[tk].h += std;
                    var dt = r.querySelector('[data-tag-datum]');
                    var key = dt ? dt.value : String(Math.random());
                    if (!tageMit[key]) { tageMit[key] = true; tage++; }   // Fahrtkosten: Tage, nicht Gruppen
                }
            });
            var fahrt = 0;
            var an = form.querySelector('[data-fahrt]');
            var felder = form.querySelector('[data-fahrt-felder]');
            if (an && felder) {
                felder.hidden = !an.checked;
                var t = felder.querySelector('[data-fahrt-tage]');
                t.required = an.checked;
                felder.querySelector('[data-fahrt-km]').required = an.checked;
                if (an.checked && !t.dataset.manuell) t.value = tage || '';
                t.max = Math.max(tage, 1);
                if (an.checked) fahrt = zahl(t.value) * zahl(felder.querySelector('[data-fahrt-km]').value) * km;
            }
            form.querySelector('[data-sum-h]').textContent = h.toLocaleString('de-DE');
            var tbox = form.querySelector('[data-sum-teile]'), ssatz = form.querySelector('[data-sum-satz]');
            var saetze = {}; teilFolge.forEach(function (k) { saetze[teile[k].satz] = 1; });
            var aufteilen = teilFolge.length > 1 && Object.keys(saetze).length > 1;
            if (tbox) {
                tbox.hidden = !aufteilen;
                tbox.innerHTML = aufteilen ? teilFolge.map(function (k) {
                    var t = teile[k], div = document.createElement('div');
                    div.className = 'tsvp-total__teil';
                    div.innerHTML = '<span></span><span class="num"></span>';
                    div.firstChild.textContent = t.h.toLocaleString('de-DE') + ' Std.' + (t.name ? ' ' + t.name : '') + ' × ' + euro(t.satz);
                    div.lastChild.textContent = euro(t.h * t.satz);
                    return div.outerHTML;
                }).join('') : '';
            }
            if (ssatz) ssatz.hidden = aufteilen;
            var fz = form.querySelector('[data-sum-fahrt-zeile]');
            if (fz) { fz.hidden = !fahrt; form.querySelector('[data-sum-fahrt]').textContent = euro(fahrt); }
            form.querySelector('[data-sum-eur]').textContent = euro(verg + fahrt);
            // Minijob: Mindestlohn und monatliche Verdienstgrenze prüfen (nur Hinweis)
            var mjh = form.querySelector('[data-minijob-grenze-hinweis]');
            if (mjh) {
                var gz = {}; try { gz = JSON.parse(form.getAttribute('data-grenzen') || '{}'); } catch (err) {}
                var jsel = form.querySelector('[data-abjahr]');
                var w = gz[jsel ? jsel.value : ''] || gz[Object.keys(gz).pop()] || [0, 0];
                var txt = [];
                if (w[0] && satz && satz < w[0]) txt.push('Der Stundensatz von ' + euro(satz) + ' liegt unter dem Mindestlohn von ' + euro(w[0]) + ' (' + (jsel ? jsel.value : '') + ').');
                if (w[1] && verg > w[1]) txt.push('Der Monatsbetrag von ' + euro(verg) + ' liegt über der Minijob-Grenze von ' + euro(w[1]) + '.');
                mjh.hidden = !txt.length;
                mjh.textContent = txt.join(' ');
            }
        }
        if (form.hasAttribute('data-tsvp-antrag')) {
            var summe = 0;
            form.querySelectorAll('[name="pos_betrag[]"]').forEach(function (i) { summe += zahl(i.value); });
            form.querySelector('[data-antrag-summe]').textContent = euro(summe);
        }
        if (form.hasAttribute('data-tsvp-kurs')) {
            var gesamt = 0;
            form.querySelectorAll('.tsvp-einnahme').forEach(function (z) {
                var w = zahl(z.querySelector('[data-kurs-anz]').value) * zahl(z.querySelector('[data-kurs-betrag]').value);
                z.querySelector('[data-kurs-zeile]').textContent = euro(w);
                gesamt += w;
            });
            form.querySelector('[data-kurs-summe]').textContent = euro(gesamt);
        }
    }

    function setMonatsgrenzen(form) {
        if (form && form.querySelector('[data-abjahr]')) { baueTage(form); return; }
        var q = form && form.querySelector('[data-quartal]');
        if (!q) return;
        var o = q.options[q.selectedIndex];
        form.querySelectorAll('input[name="datum[]"]').forEach(function (i) {
            i.min = o.getAttribute('data-von');
            i.max = o.getAttribute('data-bis');
        });
    }

    /* Abrechnung: Jahr + Monat wählen, Tage des Monats zeigen – nur Stunden eintragen.
       Alle Tage des Jahres stehen im Formular, sichtbar ist nur der gewählte Monat. */
    var WTAG = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
    var MONAT = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    function zwei(n) { return (n < 10 ? '0' : '') + n; }
    function kalender(form) {
        if (form._tsvpKal === undefined) {
            try { form._tsvpKal = JSON.parse(form.getAttribute('data-kalender') || 'null'); } catch (err) { form._tsvpKal = null; }
        }
        return form._tsvpKal || { gruppen: [], sperrungen: [], absagen: [], feiertage: {}, ferien: [], heute: '' };
    }
    function zellKey(z) {
        var g = z.querySelector('[data-tag-gruppe]');
        return z.querySelector('[data-tag-datum]').value + (g ? '|' + g.value : '');
    }
    function ferienName(kal, ymd) {
        for (var i = 0; i < (kal.ferien || []).length; i++) {
            if (ymd >= kal.ferien[i][0] && ymd <= kal.ferien[i][1]) return kal.ferien[i][2];
        }
        return '';
    }
    function baueTage(form) {
        var box = form.querySelector('[data-tage]');
        var vorlage = form.querySelector('template[data-tag-vorlage]');
        // Zwischengespeicherte Abrechnung wiederherstellen (einmalig beim Laden)
        if (!form._tsvpTage && form.getAttribute('data-entwurf')) {
            try {
                var ew = JSON.parse(form.getAttribute('data-entwurf'));
                form._tsvpTage = ew.tage || {};
                var js = form.querySelector('[data-abjahr]');
                if (ew.jahr && js.querySelector('option[value="' + ew.jahr + '"]')) js.value = String(ew.jahr);
                var erster = Object.keys(form._tsvpTage).sort()[0];
                var mo = ew.monat || (erster ? erster.substr(5, 2) : '');
                if (mo) form.querySelector('[data-abmonat]').value = mo;
                // Monate aus dem Entwurf nicht erneut vorausfüllen
                form._tsvpVoll = {};
                Object.keys(form._tsvpTage).forEach(function (k) { form._tsvpVoll[k.substr(0, 7)] = true; });
            } catch (err) { form._tsvpTage = {}; }
        }
        var jahr = parseInt(form.querySelector('[data-abjahr]').value, 10);
        if (!box || !vorlage || !jahr) return;
        var kal = kalender(form), G = kal.gruppen || [], mini = form.hasAttribute('data-minijob');
        // Eingaben merken (auch über einen Jahreswechsel hinweg)
        var merk = form._tsvpTage || (form._tsvpTage = {});
        box.querySelectorAll('[data-zelle]').forEach(function (z) {
            var q = z.querySelector('[data-qual]'), tv = z.querySelector('[data-tag-von]'), tb = z.querySelector('[data-tag-bis]');
            var okb = z.querySelector('[data-tag-ok]');
            merk[zellKey(z)] = { std: z.querySelector('[data-tag-std]').value, qual: q ? q.value : null, von: tv ? tv.value : '', bis: tb ? tb.value : '', ok: okb ? okb.checked : false };
        });
        box.innerHTML = '';
        // Mit Gruppen: zuerst nur die Wochentage der Gruppen anzeigen
        if (G.length && !form._tsvpWt) {
            form._tsvpWt = true;
            var wts = {};
            G.forEach(function (g) { (g.zeiten || []).forEach(function (zt) { if (zt.tag >= 0) wts[(zt.tag + 1) % 7] = true; }); });
            if (Object.keys(wts).length) form.querySelectorAll('[data-wtag]').forEach(function (c) { c.checked = !!wts[c.value]; });
        }
        var spalten = G.length ? G.map(function (g, i) { return i; }) : [''];
        var kopf = '';
        if (G.length || mini) {
            kopf = '<div class="tsvp-abtag tsvp-abtag--spalten"><span class="tsvp-abtag__datum">Tag</span>' + spalten.map(function (g) {
                var name = g === '' ? '' : '<b>' + String(G[g].name).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }) + '</b>';
                if (g !== '') {
                    return '<span class="tsvp-abzelle tsvp-abzelle--kopf' + (mini ? ' tsvp-abzelle--zeit' : '') + '">' + name + '<span>Vorschlag</span><span></span>' +
                        (mini ? '<span>Beginn</span><span>Ende</span><span>Dauer</span>' : '<span>Tatsächlich</span>') + '</span>';
                }
                return mini ? '<span class="tsvp-abzelle tsvp-abzelle--zeit">' + (name ? name : '') + '<span>Beginn</span><span>Ende</span><span>Dauer</span></span>'
                    : '<span class="tsvp-abzelle">' + name + '</span>';
            }).join('') + '</div>';
        }
        var d = new Date(Date.UTC(jahr, 0, 1)), monat = -1, gruppe = null;
        while (d.getUTCFullYear() === jahr) {
            if (d.getUTCMonth() !== monat) {
                monat = d.getUTCMonth();
                gruppe = document.createElement('div');
                gruppe.className = 'tsvp-abtage__monat';
                gruppe.setAttribute('data-monat', zwei(monat + 1));
                gruppe.innerHTML = '<div class="tsvp-abtage__kopf"><span>' + MONAT[monat] + ' ' + jahr + '</span><small data-monat-summe></small>' +
                    (G.length ? '<button type="button" class="tsvp-btn tsvp-btn--primary tsvp-btn--sm tsvp-mbtn" data-monat-alle>✓ Alle Vorschläge übernehmen</button>' : '') +
                    '<button type="button" class="tsvp-btn tsvp-btn--sm tsvp-mbtn tsvp-mbtn--leeren" data-monat-leeren>✕ Monat leeren</button></div>' + kopf;
                box.appendChild(gruppe);
            }
            var ymd = jahr + '-' + zwei(monat + 1) + '-' + zwei(d.getUTCDate());
            var wd = d.getUTCDay();
            var row = document.createElement('div');
            row.className = 'tsvp-abtag' + (wd === 0 || wd === 6 ? ' tsvp-abtag--we' : '');
            row.setAttribute('data-row', '');
            row.setAttribute('data-wd', wd);
            row.setAttribute('data-datum', ymd);
            var hinweis = '';
            if (kal.feiertage && kal.feiertage[ymd]) hinweis += '<span class="tsvp-abhinweis tsvp-abhinweis--feiertag" title="' + kal.feiertage[ymd] + '">Feiertag</span>';
            var fn = ferienName(kal, ymd);
            if (fn) hinweis += '<span class="tsvp-abhinweis" title="' + fn + '">Ferien</span>';
            row.innerHTML = '<span class="tsvp-abtag__datum"><b>' + WTAG[wd] + '</b> ' + zwei(d.getUTCDate()) + '.' + zwei(monat + 1) + '.' + (hinweis ? '<span class="tsvp-abtag__hinweise">' + hinweis + '</span>' : '') + '</span>';
            spalten.forEach(function (g) {
                var z = vorlage.content.firstElementChild.cloneNode(true);
                z.querySelector('[data-tag-datum]').value = ymd;
                var gf = z.querySelector('[data-tag-gruppe]');
                if (gf) gf.value = g;
                if (g !== '') {
                    z.setAttribute('data-g', g);
                    z.setAttribute('data-satz', G[g].satz || 0);
                    z.querySelector('[data-zelle-name]').textContent = G[g].name;
                }
                var m = merk[ymd + (g === '' ? '' : '|' + g)];
                if (m) {
                    z.querySelector('[data-tag-std]').value = m.std || '';
                    var rv = z.querySelector('[data-tag-von]'), rb = z.querySelector('[data-tag-bis]'), q2 = z.querySelector('[data-qual]');
                    if (rv && m.von) rv.value = m.von;
                    if (rb && m.bis) rb.value = m.bis;
                    if (q2 && m.qual !== null && m.qual !== undefined) q2.value = m.qual;
                }
                if (g !== '') vorschlagSetzen(z, G[g], kal, ymd, wd, mini, m && (m.ok === true || m.ok === '1'));
                row.appendChild(z);
            });
            gruppe.appendChild(row);
            d.setUTCDate(d.getUTCDate() + 1);
        }
        filtereTage(form);
    }

    /* Vorschlag aus dem Hallenplan für eine Zelle (vergangene Tage, passende Saison, ohne Sperrung/Absage) */
    function vorschlagFuer(sp, kal, ymd, wd) {
        if (kal.heute && ymd > kal.heute) return null;
        var hallenTag = (wd + 6) % 7, md = ymd.substr(5), treffer = null, grund = '';
        var min = function (t) { var p = String(t || '0:00').split(':'); return parseInt(p[0], 10) * 60 + (parseInt(p[1], 10) || 0); };
        (sp.zeiten || []).forEach(function (gr) {
            if (treffer || gr.tag !== hallenTag || !gr.von || !gr.bis) return;
            if (gr.saison) {
                var sz = gr.saison.split('/');
                var drin = sz[0] <= sz[1] ? (md >= sz[0] && md <= sz[1]) : (md >= sz[0] || md <= sz[1]);
                if (!drin) return;
            }
            var weg = '';
            (kal.absagen || []).forEach(function (x) { if (x.belegung === gr.id && x.datum === ymd) weg = 'Abgesagt'; });
            (kal.sperrungen || []).forEach(function (s) {
                if (weg || s.orte.indexOf(gr.ort) < 0 || ymd < s.von || ymd > (s.bis || s.von)) return;
                var a = min(gr.von), e = min(gr.bis), sv = s.zeitVon ? min(s.zeitVon) : 0, sb = s.zeitBis ? min(s.zeitBis) : 1440;
                var teileOk = !gr.teile.length || !s.teile.length || s.orte.length > 1 || gr.teile.some(function (t) { return s.teile.indexOf(t) >= 0; });
                if (a < sb && e > sv && teileOk) weg = 'Halle gesperrt' + (s.grund ? ': ' + s.grund : '');
            });
            if (weg) { grund = grund || weg; return; }
            treffer = gr;
        });
        if (treffer) return { von: treffer.von, bis: treffer.bis, dauer: stundenAus(treffer.von, treffer.bis) };
        return grund ? { weg: grund } : null;
    }
    function vorschlagSetzen(z, sp, kal, ymd, wd, mini, ok) {
        var v = vorschlagFuer(sp, kal, ymd, wd);
        var txt = z.querySelector('[data-vorschlag-text]'), st = z.querySelector('[data-stimmt]'), hv = z.querySelector('[data-tag-vorschlag]');
        if (!txt) return;
        if (v && v.weg) {
            txt.textContent = 'fällt aus';
            txt.title = v.weg;
            z.classList.add('tsvp-abzelle--weg');
            return;
        }
        if (!v || !v.dauer) return;
        z.setAttribute('data-vs-dauer', v.dauer);
        z.setAttribute('data-vs-von', v.von);
        z.setAttribute('data-vs-bis', v.bis);
        txt.textContent = mini ? v.von + '–' + v.bis : v.dauer.toLocaleString('de-DE') + ' Std.';
        txt.title = v.von + '–' + v.bis + ' Uhr laut Hallenplan';
        if (hv) hv.value = v.dauer;
        st.classList.remove('is-aus');
        if (ok) { st.querySelector('[data-tag-ok]').checked = true; stimmtAnwenden(z, true); }
    }
    /* Haken „Stimmt“: Vorschlag übernehmen (Feld gesperrt) – ohne Haken zählt der tatsächliche Wert */
    function stimmtAnwenden(z, an) {
        var std = z.querySelector('[data-tag-std]'), tv = z.querySelector('[data-tag-von]'), tb = z.querySelector('[data-tag-bis]'), okf = z.querySelector('[data-tag-okfeld]');
        var d = parseFloat(z.getAttribute('data-vs-dauer')) || 0;
        if (an) {
            if (tv) { tv.value = z.getAttribute('data-vs-von'); tv.readOnly = true; }
            if (tb) { tb.value = z.getAttribute('data-vs-bis'); tb.readOnly = true; }
            std.value = d ? d.toLocaleString('de-DE') : '';
            if (!tv) std.readOnly = true;
        } else {
            if (tv) { tv.readOnly = false; tv.value = ''; }
            if (tb) { tb.readOnly = false; tb.value = ''; }
            if (!tv) std.readOnly = false;
            std.value = '';
        }
        if (okf) okf.value = an ? '1' : '0';
        z.classList.toggle('tsvp-abzelle--ok', an);
    }

    function vorfuellen() { /* ersetzt durch Vorschlag + „Stimmt“ */ }

    function filtereTage(form) {
        var box = form.querySelector('[data-tage]');
        if (!box) return;
        var an = {};
        form.querySelectorAll('[data-wtag]').forEach(function (c) { an[c.value] = c.checked; });
        var sel = form.querySelector('[data-abmonat]');
        var jahr = form.querySelector('[data-abjahr]').value;
        var mitStunden = [];
        box.querySelectorAll('.tsvp-abtage__monat').forEach(function (g) {
            var summe = 0;
            g.querySelectorAll('[data-row]').forEach(function (r) {
                var h = 0;
                r.querySelectorAll('[data-zelle]').forEach(function (z) {
                    var x = zahl(z.querySelector('[data-tag-std]').value);
                    z.classList.toggle('tsvp-abzelle--aktiv', x > 0);
                    if (x > 0 && x <= 12) h += x;
                });
                r.classList.toggle('tsvp-abtag--aktiv', h > 0);
                r.hidden = !an[r.getAttribute('data-wd')] && !h;
                summe += h;
            });
            var m = g.getAttribute('data-monat');
            g.hidden = m !== sel.value;
            var s = g.querySelector('[data-monat-summe]');
            if (s) s.textContent = summe ? summe.toLocaleString('de-DE') + ' Std.' : '';
            var o = sel.querySelector('option[value="' + m + '"]');
            if (o) o.textContent = o.getAttribute('data-name') + (summe ? ' – ' + summe.toLocaleString('de-DE') + ' Std.' : '');
            if (summe) mitStunden.push(parseInt(m, 10));
        });
        // Anzeige, wofür eingereicht wird: ein Monat oder ein Quartal
        var info = form.querySelector('[data-abzeitraum]');
        if (info) {
            info.hidden = !mitStunden.length;
            var mini = form.hasAttribute('data-minijob') && mitStunden.length > 1;
            info.classList.toggle('tsvp-abzeitraum--fehler', mini);
            if (mini) {
                info.textContent = 'Als Minijobber rechnest du monatlich ab: Du hast Stunden in mehreren Monaten eingetragen. Bitte reich jeden Monat als eigene Abrechnung ein.';
            } else if (mitStunden.length === 1) {
                info.innerHTML = 'Diese Abrechnung gilt für <strong>' + MONAT[mitStunden[0] - 1] + ' ' + jahr + '</strong>.';
            } else if (mitStunden.length > 1) {
                var lueckenlos = mitStunden[mitStunden.length - 1] - mitStunden[0] + 1 === mitStunden.length;
                info.innerHTML = 'Diese Abrechnung gilt für <strong>' + (lueckenlos
                    ? MONAT[mitStunden[0] - 1] + ' – ' + MONAT[mitStunden[mitStunden.length - 1] - 1] + ' ' + jahr
                    : mitStunden.map(function (m) { return MONAT[m - 1]; }).join(', ') + ' ' + jahr) + '</strong> (' + mitStunden.length + ' Monate).';
            }
        }
    }

    /* Unterschriftenfelder */
    function initSig(box) {
        var c = box.querySelector('canvas');
        var input = box.querySelector('input[type=hidden]');
        var ctx = c.getContext('2d');
        var zeichnet = false, leer = true;
        function groesse() {
            var r = c.getBoundingClientRect();
            if (!r.width) return;
            var dpr = window.devicePixelRatio || 1;
            c.width = Math.round(r.width * dpr);
            c.height = Math.round(r.height * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#0f2b46';
            leer = true; input.value = ''; box.classList.remove('is-voll');
        }
        function pos(e) { var r = c.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; }
        c.addEventListener('pointerdown', function (e) {
            zeichnet = true; c.setPointerCapture(e.pointerId);
            var p = pos(e); ctx.beginPath(); ctx.moveTo(p[0], p[1]); ctx.lineTo(p[0] + 0.1, p[1] + 0.1); ctx.stroke();
            e.preventDefault();
        });
        c.addEventListener('pointermove', function (e) {
            if (!zeichnet) return;
            var p = pos(e); ctx.lineTo(p[0], p[1]); ctx.stroke(); leer = false;
            e.preventDefault();
        });
        function ende() {
            if (!zeichnet) return;
            zeichnet = false;
            if (!leer) { input.value = c.toDataURL('image/png'); box.classList.add('is-voll'); box.classList.remove('is-fehlt'); }
        }
        c.addEventListener('pointerup', ende);
        c.addEventListener('pointercancel', ende);
        box.querySelector('[data-sig-clear]').addEventListener('click', function () { ctx.clearRect(0, 0, c.width, c.height); groesse(); });
        // Foto oder Bilddatei einer Unterschrift übernehmen: Papier-Hintergrund wird
        // transparent, die Schrift dunkel – so bleibt die Datei klein und sieht aus wie gezeichnet.
        var datei = box.querySelector('[data-sig-datei]');
        if (datei) datei.addEventListener('change', function () {
            var f = datei.files && datei.files[0];
            datei.value = '';
            if (!f) return;
            if (!/^image\//.test(f.type)) { alert('Bitte ein Bild (Foto, JPG oder PNG) der Unterschrift wählen.'); return; }
            var url = URL.createObjectURL(f), img = new Image();
            img.onload = function () {
                URL.revokeObjectURL(url);
                var max = 900, s = Math.min(1, max / img.width, 300 / img.height);
                var w = Math.max(1, Math.round(img.width * s)), h = Math.max(1, Math.round(img.height * s));
                var o = document.createElement('canvas'); o.width = w; o.height = h;
                var octx = o.getContext('2d'); octx.drawImage(img, 0, 0, w, h);
                var d = octx.getImageData(0, 0, w, h), px = d.data, summe = 0, n = 0;
                for (var i = 0; i < px.length; i += 4) { summe += 0.299 * px[i] + 0.587 * px[i + 1] + 0.114 * px[i + 2]; n++; }
                var grenze = Math.min(200, (summe / n) * 0.8), tinte = 0;
                for (var j = 0; j < px.length; j += 4) {
                    var l = 0.299 * px[j] + 0.587 * px[j + 1] + 0.114 * px[j + 2];
                    var a = l >= grenze ? 0 : Math.min(255, Math.round((grenze - l) / grenze * 255 * 1.6));
                    if (a > 40) tinte++;
                    px[j] = 15; px[j + 1] = 43; px[j + 2] = 70; px[j + 3] = a;
                }
                if (tinte < 30) { alert('Auf dem Bild ist keine Unterschrift zu erkennen. Bitte dunkle Schrift auf hellem Papier fotografieren.'); return; }
                octx.putImageData(d, 0, 0);
                groesse();
                var r = c.getBoundingClientRect(), k = Math.min(r.width / w, r.height / h) * 0.92;
                ctx.drawImage(o, (r.width - w * k) / 2, (r.height - h * k) / 2, w * k, h * k);
                leer = false;
                input.value = o.toDataURL('image/png');
                box.classList.add('is-voll'); box.classList.remove('is-fehlt');
            };
            img.onerror = function () { URL.revokeObjectURL(url); alert('Das Bild konnte nicht gelesen werden. Bitte als JPG oder PNG versuchen.'); };
            img.src = url;
        });
        groesse();
        var b = c.getBoundingClientRect().width;
        window.addEventListener('resize', function () { if (leer && c.getBoundingClientRect().width !== b) { b = c.getBoundingClientRect().width; groesse(); } });
    }
    root.querySelectorAll('[data-sig]').forEach(initSig);
    // Beim Drucken alle Anleitungen aufklappen
    window.addEventListener('beforeprint', function () {
        root.querySelectorAll('details.tsvp-hilfe').forEach(function (d) { d.open = true; });
    });

    root.addEventListener('click', function (e) {
        var t = e.target;

        var add = t.closest('[data-add]');
        if (add) {
            var form = add.closest('form');
            var rows = form.querySelector('[data-rows]');
            var all = rows.querySelectorAll('[data-row]');
            var prev = all[all.length - 1];
            var clone = all[0].cloneNode(true);
            clone.querySelectorAll('input').forEach(function (i) { i.value = ''; });
            var std = clone.querySelector('[data-std]');
            if (std) std.textContent = '–';
            // Praktisch: Zeiten und Gruppe aus der letzten Zeile übernehmen
            if (prev) {
                ['von[]', 'bis[]', 'taetigkeit[]'].forEach(function (n) {
                    var a = prev.querySelector('[name="' + n + '"]'), b = clone.querySelector('[name="' + n + '"]');
                    if (a && b) b.value = a.value;
                });
            }
            rows.appendChild(clone);
            setMonatsgrenzen(form);
            updateSumme(form);
            clone.querySelector('input').focus();
            return;
        }

        var alleOk = t.closest('[data-monat-alle]');
        if (alleOk) {
            var af = alleOk.closest('form');
            alleOk.closest('.tsvp-abtage__monat').querySelectorAll('[data-zelle][data-vs-dauer]').forEach(function (z) {
                var c = z.querySelector('[data-tag-ok]');
                if (c && !c.checked && !zahl(z.querySelector('[data-tag-std]').value)) { c.checked = true; stimmtAnwenden(z, true); }
            });
            af.dataset.dirty = '1';
            filtereTage(af);
            updateSumme(af);
            return;
        }
        var leeren = t.closest('[data-monat-leeren]');
        if (leeren) {
            var lf = leeren.closest('form');
            leeren.closest('.tsvp-abtage__monat').querySelectorAll('[data-tag-ok]:checked').forEach(function (c) { c.checked = false; stimmtAnwenden(c.closest('[data-zelle]'), false); });
            leeren.closest('.tsvp-abtage__monat').querySelectorAll('[data-zelle] input:not([type=hidden]):not([type=checkbox])').forEach(function (i) { i.value = ''; });
            lf.dataset.dirty = '1';
            filtereTage(lf);
            updateSumme(lf);
            return;
        }

        var rm = t.closest('[data-remove]');
        if (rm) {
            var f = rm.closest('form');
            var row = rm.closest('[data-row]');
            if (f.querySelectorAll('[data-row]').length > 1) {
                row.remove();
            } else {
                row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
            }
            updateSumme(f);
            return;
        }

        var cp = t.closest('[data-copy]');
        if (cp) {
            var txt = cp.getAttribute('data-copy');
            var fertig = function () {
                cp.textContent = '✓';
                cp.classList.add('is-ok');
                setTimeout(function () { cp.textContent = '⧉'; cp.classList.remove('is-ok'); }, 1500);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(txt).then(fertig, fertig);
            } else {
                var ta = document.createElement('textarea');
                ta.value = txt; ta.style.position = 'fixed'; ta.style.opacity = '0';
                document.body.appendChild(ta); ta.select();
                try { document.execCommand('copy'); } catch (err) {}
                document.body.removeChild(ta);
                fertig();
            }
            return;
        }

        if (t.closest('[data-print]')) {
            window.print();
            return;
        }

        var pflicht = t.closest('[data-sig-pflicht]');
        if (pflicht && pflicht.form) {
            var sig = pflicht.form.querySelector('[data-sig]');
            var ohne = pflicht.form.querySelector('[data-ohne-sig]');
            if (sig && !(ohne && ohne.checked) && !sig.querySelector('input[type=hidden]').value) {
                e.preventDefault();
                sig.classList.add('is-fehlt');
                sig.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
        }

        var conf = t.closest('[data-confirm]');
        if (conf && !window.confirm(conf.getAttribute('data-confirm'))) {
            e.preventDefault();
            return;
        }

        // Ganze Tabellenzeile klickbar
        var tr = t.closest('tr[data-href]');
        if (tr && !t.closest('a, button, input, select, textarea')) {
            window.location.href = tr.getAttribute('data-href');
        }
    });

    root.addEventListener('input', function (e) {
        if (e.target.hasAttribute('data-fahrt-tage')) e.target.dataset.manuell = '1';
        var abf = e.target.closest('[data-tsvp-abrechnung]');
        if (abf && !e.target.matches('[data-abmonat], [data-abjahr], [data-wtag]')) {
            abf.dataset.dirty = '1';
            var sl = abf.querySelector('[data-speicherleiste]');
            if (sl) {
                sl.classList.add('is-ungespeichert');
                var st = sl.querySelector('[data-speicherstatus]');
                if (st) st.textContent = 'Nicht gespeichert';
            }
        }
        if (e.target.hasAttribute('data-tag-von') || e.target.hasAttribute('data-tag-bis')) {
            // Minijob: Dauer aus Beginn und Ende
            var zr = e.target.closest('[data-zelle]');
            var dauer = stundenAus(zr.querySelector('[data-tag-von]').value, zr.querySelector('[data-tag-bis]').value);
            zr.querySelector('[data-tag-std]').value = dauer ? dauer.toLocaleString('de-DE') : '';
            filtereTage(e.target.closest('form'));
        }
        if (e.target.hasAttribute('data-tag-std')) filtereTage(e.target.closest('form'));
        updateSumme(e.target.closest('form'));
    });

    root.addEventListener('change', function (e) {
        if (e.target.hasAttribute('data-quartal') || e.target.hasAttribute('data-abjahr')) { setMonatsgrenzen(e.target.closest('form')); updateSumme(e.target.closest('form')); }
        if (e.target.hasAttribute('data-abmonat')) { vorfuellen(e.target.closest('form')); updateSumme(e.target.closest('form')); }
        if (e.target.hasAttribute('data-wtag') || e.target.hasAttribute('data-abmonat')) filtereTage(e.target.closest('form'));
        if (e.target.hasAttribute('data-tag-ok')) {
            var okForm = e.target.closest('form');
            stimmtAnwenden(e.target.closest('[data-zelle]'), e.target.checked);
            if (!e.target.checked) { var f1 = e.target.closest('[data-zelle]').querySelector('[data-tag-von], [data-tag-std]'); if (f1) f1.focus(); }
            okForm.dataset.dirty = '1';
            filtereTage(okForm);
            updateSumme(okForm);
        }
        if (e.target.hasAttribute('data-minijob-haken')) {
            var ms = e.target.closest('form').querySelector('[data-minijob-satz]');
            if (ms) ms.hidden = !e.target.checked;
        }
        if (e.target.hasAttribute('data-fahrt')) updateSumme(e.target.closest('form'));
        if (e.target.hasAttribute('data-lizenz')) {
            var o = e.target.options[e.target.selectedIndex];
            var feld = e.target.closest('form').querySelector('[data-lizenz-satz]');
            if (feld) { feld.readOnly = !!o.value; if (o.value) feld.value = o.getAttribute('data-satz'); }
        }
        if (e.target.hasAttribute('data-max-dateien') && e.target.files.length > parseInt(e.target.getAttribute('data-max-dateien'), 10)) {
            window.alert('Bitte höchstens ' + e.target.getAttribute('data-max-dateien') + ' Dateien auswählen.');
            e.target.value = '';
        }
        if (e.target.hasAttribute('data-sichtbarkeit')) toggleAbteilung(e.target);
        if (e.target.hasAttribute('data-fz-wahl')) toggleFz(e.target.closest('[data-fz]'));
        if (e.target.hasAttribute('data-rolle')) toggleFunktion(e.target);
        if (e.target.hasAttribute('data-vertrag-art')) toggleVertragArt(e.target.closest('[data-vertrag-start]'));
        if (e.target.hasAttribute('data-auskunft')) toggleSteuer(e.target.closest('form'));
        if (e.target.hasAttribute('data-unterzeichner')) toggleVertreter(e.target.closest('form'));
        if (e.target.hasAttribute('data-fz-am')) fzBis(e.target.closest('[data-fz]'));
    });

    // Führungszeugnis: Datumsfelder nur bei „Ja“, gültig bis = eingesehen + 3 Jahre
    function toggleFz(box) {
        if (!box) return;
        var an = box.querySelector('[data-fz-wahl]').value === '1';
        box.querySelectorAll('[data-fz-feld]').forEach(function (f) { f.hidden = !an; });
        box.querySelector('[data-fz-am]').required = an;
        fzBis(box);
    }
    function fzBis(box) {
        var am = box.querySelector('[data-fz-am]').value, aus = box.querySelector('[data-fz-bis]');
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(am);
        var kasten = aus.closest('.tsvp-fzbis');
        if (kasten) kasten.classList.remove('is-abgelaufen', 'is-bald');
        if (!m) { aus.textContent = '–'; return; }
        var d = new Date(+m[1] + 3, +m[2] - 1, +m[3]);
        if (d.getMonth() !== +m[2] - 1) d = new Date(+m[1] + 3, +m[2], 1); // 29.02. → 01.03.
        aus.textContent = ('0' + d.getDate()).slice(-2) + '.' + ('0' + (d.getMonth() + 1)).slice(-2) + '.' + d.getFullYear();
        if (kasten) {
            var heute = new Date(); heute.setHours(0, 0, 0, 0);
            var tage = (d - heute) / 864e5;
            if (tage < 0) kasten.classList.add('is-abgelaufen'); else if (tage <= 60) kasten.classList.add('is-bald');
        }
    }

    function toggleAbteilung(sel) {
        var wahl = sel.closest('form').querySelector('[data-abteilung-wahl]');
        if (!wahl) return;
        var an = sel.value === 'abteilung';
        wahl.hidden = !an;
        wahl.querySelector('select').required = an;
    }

    // Doppelte Absendungen verhindern
    root.addEventListener('submit', function (e) {
        var form = e.target;
        if (form.dataset.sent) { e.preventDefault(); return; }
        if (form.hasAttribute('data-tsvp-abrechnung') && form.querySelector('[data-tage]')) {
            // Nur Tage mit Stunden mitschicken (spart über 700 leere Felder)
            form.querySelectorAll('[data-tage] [data-zelle]').forEach(function (z) {
                var leer = !zahl(z.querySelector('[data-tag-std]').value);
                z.querySelectorAll('input, select').forEach(function (i) { i.disabled = leer; });
            });
            var ej = form.querySelector('[data-entwurf-jahr]'), em = form.querySelector('[data-entwurf-monat]');
            if (ej) ej.value = form.querySelector('[data-abjahr]').value;
            if (em) em.value = form.querySelector('[data-abmonat]').value;
            delete form.dataset.dirty;
        }
        form.dataset.sent = '1';
        setTimeout(function () { delete form.dataset.sent; }, 4000);
    });

    // Ungespeicherte Stunden: beim Verlassen der Seite nachfragen
    window.addEventListener('beforeunload', function (e) {
        var f = root.querySelector('[data-tsvp-abrechnung][data-dirty]');
        if (f && f.querySelector('[data-tage]')) { e.preventDefault(); e.returnValue = ''; }
    });

    root.querySelectorAll('[data-tsvp-abrechnung], [data-tsvp-antrag], [data-tsvp-kurs]').forEach(function (f) {
        setMonatsgrenzen(f);
        updateSumme(f);
    });
    root.querySelectorAll('[data-lizenz]').forEach(function (sel) {
        var feld = sel.closest('form').querySelector('[data-lizenz-satz]');
        if (feld && sel.value) feld.readOnly = true;
    });
    root.querySelectorAll('[data-sichtbarkeit]').forEach(toggleAbteilung);
    root.querySelectorAll('[data-fz]').forEach(toggleFz);

    // Individuelle Lizenzen nur in der passenden Abteilung / bei der passenden Person zeigen
    function lizenzFilter(form) {
        if (!form) return;
        var abtSel = form.querySelector('[name="abteilung_id"]');
        var abt = abtSel ? abtSel.value : (form.querySelector('[data-abt-fest]') || {}).value || '';
        var box = form.querySelector('[data-lizenz-wahl]');
        var pid = box ? box.getAttribute('data-person-id') : '0';
        form.querySelectorAll('[data-lizenz], [data-lizenz-filter]').forEach(function (sel) {
            sel.querySelectorAll('option[data-abt]').forEach(function (o) {
                var ok = (o.getAttribute('data-abt') === '0' || o.getAttribute('data-abt') === String(abt))
                      && (o.getAttribute('data-person') === '0' || o.getAttribute('data-person') === pid);
                // Ausgewählte bleiben stehen (z. B. beim Hin- und Herschalten der Abteilung)
                o.hidden = !ok && !o.selected;
            });
            sel.querySelectorAll('optgroup').forEach(function (g) {
                g.hidden = !g.querySelector('option:not([hidden])');
            });
        });
    }
    root.querySelectorAll('[data-lizenz-wahl]').forEach(function (b) { lizenzFilter(b.closest('form')); });

    // Ladeanzeige: In der installierten App fehlt die Lade-Animation des Browsers –
    // deshalb oben ein Balken, sobald eine Seite geladen oder ein Formular abgeschickt wird.
    (function () {
        var html = document.documentElement;
        function laedt() { html.classList.add('tsvp-laedt'); }
        document.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            var a = e.target.closest('a[href]');
            if (!a || a.target === '_blank' || a.hasAttribute('download')) return;
            var href = a.getAttribute('href');
            if (!href || href.charAt(0) === '#' || /^(mailto|tel|javascript):/i.test(href)) return;
            if (a.origin !== location.origin) return;
            if (a.pathname === location.pathname && a.search === location.search && a.hash) return;
            if (/tsvp_datei=/.test(a.search)) return;   // Downloads öffnen keine neue Seite
            laedt();
        }, false);
        document.addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            var f = e.target;
            if (f.target === '_blank') return;
            if (f.classList.contains('is-gesendet')) { e.preventDefault(); return; }   // Doppelklick verhindern
            f.classList.add('is-gesendet');
            laedt();
        }, false);
        window.addEventListener('pageshow', function () {
            html.classList.remove('tsvp-laedt');
            document.querySelectorAll('form.is-gesendet').forEach(function (f) { f.classList.remove('is-gesendet'); });
        });
    })();

    // Handy-Menü „Mehr“
    var mehr = root.querySelector('[data-nav-mehr]');
    if (mehr) {
        var panel = root.querySelector('#tsvp-mehr');
        var zu = function () { panel.hidden = true; mehr.setAttribute('aria-expanded', 'false'); mehr.classList.remove('is-offen'); };
        mehr.addEventListener('click', function (e) {
            e.stopPropagation();
            var auf = panel.hidden;
            panel.hidden = !auf;
            mehr.setAttribute('aria-expanded', auf ? 'true' : 'false');
            mehr.classList.toggle('is-offen', auf);
        });
        document.addEventListener('click', function (e) { if (!panel.hidden && !panel.contains(e.target)) zu(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') zu(); });
    }

    // Anliegen: Betragsfeld nur bei „Antrag“
    function anlArt(sel) {
        var f = sel.closest('form'), b = f && f.querySelector('[data-anl-betrag]');
        if (b) b.hidden = sel.value !== 'antrag';
    }
    root.querySelectorAll('[data-anl-art]').forEach(anlArt);
    document.addEventListener('change', function (e) {
        if (e.target.matches && e.target.matches('[data-anl-art]')) anlArt(e.target);
    });

    // Profilfoto: vor dem Hochladen Ausschnitt wählen (verschieben + zoomen), dann quadratisch hochladen
    (function () {
        var GROESSE = 400;
        function oeffnen(input) {
            var datei = input.files && input.files[0];
            if (!datei) return;
            var url = URL.createObjectURL(datei);
            var bild = new Image();
            bild.onload = function () { dialog(input, bild, url); };
            bild.onerror = function () { URL.revokeObjectURL(url); input.form.submit(); };   // unbekanntes Format: Server versucht es
            bild.src = url;
        }
        function dialog(input, bild, url) {
            var w = document.createElement('div');
            w.className = 'tsvp-crop';
            w.innerHTML = '<div class="tsvp-crop__box" role="dialog" aria-modal="true" aria-label="Foto zuschneiden">'
                + '<h3>Ausschnitt wählen</h3><p>Bild mit Finger oder Maus verschieben, mit dem Regler vergrößern.</p>'
                + '<div class="tsvp-crop__rahmen"><img alt=""><span class="tsvp-crop__kreis"></span></div>'
                + '<label class="tsvp-crop__zoom"><span>−</span><input type="range" min="1" max="4" step="0.01" value="1" aria-label="Zoom"><span>+</span></label>'
                + '<div class="tsvp-crop__knoepfe"><button type="button" class="tsvp-btn" data-x="ab">Abbrechen</button><button type="button" class="tsvp-btn tsvp-btn--primary" data-x="ok">Übernehmen</button></div></div>';
            (root || document.body).appendChild(w);
            var rahmen = w.querySelector('.tsvp-crop__rahmen'), img = w.querySelector('img'), regler = w.querySelector('input[type=range]');
            img.src = url;
            var F = rahmen.clientWidth, bw = bild.naturalWidth, bh = bild.naturalHeight;
            var basis = Math.max(F / bw, F / bh), zoom = 1, x = 0, y = 0;
            function anwenden() {
                var s = basis * zoom, iw = bw * s, ih = bh * s;
                x = Math.min(0, Math.max(F - iw, x)); y = Math.min(0, Math.max(F - ih, y));
                img.style.width = iw + 'px'; img.style.height = ih + 'px';
                img.style.transform = 'translate(' + x + 'px,' + y + 'px)';
            }
            x = (F - bw * basis) / 2; y = (F - bh * basis) / 2; anwenden();
            function zoomen(neu, cx, cy) {
                neu = Math.min(4, Math.max(1, neu));
                if (cx === undefined) { cx = F / 2; cy = F / 2; }
                var f = neu / zoom;
                x = cx - (cx - x) * f; y = cy - (cy - y) * f; zoom = neu; regler.value = neu; anwenden();
            }
            regler.addEventListener('input', function () { zoomen(parseFloat(regler.value)); });
            rahmen.addEventListener('wheel', function (e) { e.preventDefault(); var r = rahmen.getBoundingClientRect(); zoomen(zoom * (e.deltaY < 0 ? 1.08 : 1 / 1.08), e.clientX - r.left, e.clientY - r.top); }, { passive: false });
            // Ziehen (Maus, Finger) und Zwei-Finger-Zoom
            var zeiger = {}, start = null;
            rahmen.addEventListener('pointerdown', function (e) { rahmen.setPointerCapture(e.pointerId); zeiger[e.pointerId] = [e.clientX, e.clientY]; start = null; });
            rahmen.addEventListener('pointermove', function (e) {
                if (!zeiger[e.pointerId]) return;
                var alt = zeiger[e.pointerId]; zeiger[e.pointerId] = [e.clientX, e.clientY];
                var ids = Object.keys(zeiger);
                if (ids.length === 2) {
                    var a = zeiger[ids[0]], b = zeiger[ids[1]], d = Math.hypot(a[0] - b[0], a[1] - b[1]);
                    if (start) { var r = rahmen.getBoundingClientRect(); zoomen(zoom * d / start, (a[0] + b[0]) / 2 - r.left, (a[1] + b[1]) / 2 - r.top); }
                    start = d; return;
                }
                x += e.clientX - alt[0]; y += e.clientY - alt[1]; anwenden();
            });
            function los(e) { delete zeiger[e.pointerId]; start = null; }
            rahmen.addEventListener('pointerup', los); rahmen.addEventListener('pointercancel', los);
            function zu() { w.remove(); URL.revokeObjectURL(url); }
            w.addEventListener('click', function (e) {
                var k = e.target.getAttribute('data-x');
                if (e.target === w || k === 'ab') { zu(); input.value = ''; return; }
                if (k !== 'ok') return;
                var c = document.createElement('canvas'); c.width = c.height = GROESSE;
                var g = c.getContext('2d'), f = GROESSE / F, s = basis * zoom;
                g.fillStyle = '#fff'; g.fillRect(0, 0, GROESSE, GROESSE);
                g.imageSmoothingQuality = 'high';
                g.drawImage(bild, x * f, y * f, bw * s * f, bh * s * f);
                c.toBlob(function (blob) {
                    zu();
                    try {
                        var dt = new DataTransfer();
                        dt.items.add(new File([blob], 'profilfoto.jpg', { type: 'image/jpeg' }));
                        input.files = dt.files;
                    } catch (err) { /* älterer Browser: Originalbild hochladen */ }
                    var l = input.closest('form').querySelector('.tsvp-lnachweis__wahl');
                    if (l) l.classList.add('is-laedt');
                    input.form.submit();
                }, 'image/jpeg', 0.9);
            });
            document.addEventListener('keydown', function esc(e) { if (e.key === 'Escape') { zu(); input.value = ''; document.removeEventListener('keydown', esc); } });
        }
        document.addEventListener('change', function (e) {
            if (e.target.matches && e.target.matches('input[type=file][data-foto-zuschnitt]')) oeffnen(e.target);
        });
    })();

    // Datei gewählt → Formular gleich absenden (z. B. Lizenzkopie)
    document.addEventListener('change', function (e) {
        if (e.target.matches && e.target.matches('input[type=file][data-auto-submit]') && e.target.files.length) {
            var f = e.target.form || e.target.closest('form'); // auch Felder mit form-Attribut (Lizenz-Kopien im Personen-Formular)
            var l = e.target.closest('.tsvp-lnachweis__wahl');
            if (l) l.classList.add('is-laedt');
            f.submit();
        }
    });

    // „Keine Lizenz“: kein Gültig-bis-Datum nötig – Feld leeren und sperren
    function lizenzDatum(sel) {
        var zeile = sel && sel.closest('.tsvp-lizenzen__zeile');
        var d = zeile && zeile.querySelector('input[name="lizenz_bis"], input[name="lw_bis[]"]');
        if (!d) return;
        var o = sel.options[sel.selectedIndex];
        var keine = !!o && /^Keine Lizenz/i.test(o.textContent.trim());
        if (keine) {
            d.value = ''; d.type = 'text'; d.readOnly = true; d.tabIndex = -1;
            d.placeholder = 'kein Datum nötig';
        } else if (d.type !== 'date') {
            d.type = 'date'; d.readOnly = false; d.removeAttribute('tabindex'); d.placeholder = '';
        }
        d.classList.toggle('is-nicht-noetig', keine);
    }
    root.querySelectorAll('.tsvp-lizenzen__zeile select').forEach(lizenzDatum);
    document.addEventListener('change', function (e) {
        if (e.target.matches && e.target.matches('.tsvp-lizenzen__zeile select')) lizenzDatum(e.target);
        if (e.target.name === 'abteilung_id') lizenzFilter(e.target.closest('form'));
        if (e.target.hasAttribute('data-weitere-wahl')) {
            var o = e.target.options[e.target.selectedIndex];
            var s = o ? parseFloat(o.getAttribute('data-satz')) : NaN;
            e.target.closest('[data-weitere-zeile]').querySelector('[data-weitere-satz]').value = isNaN(s) ? '' : s.toFixed(2).replace('.', ',');
        }
    });
    // Weitere Lizenzen: Zeilen hinzufügen / entfernen
    document.addEventListener('click', function (e) {
        var neu = e.target.closest('[data-weitere-neu]');
        if (neu) {
            var box = neu.closest('[data-weitere-lizenzen]');
            var vorlage = box.querySelector('[data-vorlage]');
            var z = vorlage.cloneNode(true);
            z.removeAttribute('data-vorlage'); z.hidden = false;
            z.querySelectorAll('select, input').forEach(function (i) { i.disabled = false; i.value = ''; });
            z.querySelectorAll('.tsvp-lizenzen__abt').forEach(function (a) { a.value = '0'; });
            box.querySelector('[data-weitere-zeilen]').insertBefore(z, vorlage);
            lizenzFilter(box.closest('form'));
            z.querySelector('select').focus();
        }
        var weg = e.target.closest('[data-weitere-weg]');
        if (weg) weg.closest('[data-weitere-zeile]').remove();
        // Gruppen aus dem Hallenplan: Zeilen hinzufügen / entfernen
        var gneu = e.target.closest('[data-pgruppe-neu]');
        if (gneu) {
            var gbox = gneu.closest('[data-pgruppen]');
            var gv = gbox.querySelector('[data-pgruppe][data-vorlage]');
            var gz = gv.cloneNode(true);
            gz.removeAttribute('data-vorlage'); gz.hidden = false;
            gz.querySelectorAll('select, input').forEach(function (i) { i.disabled = false; if (i.tagName === 'SELECT') i.selectedIndex = 0; });
            gbox.querySelector('[data-pgruppen-zeilen]').insertBefore(gz, gv);
            gz.querySelector('select').focus();
        }
        var gweg = e.target.closest('[data-pgruppe-weg]');
        if (gweg) gweg.closest('[data-pgruppe]').remove();
    });
    root.querySelectorAll('[data-rolle]').forEach(toggleFunktion);
    // Lizenzen je Abteilung: Spalte „Für Abteilung“ nur, wenn die Person auch in weiteren Abteilungen abrechnet
    function toggleMehrAbt(form) {
        var box = form && form.querySelector('[data-weitere-lizenzen]');
        if (!box) return;
        var haupt = form.querySelector('select[name="abteilung_id"]');
        var hv = haupt && haupt.value !== '0' ? haupt.value : '';
        var n = Array.prototype.filter.call(form.querySelectorAll('input[name="abteilungen_weitere[]"]'), function (c) {
            return c.checked && c.value !== hv;
        }).length + (hv ? 1 : 0);
        var mehr = n > 1;   // erst ab zwei Abteilungen (z. B. Vorstand mit nur einer Abteilung: keine Spalte nötig)
        if (form.querySelector('input[name="abteilungen_weitere[]"]')) box.classList.toggle('is-mehrabt', mehr);
    }
    root.querySelectorAll('form.tsvp-form--person').forEach(toggleMehrAbt);
    root.addEventListener('change', function (e) {
        if (e.target.matches && (e.target.matches('input[name="abteilungen_weitere[]"]') || e.target.matches('select[name="abteilung_id"]'))) {
            toggleMehrAbt(e.target.closest('form'));
            var rs = e.target.closest('form').querySelector('[data-rolle]');
            if (rs) toggleFunktion(rs);
        }
    });
    // Abrechnung: Abteilung wechseln (nur bei Übungsleitern in mehreren Abteilungen) – Seite mit deren Gruppen laden
    root.addEventListener('change', function (e) {
        var aw = e.target.closest('[data-abwahl]');
        if (!aw) return;
        var o = aw.options[aw.selectedIndex];
        if (o && o.getAttribute('data-href')) window.location.href = o.getAttribute('data-href');
    });
    // Vorstand: Funktion (Vorsitz, Geschäftsführung, Schatzmeister) nur bei Rolle „Vorstand“
    function toggleFunktion(sel) {
        var feld = sel.closest('form').querySelector('[data-nur-vorstand]');
        if (feld) feld.hidden = sel.value !== 'vorstand';
        // Lizenzen / Qualifikationen braucht der Vorstand nicht
        var form = sel.closest('form');
        var alsUl = Array.prototype.some.call(form.querySelectorAll('input[name="abteilungen_weitere[]"]'), function (c) { return c.checked; });
        form.querySelectorAll('[data-nicht-vorstand]').forEach(function (liz) { liz.hidden = sel.value === 'vorstand' && !alsUl; });
        var wt = form.querySelector('[data-weitere-titel]');
        if (wt) wt.textContent = sel.value === 'vorstand' ? 'Übungsleiter in' : 'Übungsleiter auch in';
        // Abteilung: beim Vorstand heißt „keine“ = „Vorstand“
        var ohne = sel.closest('form').querySelector('select[name="abteilung_id"] option[value="0"]');
        if (ohne) ohne.textContent = sel.value === 'vorstand' ? 'Vorstand' : '– keine –';
    }
    root.querySelectorAll('[data-vertrag-start]').forEach(toggleVertragArt);
    root.querySelectorAll('[data-tsvp-vertrag]').forEach(function (f) { toggleSteuer(f); toggleVertreter(f); });

    // Vertrag: Felder je nach Art / Auswahl ein- und ausblenden
    function toggleVertragArt(box) {
        if (!box) return;
        var art = box.querySelector('[data-vertrag-art]').value;
        box.querySelectorAll('[data-vertrag-nur]').forEach(function (el) {
            el.hidden = el.getAttribute('data-vertrag-nur') !== art;
            el.querySelectorAll('select, input').forEach(function (i) { i.disabled = el.hidden; });
        });
    }
    function toggleSteuer(form) {
        var box = form && form.querySelector('[data-steuer]');
        if (!box) return;
        var sel = form.querySelector('[data-auskunft]:checked');
        var an = !!sel && sel.value === 'selbstaendig';
        box.hidden = !an;
        box.querySelectorAll('input').forEach(function (i) { i.required = an; });
    }
    function toggleVertreter(form) {
        var feld = form && form.querySelector('[data-vertreter]');
        if (!feld) return;
        var sel = form.querySelector('[data-unterzeichner]:checked');
        var an = !!sel && sel.value === 'vertreter';
        feld.hidden = !an;
        feld.querySelector('input').required = an;
    }

    // Tabellen: Spaltennamen an jede Zelle hängen, damit sie am Handy als Karten lesbar sind
    root.querySelectorAll('table.tsvp-table').forEach(function (t) {
        var koepfe = [];
        t.querySelectorAll('thead th').forEach(function (th) {
            var n = parseInt(th.getAttribute('colspan') || '1', 10);
            for (var i = 0; i < n; i++) koepfe.push(th.textContent.trim());
        });
        // Tabellen mit eigener Handy-Darstellung (z. B. Personenliste) nicht anfassen
        if (!koepfe.length || t.querySelector('td[data-label], td[data-kurz]') || t.matches('.tsvp-ptabelle, .tsvp-abttabelle, .tsvp-postabelle')) return;
        t.querySelectorAll('tbody tr').forEach(function (tr) {
            var i = 0;
            Array.prototype.forEach.call(tr.children, function (td) {
                if (!td.hasAttribute('data-label') && koepfe[i]) td.setAttribute('data-label', koepfe[i]);
                i += parseInt(td.getAttribute('colspan') || '1', 10);
            });
        });
        t.classList.add('tsvp-table--karten');
    });

    // Als App installieren -------------------------------------------------
    (function () {
        var ua = navigator.userAgent || '';
        var installiert = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        var istIos = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
        var geraet = istIos && /CriOS\//.test(ua) ? 'ios-chrome'
            : istIos ? 'ios'
            : /Android/.test(ua) ? 'android'
            : /Firefox\//.test(ua) ? 'firefox'
            : /Macintosh/.test(ua) && /Safari\//.test(ua) && !/Chrome|Edg\//.test(ua) ? 'mac'
            : 'pc';
        var leisteZu = false;
        try { leisteZu = localStorage.getItem('tsvp_app_leiste_zu2') === '1'; } catch (e) {}

        function zeigen() {
            var kann = !!window.tsvpInstallEvt;
            root.querySelectorAll('[data-app-karte]').forEach(function (k) {
                k.querySelectorAll('[data-app-zustand]').forEach(function (z) {
                    var w = z.getAttribute('data-app-zustand');
                    z.hidden = installiert ? w !== 'installiert' : (kann ? w !== 'knopf' : w !== 'anleitung');
                });
                // Eigenes Gerät zuerst, die anderen Wege darunter
                var liste = k.querySelector('.tsvp-appkarte__wege');
                var meins = liste && liste.querySelector('[data-app-geraet="' + geraet + '"]');
                if (meins) { liste.insertBefore(meins, liste.firstChild); meins.classList.add('is-meins'); }
            });
            // Leiste auf der Startseite: mit Knopf, wenn der Browser es kann – sonst „So geht’s“ (z. B. iPhone)
            root.querySelectorAll('[data-app-leiste]').forEach(function (l) {
                l.hidden = installiert || leisteZu;
                var k = l.querySelector('[data-app-installieren]'), g = l.querySelector('[data-app-sogehts]');
                if (k) k.hidden = !kann;
                if (g) g.hidden = kann;
            });
        }
        root.addEventListener('click', function (e) {
            if (e.target.closest('[data-app-installieren]') && window.tsvpInstallEvt) {
                var evt = window.tsvpInstallEvt;
                evt.prompt();
                evt.userChoice.then(function (r) {
                    if (r && r.outcome === 'accepted') { window.tsvpInstallEvt = null; installiert = true; zeigen(); }
                });
            }
            if (e.target.closest('[data-app-leiste-zu]')) {
                leisteZu = true;
                try { localStorage.setItem('tsvp_app_leiste_zu2', '1'); } catch (err) {}
                zeigen();
            }
        });
        window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); window.tsvpInstallEvt = e; zeigen(); });
        window.addEventListener('appinstalled', function () { window.tsvpInstallEvt = null; installiert = true; zeigen(); });
        zeigen();
    })();

    // Archiv „altes System“: Einträge auswählen → PDF/Drucken oder Löschen
    (function () {
        var leiste = root.querySelector('[data-alt-auswahl]');
        if (!leiste) return;
        var boxen = function () { return Array.prototype.slice.call(root.querySelectorAll('[data-alt-id]')); };
        var alle = root.querySelector('[data-alt-alle]');
        var zahl = leiste.querySelector('[data-alt-zahl]');
        function aktualisieren() {
            var b = boxen(), n = b.filter(function (x) { return x.checked; }).length;
            zahl.textContent = n === 0 ? 'Keine ausgewählt' : (n === 1 ? '1 ausgewählt' : n + ' ausgewählt');
            leiste.classList.toggle('is-aktiv', n > 0);
            leiste.querySelectorAll('button[type=submit]').forEach(function (btn) { btn.disabled = n === 0; });
            if (alle) { alle.checked = n > 0 && n === b.length; alle.indeterminate = n > 0 && n < b.length; }
        }
        root.addEventListener('change', function (e) {
            if (e.target === alle) boxen().forEach(function (x) { x.checked = alle.checked; });
            if (e.target === alle || e.target.hasAttribute('data-alt-id')) aktualisieren();
        });
        leiste.querySelectorAll('form[data-alt-sammel]').forEach(function (f) {
            f.addEventListener('submit', function () {
                f.querySelectorAll('input[name="ids[]"]').forEach(function (x) { x.remove(); });
                boxen().forEach(function (x) {
                    if (!x.checked) return;
                    var h = document.createElement('input');
                    h.type = 'hidden'; h.name = 'ids[]'; h.value = x.value;
                    f.appendChild(h);
                });
            });
        });
        aktualisieren();
    })();
    if (root.querySelector('[data-autodruck]')) {
        window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
    }

    // Funktionskonto: persönliche Angaben nicht verpflichtend
    root.querySelectorAll('[data-funktionskonto]').forEach(function (c) {
        var felder = c.form ? c.form.querySelectorAll('.tsvp-person-angaben input[name=geburtsdatum], .tsvp-person-angaben input[name=strasse], .tsvp-person-angaben input[name=plz], .tsvp-person-angaben input[name=ort]') : [];
        function setzen() { felder.forEach(function (f) { f.required = !c.checked; }); }
        c.addEventListener('change', setzen);
        setzen();
    });

    // Protokollbauer
    (function () {
        var f = root.querySelector('[data-pbau]');
        if (!f) return;
        var tops = f.querySelector('[data-pbau-tops]');
        var vorlage = function (sel) { var t = f.querySelector(sel); return t ? t.innerHTML : ''; };
        var neuKey = function () { return 'n' + Date.now().toString(36) + Math.floor(Math.random() * 1000); };
        var geaendert = false;
        function nummern() {
            tops.querySelectorAll('[data-pbau-top]').forEach(function (t, i) {
                var nr = t.querySelector('[data-pbau-nr]');
                if (nr) nr.textContent = 'TOP ' + (i + 1);
            });
        }
        function einhaengen(wurzel) {
            wurzel.querySelectorAll('[data-pbau-einstimmig]').forEach(function (c) {
                if (c.dataset.ok) return; c.dataset.ok = 1;
                c.addEventListener('change', function () {
                    var z = c.closest('[data-pbau-zeile]').querySelector('[data-pbau-zahlen]');
                    if (z) z.hidden = c.checked;
                });
            });
        }
        f.addEventListener('click', function (e) {
            var b = e.target.closest('button');
            if (!b || !f.contains(b)) return;
            if (b.hasAttribute('data-pbau-top-neu')) {
                var d = document.createElement('div');
                d.innerHTML = vorlage('[data-pbau-vorlage-top]').split('__T__').join(neuKey()).trim();
                var top = d.firstElementChild;
                tops.appendChild(top);
                einhaengen(top);
                nummern();
                var inp = top.querySelector('input[type=text]');
                if (inp) inp.focus();
                geaendert = true;
            } else if (b.hasAttribute('data-pbau-b-neu') || b.hasAttribute('data-pbau-a-neu')) {
                var t = b.closest('[data-pbau-top]');
                var istB = b.hasAttribute('data-pbau-b-neu');
                var html = vorlage(istB ? '[data-pbau-vorlage-b]' : '[data-pbau-vorlage-a]').split('__T__').join(t.getAttribute('data-key')).split(istB ? '__B__' : '__A__').join(neuKey());
                var d2 = document.createElement('div');
                d2.innerHTML = html.trim();
                var zeile = d2.firstElementChild;
                t.querySelector(istB ? '[data-pbau-bs]' : '[data-pbau-as]').appendChild(zeile);
                einhaengen(zeile);
                var ta = zeile.querySelector('textarea, input[type=text]');
                if (ta) ta.focus();
                geaendert = true;
            } else if (b.hasAttribute('data-pbau-weg')) {
                var ziel = b.closest('[data-pbau-zeile]') || b.closest('[data-pbau-top]');
                var voll = Array.prototype.some.call(ziel.querySelectorAll('input[type=text], textarea'), function (x) { return x.value.trim() !== ''; });
                if (voll && !window.confirm('Diesen Eintrag mit Inhalt entfernen?')) return;
                ziel.remove();
                nummern();
                geaendert = true;
            } else if (b.hasAttribute('data-pbau-abschliessen')) {
                if (!window.confirm('Protokoll jetzt abschließen?\n\nEs wird als PDF unter „Protokolle“ abgelegt, Aufgaben werden als ToDos angelegt. Danach lässt es sich nicht mehr ändern.')) { e.preventDefault(); return; }
            }
        });
        // Anwesenheit zählen
        var zaehler = f.querySelector('[data-pbau-zaehler]');
        function zaehlen() {
            var alle = f.querySelectorAll('.tsvp-pbau__person').length;
            var an = f.querySelectorAll('[data-pbau-teil][value=anwesend]:checked').length;
            if (zaehler) zaehler.textContent = '· ' + an + ' von ' + alle + ' anwesend';
        }
        f.querySelectorAll('[data-pbau-teil]').forEach(function (r) { r.addEventListener('change', zaehlen); });
        zaehlen();
        // Art: Zusatzfelder
        var art = f.querySelector('[data-pbau-art]');
        function artZeigen() {
            f.querySelectorAll('[data-pbau-jhv]').forEach(function (x) { x.hidden = art.value !== 'jhv'; });
            f.querySelectorAll('[data-pbau-nurvorstand]').forEach(function (x) { x.hidden = art.value !== 'vorstand'; });
        }
        art.addEventListener('change', artZeigen);
        artZeigen();
        einhaengen(f);
        nummern();
        // Unterschriftenfeld in „Neu unterschreiben“: Größe nach dem Aufklappen neu bestimmen
        f.querySelectorAll('.tsvp-pbau__sigs details').forEach(function (d) {
            d.addEventListener('toggle', function () { window.dispatchEvent(new Event('resize')); });
        });
        // Ungespeicherte Änderungen nicht verlieren
        f.addEventListener('input', function () { geaendert = true; });
        f.addEventListener('submit', function (e) {
            var was = e.submitter ? e.submitter.value : '';
            if (was !== 'vorschau' && was !== 'word') geaendert = false;
            f.target = (was === 'vorschau' || was === 'word') ? '_blank' : '';
        });
        window.addEventListener('beforeunload', function (e) { if (geaendert) { e.preventDefault(); e.returnValue = ''; } });
    })();

    // Startseite: Auswertungen einklappbar (Kennzahlen bleiben sichtbar, Grafiken klappen); Zustand merken
    root.querySelectorAll('.tsvp-klapp[data-klapp]').forEach(function (k) {
        var key = 'tsvp-klapp-' + k.getAttribute('data-klapp');
        var kopf = k.querySelector('.tsvp-section__head');
        if (!kopf) return;
        var offen = false;
        try { offen = window.localStorage.getItem(key) === '1'; } catch (e) {}
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'tsvp-klapp__knopf';
        kopf.insertBefore(b, kopf.children[1] || null);
        function setzen() {
            k.classList.toggle('is-offen', offen);
            b.setAttribute('aria-expanded', offen ? 'true' : 'false');
            b.textContent = offen ? 'Grafiken ausblenden ▴' : 'Grafiken anzeigen ▾';
        }
        b.addEventListener('click', function () {
            offen = !offen;
            try { window.localStorage.setItem(key, offen ? '1' : '0'); } catch (e) {}
            setzen();
        });
        k.classList.add('tsvp-klapp--js');
        setzen();
    });

    // ToDo „Bestätigung über die ehrenamtliche Tätigkeit“: Rückfrage vor dem Versand
    root.querySelectorAll('[data-fz-mail]').forEach(function (b) {
        b.addEventListener('click', function (e) {
            if (!window.confirm('Bestätigung jetzt per E-Mail an ' + b.getAttribute('data-fz-mail') + ' schicken?')) { e.preventDefault(); }
        });
    });

    // Bescheinigungen: Personen sammeln, Zusatzfelder je nach Art, PDF oder E-Mail
    (function () {
        var f = root.querySelector('[data-besch]');
        if (!f) return;
        var arten = f.querySelectorAll('[data-besch-art]');
        function gewaehlt(k) { return Array.prototype.some.call(arten, function (c) { return c.checked && (!k || c.value === k); }); }
        var feld = f.querySelector('[data-besch-mitglied]');
        var ul = f.querySelector('[data-besch-liste]');
        var los = f.querySelectorAll('[data-besch-los]');
        var word = f.querySelector('[data-besch-word]');
        var mails = f.querySelector('[data-besch-mails]');
        var vorschau = f.querySelector('[data-besch-vorschau]');
        if (vorschau) vorschau.addEventListener('click', function () { f.setAttribute('target', '_blank'); });
        var jahrSel = f.querySelector('[data-besch-jahr]'), eing = f.querySelector('[data-besch-eingezogen]');
        if (jahrSel && eing) jahrSel.addEventListener('change', function () { eing.placeholder = 'Februar ' + jahrSel.value; });
        var gueltig = {};
        f.querySelectorAll('#tsvp-mitglieder option').forEach(function (o) { gueltig[o.value] = o.hasAttribute('data-ohne-mail') ? 'ohne' : 'mit'; });
        function zeigen() {
            f.querySelectorAll('[data-besch-fuer]').forEach(function (el) {
                var an = gewaehlt(el.getAttribute('data-besch-fuer'));
                el.hidden = !an;
                el.querySelectorAll('input, select').forEach(function (i) { i.disabled = !an; });
            });
        }
        function zaehlen() {
            var n = ul.children.length;
            if (mails) mails.hidden = !mails.querySelector('label');
            ul.hidden = n === 0;
            los.forEach(function (b) { b.disabled = n === 0 || !gewaehlt(); });
            if (vorschau) vorschau.disabled = n === 0 || !gewaehlt();
            los[0].textContent = (word && word.checked ? 'Word' : 'PDF') + (n > 1 ? ' herunterladen (' + n + ')' : ' herunterladen');
            los[1].textContent = n > 1 ? 'Per E-Mail senden (' + n + ')' : 'Per E-Mail senden';
        }
        function hinzu() {
            var v = feld.value.trim();
            var m = v.match(/#(\d+)\s*$/);
            if (!m || !gueltig[v]) return;
            if (!ul.querySelector('input[value="' + m[1] + '"]')) {
                var li = document.createElement('li');
                li.innerHTML = '<span></span><input type="hidden" name="ids[]"><button type="button" aria-label="Entfernen">×</button>';
                li.querySelector('span').textContent = v.replace(/\s*·\s*#\d+\s*$/, '');
                li.querySelector('input').value = m[1];
                var zeile = null;
                if (gueltig[v] === 'ohne' && mails) {
                    li.classList.add('is-ohne-mail');
                    li.title = 'Keine E-Mail-Adresse hinterlegt';
                    zeile = document.createElement('label');
                    zeile.innerHTML = '<span></span><input type="email" autocomplete="off" placeholder="name@beispiel.de">';
                    zeile.querySelector('span').textContent = li.querySelector('span').textContent.split(' · ')[0];
                    zeile.querySelector('input').name = 'mail[' + m[1] + ']';
                    mails.appendChild(zeile);
                }
                li.querySelector('button').addEventListener('click', function () { li.remove(); if (zeile) zeile.remove(); zaehlen(); });
                ul.appendChild(li);
            }
            feld.value = '';
            zaehlen();
        }
        feld.addEventListener('input', function () { if (gueltig[feld.value.trim()]) hinzu(); });
        feld.addEventListener('change', hinzu);
        feld.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); hinzu(); } });
        if (word) word.addEventListener('change', zaehlen);
        los.forEach(function (b) {
            b.addEventListener('click', function (e) {
                if (b.value === 'mail') {
                    var n = ul.children.length;
                    var leer = mails ? Array.prototype.filter.call(mails.querySelectorAll('input'), function (i) { return !i.value.trim(); }).length : 0;
                    if (leer && !window.confirm(leer === 1 ? 'Bei einer Person fehlt noch die E-Mail-Adresse – sie bekommt keine Mail. Trotzdem senden?' : 'Bei ' + leer + ' Personen fehlt noch die E-Mail-Adresse – sie bekommen keine Mail. Trotzdem senden?')) { e.preventDefault(); return; }
                    if (!window.confirm((n === 1 ? 'Jetzt per E-Mail an die Person schicken?' : 'Jetzt per E-Mail an ' + n + ' Personen schicken?') + '\n\nJede Person bekommt ihre eigene PDF an die Adresse aus MeinVerein.')) { e.preventDefault(); return; }
                    f.removeAttribute('target');
                } else {
                    f.setAttribute('target', '_blank');
                }
            });
        });
        root.querySelectorAll('[data-besch-erneut-mail]').forEach(function (b) {
            b.addEventListener('click', function (e) {
                if (!window.confirm('Bescheinigung erneut per E-Mail an ' + b.getAttribute('data-besch-erneut-mail') + ' schicken?')) { e.preventDefault(); return; }
                b.form.removeAttribute('target');
            });
            b.form.querySelector('[value=pdf]').addEventListener('click', function () { b.form.setAttribute('target', '_blank'); });
        });
        root.querySelectorAll('[data-besch-loeschen]').forEach(function (b) {
            b.addEventListener('click', function (e) {
                if (!window.confirm('Eintrag für ' + b.getAttribute('data-besch-loeschen') + ' aus „Zuletzt erstellt“ löschen?')) { e.preventDefault(); }
            });
        });
        var weg = root.querySelector('[data-besch-weg]');
        if (weg) {
            var wahl = root.querySelectorAll('[data-besch-wahl]');
            var alle = weg.querySelector('[data-besch-alle]');
            var sammel = weg.querySelector('[data-besch-sammel]');
            var zaehlenWeg = function () {
                var n = Array.prototype.filter.call(wahl, function (c) { return c.checked; }).length;
                sammel.disabled = n === 0;
                sammel.textContent = n ? n + ' löschen' : 'Ausgewählte löschen';
                alle.checked = n > 0 && n === wahl.length;
                alle.indeterminate = n > 0 && n < wahl.length;
            };
            wahl.forEach(function (c) { c.addEventListener('change', zaehlenWeg); });
            alle.addEventListener('change', function () { wahl.forEach(function (c) { c.checked = alle.checked; }); zaehlenWeg(); });
            weg.addEventListener('submit', function (e) {
                var n = Array.prototype.filter.call(wahl, function (c) { return c.checked; }).length;
                if (!window.confirm(n === 1 ? '1 Eintrag aus „Zuletzt erstellt“ löschen?' : n + ' Einträge aus „Zuletzt erstellt“ löschen?')) { e.preventDefault(); }
            });
            zaehlenWeg();
        }
        root.querySelectorAll('[data-besch-einst-auf]').forEach(function (a) {
            a.addEventListener('click', function () { var d = root.querySelector('#tsvp-besch-einst'); if (d) d.open = true; });
        });
        arten.forEach(function (c) { c.addEventListener('change', function () { zeigen(); zaehlen(); }); });
        zeigen();
        zaehlen();
    })();

    // Höhe der Kopfzeile merken, damit die Navigation darunter kleben bleibt
    var head = root.querySelector('.tsvp-header');
    function setHeaderHoehe() {
        if (head) root.style.setProperty('--tsvp-header-h', head.offsetHeight + 'px');
    }
    setHeaderHoehe();
    window.addEventListener('resize', setHeaderHoehe);

    // Mitgliederlisten: alle an-/abwählen, Senden nur mit Auswahl
    document.addEventListener('change', function (e) {
        var t = e.target;
        if (t.matches && t.matches('[data-abtl-alle]')) {
            document.querySelectorAll('[data-abtl-wahl]').forEach(function (c) { c.checked = t.checked; });
        }
        if (t.matches && (t.matches('[data-abtl-alle]') || t.matches('[data-abtl-wahl]'))) {
            var b = document.querySelector('[data-abtl-senden]');
            if (b) { b.disabled = !document.querySelector('[data-abtl-wahl]:checked'); }
        }
    });
})();

/* Passwort-Sicherheitscheck: Prüfliste + Stärke live, Absenden nur bei erfüllten Regeln */
(function () {
    function regeln(pw, wdh) {
        return {
            laenge: pw.length >= 8 && pw.length <= 128,
            gross: /\p{Lu}/u.test(pw) && /\p{Ll}/u.test(pw),
            zahl: /\d/.test(pw),
            sonder: /[^\p{L}\d\s]/u.test(pw),
            gleich: pw !== '' && pw === wdh
        };
    }
    function pruefen(form) {
        var box = form.querySelector('[data-pwcheck]');
        var neu = form.querySelector('[data-pw-neu]');
        if (!box || !neu) return true;
        var wdhF = form.querySelector('[data-pw-wdh]');
        var pw = neu.value, wdh = wdhF ? wdhF.value : pw;
        var optional = neu.hasAttribute('data-pw-optional');
        box.hidden = optional && pw === '' && wdh === '';
        var r = regeln(pw, wdh), n = 0;
        Object.keys(r).forEach(function (k) {
            var li = box.querySelector('[data-pw-regel="' + k + '"]');
            if (li) li.classList.toggle('is-ok', r[k]);
            if (k !== 'gleich' && r[k]) n++;
        });
        var stufe = pw === '' ? 0 : (n <= 1 ? 1 : (n < 4 ? 2 : 3));
        box.setAttribute('data-stufe', stufe);
        var t = box.querySelector('[data-pw-text]');
        if (t) t.textContent = ['–', 'schwach', 'mittel', pw.length >= 12 ? 'stark' : 'ok'][stufe];
        var alles = n === 4 && r.gleich;
        return (optional && pw === '' && wdh === '') || alles;
    }
    document.addEventListener('input', function (e) {
        if (e.target.matches && e.target.matches('[data-pw-neu], [data-pw-wdh]')) pruefen(e.target.form);
    });
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (!f.querySelector || !f.querySelector('[data-pwcheck]')) return;
        if (!pruefen(f)) {
            e.preventDefault();
            e.stopImmediatePropagation();
            var box = f.querySelector('[data-pwcheck]');
            box.hidden = false;
            box.classList.add('is-fehler');
            var neu = f.querySelector('[data-pw-neu]');
            if (neu) neu.focus();
        }
    }, true);
    document.querySelectorAll('form').forEach(function (f) { if (f.querySelector('[data-pwcheck]')) pruefen(f); });
})();

/* Backup: Passwortfelder nur bei „Backup als Anhang“ */
document.addEventListener('change', function (e) {
    if (!e.target.matches || !e.target.matches('[data-backup-art]')) return;
    var f = e.target.closest('form'), pf = f && f.querySelector('[data-backup-pwfeld]');
    if (pf) pf.hidden = e.target.value !== 'mail';
});

/* Startseite: Altersstruktur nach Abteilung umschalten */
document.addEventListener('change', function (e) {
    if (!e.target.matches || !e.target.matches('[data-mst-alter-wahl]')) return;
    var box = e.target.closest('[data-mst-alter]');
    box.querySelectorAll('[data-mst-alter-teil]').forEach(function (t) { t.hidden = t.getAttribute('data-mst-alter-teil') !== e.target.value; });
});

/* Lern-App der Academy. Aufbau und Vertrag mit dem Server: docs/ARCHITEKTUR.md */
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s),
    $$ = (s, r = document) => [...r.querySelectorAll(s)],
    M = $('#m');
  const h = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => '&#' + c.charCodeAt(0) + ';');
  const A = window.ACADEMY,
    D = window.AcademyDienst,
    ROLLEN = A.rollen,
    AUFGABEN = A.aufgaben,
    MAXFRAGEN = A.maxfragen;
  const S = { ok: {}, txt: {}, tr: null, sch: { id: 'meldung', x: {} }, schicht: null, ...(A.stand || {}) };
  S.fall = { u: '', ti: '', x: '', b: '', q: '', ...S.fall };
  const AUFTRAG = A.auftrag;
  const melde = (t) => {
    let b = $('#hinweis');
    if (!t) return b?.remove();
    if (!b) {
      b = document.createElement('p');
      b.id = 'hinweis';
      b.setAttribute('role', 'alert');
      b.className = 'hinweis';
      document.body.append(b);
    }
    b.textContent = t;
  };
  // Speichert kurz nach der letzten Änderung und nie zweimal gleichzeitig, damit ein alter Stand keinen neuen überholt.
  let offen = false,
    laeuft = false,
    zeit = 0;
  async function sichern(ende = false) {
    clearTimeout(zeit);
    zeit = 0;
    if (!offen || (laeuft && !ende)) return;
    offen = false;
    laeuft = true;
    try {
      await D.speichern(S, ende);
      melde('');
    } catch (f) {
      // Abgemeldet oder abgelehnt: Wiederholen hilft nicht, erst die nächste Änderung versucht es neu.
      if (f.code === 'anmeldung' || f.code === 'eingabe') melde(f.message);
      else {
        offen = true;
        melde('Gerade nicht gespeichert. Prüf deine Verbindung, die Academy versucht es weiter.');
        zeit = setTimeout(sichern, 8000);
      }
    } finally {
      laeuft = false;
    }
    if (offen && !zeit) zeit = setTimeout(sichern, 800);
  }
  const save = () => {
    offen = true;
    clearTimeout(zeit);
    zeit = setTimeout(sichern, 800);
  };
  addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') sichern(true);
  });
  addEventListener('pagehide', () => sichern(true));
  const HAK = '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M2 8l4 4 8-8"/></svg>',
    PLAY = '<span class="pl"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 1l20 11L3 23z"/></svg></span>';
  const EXTRA = {
    t: {
      h: '#trainer',
      t: 'Interview-Trainer: Führe ein ganzes Gespräch',
      x: 'Wähle eine Person, bereite deine Fragen vor und führe das Interview.',
      b: 2,
      k: 'Trainer',
    },
    i: {
      h: '#interview',
      t: 'So funktioniert ein Interview',
      x: 'Vom ersten Anruf bis zur Freigabe der Zitate, mit Videos und einer gespielten Szene.',
      b: 2,
      k: 'Anleitung',
    },
    s: {
      h: '#schreiben',
      t: 'Schreibtrainer: Schreib deinen ersten Text',
      x: 'Schreib einen Vorspann oder eine Meldung und bekomm sofort Hinweise mit dem passenden Video.',
      b: 10,
      k: 'Trainer',
    },
  };
  for (const f in FALLTEILE)
    EXTRA[f] = { h: '#fall-' + f, t: FALLTEILE[f][0], x: FALLTEILE[f][1], k: 'Fall', img: A.basis + 'img/fall.svg' };
  for (const i in REDIGIEREN)
    EXTRA[i] = { h: '#redigieren-' + i, t: REDIGIEREN[i].t, x: REDIGIEREN[i].f, k: 'Satz', img: A.basis + 'img/kurs-redigieren.svg' };
  const alle = KURSE.flatMap((k) => k.teile),
    fertig = (k) => k.teile.filter((t) => S.ok[t]).length;
  const bild = (i) =>
      EXTRA[i]?.img ?? (A.bilder ? `${A.basis}img/privat/${VIDEOS[EXTRA[i]?.b ?? i][2]}.jpg` : `${A.basis}img/kurs-${kursVon(i).id}.svg`),
    kursVon = (i) => KURSE.find((k) => k.teile.includes(i)),
    ziel = (t) => EXTRA[t]?.h ?? '#lektion-' + t,
    titel = (t) => EXTRA[t]?.t ?? VIDEOS[t][0];
  const bar = (a, b) => `<div class="bar" role="img" aria-label="${a} von ${b} erledigt"><i style="width:${(a / b) * 100}%"></i></div>`;
  const naechste = () => alle.find((t) => !S.ok[t]);
  const ZUSTAND = { eingereicht: 'Eingereicht', ueberarbeitung: 'Zur Überarbeitung', freigegeben: 'Freigegeben' };

  let tab = 'kurse';
  function start() {
    const n = naechste() ?? 3,
      k = kursVon(n),
      d = alle.filter((t) => S.ok[t]).length,
      wartet = ['eingereicht', 'freigegeben'].includes(A.abgabe?.zustand),
      vorn = !wartet && (S.schicht || !d);
    M.innerHTML = `<div class="start">${vorn ? schichtKarte() : `<article class="k"><a class="bild" href="${ziel(n)}" aria-label="${h(titel(n))} öffnen"><img src="${bild(n)}" alt="">${EXTRA[n] ? '' : PLAY}</a><div class="pad st"><div><p class="kick">${d ? 'Weiterlernen' : 'Beginne hier'} · ${h(k.titel)}</p><h1 tabindex="-1">${h(titel(n))}</h1></div><p>${h(EXTRA[n]?.x ?? VIDEOS[n][1])}</p><div class="reihe"><a class="b" href="${ziel(n)}">${EXTRA[n] ? 'Los geht es' : 'Lektion starten'}</a><span class="klein mut">${d} von ${alle.length} Lektionen erledigt</span></div>${bar(d, alle.length)}</div></article>`}
 <div>${vorn ? '' : `<a class="k pad" href="#schicht" style="display:block;color:#000;text-decoration:none;margin-bottom:20px;padding-block:20px"><h3 style="font-size:21px">Redaktionsschicht</h3><p style="margin:4px 0 0">${A.abgabe ? `Deine Meldung: ${ZUSTAND[A.abgabe.zustand]}` : h(AUFTRAG.titel)}</p></a>`}<a class="tr" href="#trainer"><h2>Interview-Trainer</h2><div class="bl du">Wann ist die Entscheidung gefallen?</div><div class="bl">Wissen Sie, Oberwaldbach steht gut da. Wir haben heuer den Kindergarten renoviert.</div><span class="b">Interview üben</span></a><a class="k pad" href="#schreiben" style="display:block;color:#000;text-decoration:none;margin-top:20px;padding-block:20px"><h3 style="font-size:21px">Schreibtrainer</h3><p style="margin:4px 0 0">Schreib einen Text und sieh sofort, welcher Tipp von Ambra ihn besser macht.</p></a>
 <div class="tabs" role="group" aria-label="Liste">${[
   ['kurse', 'Kurse'],
   ['tut', 'Tutorials'],
   ['tipps', 'Schreibtipps'],
 ]
   .map((t) => `<button data-t="${t[0]}" aria-pressed="${t[0] === tab}">${t[1]}</button>`)
   .join('')}</div><div id="li"></div></div></div>`;
    const li = () => {
      $('#li').innerHTML = (
        tab === 'kurse'
          ? KURSE.slice(0, 5).map((k) => [`#kurs-${k.id}`, bild(k.teile[0]), `${fertig(k)} von ${k.teile.length} erledigt`, k.titel])
          : (tab === 'tut' ? [2, 3, 5, 6, 7] : [13, 14, 20, 26, 35]).map((i) => ['#lektion-' + i, bild(i), kursVon(i).titel, VIDEOS[i][0]])
      )
        .map((x) => `<a class="li" href="${x[0]}"><img src="${x[1]}" alt=""><div><span>${h(x[2])}</span><b>${h(x[3])}</b></div></a>`)
        .join('');
      $$('[data-t]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.t === tab));
    };
    li();
    $$('[data-t]').forEach(
      (b) =>
        (b.onclick = () => {
          tab = b.dataset.t;
          li();
        }),
    );
  }

  function kurse() {
    M.innerHTML = `<div class="kopf"><h1 class="l" tabindex="-1">Löse einen Fall oder feile an deinem Text</h1><p>Im Kurs „Fakten prüfen“ deckst du einen falschen Beitrag auf. Am Redigiertisch verbesserst du fünf Sätze. Sieben weitere Kurse begleiten dich mit den Videos von Ambra Schuster vom Thema bis zum Feinschliff.</p></div><div class="g">${KURSE.map((k) => `<a class="k" href="#kurs-${k.id}"><span class="bild"><img src="${bild(k.teile[0])}" alt=""></span><div class="pad"><h2>${h(k.titel)}</h2><p>${h(k.text)}</p><div class="fuss"><p class="klein mut" style="margin-bottom:6px">${fertig(k) === k.teile.length ? 'Abgeschlossen' : `${fertig(k)} von ${k.teile.length} Lektionen erledigt`}</p>${bar(fertig(k), k.teile.length)}</div></div></a>`).join('')}</div>`;
  }

  function kurs(id) {
    const k = KURSE.find((k) => k.id === id);
    if (!k) return kurse();
    const n = k.teile.find((t) => !S.ok[t]) ?? k.teile[0];
    M.innerHTML = `<div class="tg"><div class="k pad"><p class="kick">Kurs</p><h1 tabindex="-1">${h(k.titel)}</h1><ul class="weg" style="margin-top:14px">${k.teile.map((t) => `<li><a href="${ziel(t)}"><span class="hk ${S.ok[t] ? 'x' : ''}">${S.ok[t] ? HAK : ''}<span class="vh">${S.ok[t] ? 'erledigt' : 'offen'}</span></span>${EXTRA[t] ? `<span class="ph">${EXTRA[t].k}</span>` : `<img src="${bild(t)}" alt="">`}<b>${h(titel(t))}</b></a></li>`).join('')}</ul></div>
 <div class="k pad st"><h2>Dein Ziel</h2><p>${h(k.text)}</p>${bar(fertig(k), k.teile.length)}<p class="klein mut">${fertig(k)} von ${k.teile.length} Lektionen erledigt</p><a class="b" href="${ziel(n)}">${fertig(k) === k.teile.length ? 'Kurs wiederholen' : fertig(k) ? 'Weiterlernen' : 'Kurs starten'}</a></div></div>`;
  }

  const trifft = (s, w) =>
    /^[\wäöüß]/i.test(w)
      ? new RegExp(`(^|[^a-zäöüß])${w.replace(/[/.]/g, '\\$&')}(?![a-zäöüß])`, 'i').test(s)
      : s.toLowerCase().includes(w);
  function lektion(i) {
    const v = VIDEOS[i];
    if (!v) return kurse();
    const k = kursVon(i),
      u = v[3],
      p = k.teile.indexOf(i),
      nx = k.teile[p + 1];
    M.innerHTML = `<p style="margin-bottom:16px"><a href="#kurs-${k.id}">${h(k.titel)}</a> <span class="mut">· Lektion ${p + 1} von ${k.teile.length}</span></p><div class="zwei"><article class="k">${film(i)}<div class="pad st"><h1 tabindex="-1" style="font-size:28px">${h(v[0])}</h1><p>${h(v[1])}</p><p class="klein mut">Mit dem Klick auf das Video verbindet sich dein Browser mit YouTube.</p></div></article>
 <section class="k pad"><p class="kick">Übung</p><div id="u"></div><div id="r" aria-live="polite"></div></section></div>`;
    const U = $('#u'),
      R = $('#r'),
      gut = (kopf, txt) => {
        S.ok[i] = 1;
        save();
        R.innerHTML = `<div class="rueck"><h3>${h(kopf)}</h3><p style="margin-top:4px">${h(txt)}</p></div><div class="reihe" style="margin-top:18px"><a class="b" href="${nx != null ? ziel(nx) : '#kurs-' + k.id}">${nx != null ? 'Nächste Lektion' : 'Kurs abschließen'}</a></div>`;
      },
      nicht = (t) => (R.innerHTML = `<div class="rueck"><p>${h(t)}</p></div>`);
    if (u.t === 'wahl') {
      U.innerHTML = `<h2>${h(u.f)}</h2><div class="wahl">${u.o.map((o, n) => `<button data-n="${n}">${h(o)}</button>`).join('')}</div>`;
      $$('button', U).forEach(
        (b) =>
          (b.onclick = () => {
            if (+b.dataset.n === u.r) {
              b.className = 'ja';
              $$('button', U).forEach((x) => (x.disabled = true));
              gut('Richtig', u.w);
            } else {
              b.className = 'nein';
              nicht('Das ist es noch nicht. Versuch es noch einmal.');
            }
          }),
      );
    }
    if (u.t === 'streich') {
      const W = [];
      u.s.replace(/\{([^}]+)\}|([^\s{}]+)/g, (_, a, b) => {
        if (a) W.push([a, 1]);
        else if (/^[.,]$/.test(b)) W[W.length - 1][0] += b;
        else W.push([b, 0]);
      });
      U.innerHTML = `<h2>Tippe auf alles, was wegkann.</h2><p class="streich">${W.map((w, n) => `<button data-n="${n}" aria-pressed="false">${h(w[0])}</button>`).join(' ')}</p><button class="b" id="pr" style="margin-top:14px">Prüfen</button>`;
      $$('[data-n]', U).forEach((b) => (b.onclick = () => b.setAttribute('aria-pressed', b.getAttribute('aria-pressed') !== 'true')));
      $('#pr').onclick = () => {
        let zu = 0,
          fehlt = 0;
        $$('[data-n]', U).forEach((b) => {
          const a = b.getAttribute('aria-pressed') === 'true',
            s = W[b.dataset.n][1];
          if (a && !s) zu++;
          if (!a && s) fehlt++;
        });
        if (!zu && !fehlt) gut('Perfekt gekürzt', u.w);
        else
          nicht(
            [
              fehlt && (fehlt === 1 ? 'Eine Stelle kann noch weg.' : fehlt + ' Stellen können noch weg.'),
              zu && (zu === 1 ? 'Ein gestrichenes Wort wird gebraucht.' : zu + ' gestrichene Wörter werden gebraucht.'),
            ]
              .filter(Boolean)
              .join(' '),
          );
      };
    }
    if (u.t === 'um') {
      U.innerHTML = `<h2>Schreib den Satz besser.</h2><p class="orig">${h(u.a)}</p><label for="ta">${h(u.w)}</label><textarea id="ta" rows="3" placeholder="Dein Satz"></textarea><div class="reihe" style="margin-top:14px"><button class="b" id="pr">Prüfen</button><button class="b o" id="lo">Lösung zeigen</button></div>`;
      const t = $('#ta');
      t.value = S.txt[i] || '';
      t.oninput = () => {
        S.txt[i] = t.value;
        save();
      };
      $('#pr').onclick = () => {
        const s = t.value.trim(),
          d = u.no.filter((w) => trifft(s, w)),
          f = u.must.filter((w) => !s.toLowerCase().includes(w));
        if (s.split(/\s+/).length < 3) return nicht('Schreib einen ganzen Satz.');
        if (d.length) return nicht(`Hier steckt noch etwas drin, das wegsoll: ${d.map((w) => '„' + w.trim() + '“').join(', ')}`);
        if (f.length)
          return nicht('Der Inhalt soll gleich bleiben. Es fehlt: ' + f.map((w) => w.replace(/^./, (c) => c.toUpperCase())).join(', '));
        gut('Geschafft', 'So könnte es auch klingen: ' + u.l);
      };
      $('#lo').onclick = () => gut('Ein Vorschlag', u.l);
    }
  }

  /* Video: YouTube lädt erst nach dem Klick, vorher erfährt es nichts. */
  const film = (i, stil = '') =>
    `<a class="bild" style="${stil}" data-film="${i}" href="https://www.youtube.com/watch?v=${VIDEOS[i][2]}" target="_blank" rel="noopener" aria-label="Video abspielen: ${h(VIDEOS[i][0])}"><img src="${bild(i)}" alt="">${PLAY}</a>`;
  M.addEventListener('click', (e) => {
    const a = e.target.closest('[data-film]');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    const v = VIDEOS[a.dataset.film],
      f = document.createElement('iframe');
    f.src = `https://www.youtube-nocookie.com/embed/${v[2]}?autoplay=1&rel=0`;
    f.title = v[0];
    f.allow = 'autoplay; fullscreen; encrypted-media; picture-in-picture';
    f.allowFullscreen = true;
    f.className = 'film';
    f.style.cssText = a.style.cssText;
    a.replaceWith(f);
    f.focus();
  });

  /* Eigener Fall: Fakten prüfen */
  const stellen = (l, w) =>
    `<option value="">Bitte wählen</option>${l.map(([v, t]) => `<option value="${v}" ${v === w ? 'selected' : ''}>${h(t)}</option>`).join('')}`;
  // Zeigt die Budgetzeile, nennt aber nicht den Fehler: Die Zahl vergleicht und verbessert die Person selbst.
  function betragHinweis(betrag, quelle) {
    const [name, zeile] = FALL.quellen.find((x) => x[2] === 'budget');
    if (betrag.trim() && betragVon(betrag) !== 62000) return `Vergleiche deine Zahl mit dieser Zeile. ${name}: „${zeile}“. Stimmen alle Nullen?`;
    if (quelle === 'kommentar') return 'Ein Cousin ist kein Beleg. Such eine Unterlage, in der die Kosten stehen.';
    if (quelle && quelle !== 'budget') return 'In dieser Unterlage steht kein Betrag. Such die Zeile mit den Kosten.';
    return '';
  }
  const fotoBild = (k) =>
    `<div class="foto"><img src="${A.basis}img/fall.svg" alt="Gezeichnetes Foto: ein versperrtes Haus mit Schild, davor ein Baum, ein Plakat und ein Fahrrad">${k || ''}</div>`;
  const postKarte = (foto = true) =>
    `<div class="post"><p style="margin:0"><b>Oberwaldbach Aktuell</b> <span class="klein mut">· 12. Dezember, 9.14 Uhr</span></p><p>${FALL.post.map((x) => x[0]).join(' ')}</p>${foto ? fotoBild() : ''}<p class="klein mut">1.204 Mal geteilt</p></div>`;
  function fall(id) {
    const f = FALLTEILE[id];
    if (!f) return kurse();
    const k = kursVon(id),
      p = k.teile.indexOf(id),
      nx = k.teile[p + 1];
    M.innerHTML = `<p style="margin-bottom:16px"><a href="#kurs-${k.id}">${h(k.titel)}</a> <span class="mut">· Schritt ${p + 1} von ${k.teile.length}</span></p><div class="zwei"><article class="k pad"><h1 tabindex="-1" style="font-size:28px">${h(f[0])}</h1><p style="margin-top:8px">${h(f[1])}</p><div id="mat"></div></article><section class="k pad"><div id="u"></div><div id="r" aria-live="polite"></div></section></div>`;
    const A = $('#mat'),
      U = $('#u'),
      R = $('#r'),
      sag = (t) => (R.innerHTML = `<div class="rueck"><p>${h(t)}</p></div>`),
      gut = (kopf, t) => {
        S.ok[id] = 1;
        save();
        R.innerHTML = `<div class="rueck"><h3>${h(kopf)}</h3><p style="margin-top:4px">${h(t)}</p></div><div class="reihe" style="margin-top:18px"><a class="b" href="${nx ? ziel(nx) : '#kurs-' + k.id}">${nx ? 'Nächster Schritt' : 'Kurs abschließen'}</a></div>`;
      };
    if (id === 'f1') {
      A.innerHTML = postKarte();
      let n = 0;
      U.innerHTML = `<h2>Überprüfbar oder Meinung?</h2>${FALL.post.map((x, i) => `<div class="satz"><p>${h(x[0])}</p><div class="reihe" data-i="${i}" role="group" aria-label="Satz ${i + 1}"><button class="b o" data-v="1">Überprüfbar</button><button class="b o" data-v="0">Meinung</button></div><p class="klein" role="status"></p></div>`).join('')}`;
      $$('[data-i]', U).forEach((g) =>
        $$('button', g).forEach(
          (b) =>
            (b.onclick = () => {
              const x = FALL.post[g.dataset.i];
              if (+b.dataset.v !== x[1]) {
                b.classList.add('falsch');
                g.nextElementSibling.textContent = 'Überleg noch einmal: Könntest du es nachschlagen oder jemanden fragen?';
                return;
              }
              b.classList.remove('o');
              $$('button', g).forEach((y) => (y.disabled = true));
              g.nextElementSibling.textContent = x[2];
              if (++n === FALL.post.length)
                gut(
                  'Drei Behauptungen bleiben übrig',
                  'Genau diese drei prüfst du jetzt. Meinungen sind erlaubt und brauchen keinen Faktencheck.',
                );
            }),
        ),
      );
    }
    if (id === 'f2') {
      let q = 0;
      A.innerHTML = `<div class="wahl">${FALL.quellen.map((x, i) => `<button data-q="${i}"><b>${h(x[0])}</b><br>${h(x[1])}</button>`).join('')}</div>`;
      const z = () => {
        U.innerHTML = `<p class="kick">Frage ${q + 1} von ${FALL.fragen.length}</p><h2>${h(FALL.fragen[q][0])}</h2><p style="margin-top:8px">Tippe auf die Unterlage, die das am besten beantwortet.</p>`;
      };
      z();
      $$('[data-q]', A).forEach(
        (b) =>
          (b.onclick = () => {
            if (q >= FALL.fragen.length) return;
            const x = FALL.fragen[q];
            if (+b.dataset.q !== x[1])
              return sag(
                b.dataset.q === '0'
                  ? 'Ein Cousin ist kein Beleg. Such jemanden, der es selbst weiß oder verantwortet.'
                  : 'Diese Unterlage beantwortet eine andere Frage.',
              );
            b.classList.add('ja');
            q++;
            if (q < FALL.fragen.length) {
              sag(x[2]);
              z();
            } else gut('Alle drei Fragen sind geklärt', x[2]);
          }),
      );
    }
    if (id === 'f3') {
      const da = new Set();
      A.innerHTML =
        fotoBild(
          FALL.spuren
            .map(
              (x, i) =>
                `<button data-s="${i}" aria-label="Bildstelle ${i + 1} untersuchen" style="left:${x[0]}%;top:${x[1]}%;width:${x[2]}%;height:${x[3]}%"></button>`,
            )
            .join(''),
        ) + '<p class="klein mut" style="margin-top:8px">Laut Beitrag aufgenommen am 12. Dezember in Oberwaldbach.</p>';
      const z = () =>
        (U.innerHTML = `<h2>Tippe auf verdächtige Stellen im Bild.</h2><p style="margin-top:8px">${da.size} von 3 gefunden</p>${[...da].map((i) => `<div class="beleg"><span class="hk x">${HAK}</span><p><b>${h(FALL.spuren[i][4])}.</b> ${h(FALL.spuren[i][5])}</p></div>`).join('')}`);
      z();
      $('.foto', A).onclick = (e) => {
        const b = e.target.closest('button');
        if (!b) {
          if (da.size < 3) sag('Hier ist nichts auffällig. Achte auf Schrift und auf die Natur.');
          return;
        }
        b.classList.add('da');
        da.add(b.dataset.s);
        z();
        if (da.size === 3)
          gut(
            'Das Foto zeigt ein anderes Haus',
            'Bei echten Fotos hilft zusätzlich die umgekehrte Bildersuche. Sie zeigt, wo ein Bild schon früher aufgetaucht ist.',
          );
        else R.innerHTML = '';
      };
    }
    if (id === 'f4') {
      A.innerHTML = `<div class="post"><p style="margin:0"><b>Story-Umfrage</b> <span class="klein mut">· Oberwaldbach Aktuell</span></p><p>Soll das Jugendzentrum bleiben?</p><div class="balken"><span>Ja</span>${bar(80, 100)}<b>80 %</b></div><div class="balken"><span>Nein</span>${bar(20, 100)}<b>20 %</b></div><p class="klein mut" style="margin-top:14px">10 Stimmen</p></div><p style="margin-top:16px">Zum Vergleich: Rund 80 Jugendliche kommen laut Leiterin jede Woche ins Haus.</p>`;
      U.innerHTML = `<h2>Wie viele Menschen haben Ja gesagt?</h2><div class="reihe" style="margin-top:12px"><input type="text" id="za" inputmode="numeric" aria-label="Anzahl" style="width:120px"><button class="b" id="pr">Prüfen</button></div><div id="u2"></div>`;
      $('#pr').onclick = () => {
        if (!/^(8|acht)$/i.test($('#za').value.trim())) return sag('Rechne 80 Prozent von 10 Stimmen.');
        R.innerHTML = '';
        $('#pr').disabled = true;
        $('#u2').innerHTML =
          `<h2 style="margin-top:26px">Es waren acht. Welcher Satz ist fair?</h2><div class="wahl">${FALL.saetze.map((x, i) => `<button data-n="${i}">${h(x)}</button>`).join('')}</div>`;
        $$('#u2 button').forEach(
          (b) =>
            (b.onclick = () => {
              if (b.dataset.n !== '1') {
                b.className = 'nein';
                return sag('So klingt es, als hätte jemand den ganzen Ort gefragt.');
              }
              b.className = 'ja';
              $$('#u2 button').forEach((x) => (x.disabled = true));
              gut('Fair formuliert', 'Nenne immer, wie viele Menschen gefragt wurden und wer gefragt hat.');
            }),
        );
      };
    }
    if (id === 'f5') {
      const F = S.fall;
      A.innerHTML = `<h3 style="margin-top:18px">Dein Notizblock</h3><ul class="akte"><li>Das Haus hat bis 31. Dezember offen, sagt die Leiterin.</li><li>Es kostet laut Budget 62.000 Euro im Jahr.</li><li>Die Gemeinde schließt es mit Jahresende. Das bestätigt ihre Aussendung.</li><li>Das Foto zeigt Unterwaldbach und stammt vermutlich aus 2019.</li><li>An der Umfrage nahmen zehn Personen teil.</li></ul>${postKarte(false)}`;
      U.innerHTML = `<h2>Wie lautet dein Urteil?</h2><div class="wahl">${['Stimmt', 'Großteils falsch', 'Frei erfunden'].map((x) => `<button data-u="${x}">${x}</button>`).join('')}</div><p class="klein" id="um" role="status" style="margin-top:8px;min-height:21px"></p><div class="feld"><h3>Woher weißt du das?</h3><label for="be">Diesen Betrag veröffentlichst du</label><input type="text" id="be" maxlength="80" placeholder="Zahl und Euro"><label for="bq">Hier hast du ihn gefunden</label><select id="bq">${stellen(FALL.quellen.map((x) => [x[2], x[0]]), F.q)}</select><p class="klein" id="bh" role="status"></p></div><label for="ti" style="margin-top:14px">Titel</label><input type="text" id="ti"><label for="fx" style="margin-top:14px">Dein Faktencheck in drei bis fünf Sätzen</label><textarea id="fx" rows="7"></textarea><p class="klein mut" style="margin-top:12px">Diese Liste erkennt nur, ob die vier Themen in deinem Text vorkommen. Ob deine Angaben stimmen, prüfst du selbst.</p><div id="ck"></div><p class="klein" id="nu" role="status"></p><button class="b" id="pr" style="margin-top:16px">Fertigstellen</button>`;
      const ok = 'Großteils falsch',
        ck = () => {
          $('#ck').innerHTML = FALLPRUEF.map((c) => {
            const d = c[1].test(F.x);
            return `<div class="beleg"><span class="hk ${d ? 'x' : ''}">${d ? HAK : ''}<span class="vh">${d ? 'enthalten' : 'fehlt'}</span></span><span>${c[0]}</span></div>`;
          }).join('');
          $('#nu').textContent = /620[.\s]?000/.test(F.ti + ' ' + F.x)
            ? 'In deinem Text steht auch 620.000 Euro. Mach klar, dass diese Zahl aus dem Beitrag stammt und falsch ist.'
            : '';
        },
        be = () => ($('#bh').textContent = betragHinweis(F.b, F.q)),
        ur = () => {
          $$('[data-u]').forEach((b) => {
            b.className = b.dataset.u === F.u ? 'ja' : '';
            b.setAttribute('aria-pressed', b.dataset.u === F.u);
          });
          $('#um').textContent = !F.u
            ? ''
            : F.u === ok
              ? 'Passt: Die Schließung kommt, aber Zeitpunkt, Kosten und Foto sind falsch.'
              : F.u === 'Stimmt'
                ? 'Schau auf den Notizblock: Zeitpunkt, Kosten und Foto passen nicht.'
                : 'Einen wahren Kern gibt es: Die Gemeinde schließt das Haus mit Jahresende.';
        };
      $('#be').value = F.b;
      $('#be').oninput = (e) => {
        F.b = e.target.value;
        save();
        $('#bh').textContent = '';
      };
      $('#be').onchange = be;
      $('#bq').onchange = (e) => {
        F.q = e.target.value;
        save();
        be();
      };
      if (F.b && F.q) be();
      $('#ti').value = F.ti;
      $('#fx').value = F.x;
      $('#ti').oninput = (e) => {
        F.ti = e.target.value;
        save();
        ck();
      };
      $('#fx').oninput = (e) => {
        F.x = e.target.value;
        save();
        ck();
      };
      $$('[data-u]').forEach(
        (b) =>
          (b.onclick = () => {
            F.u = b.dataset.u;
            save();
            ur();
          }),
      );
      ck();
      ur();
      $('#pr').onclick = () => {
        const fe = FALLPRUEF.filter((c) => !c[1].test(F.x)).map((c) => c[0]);
        if (F.u !== ok) return sag('Wähle zuerst das passende Urteil.');
        if (!F.b.trim() || !F.q) return sag('Woher weißt du das? Trag den Betrag ein und wähl die Unterlage, in der er steht.');
        if (betragHinweis(F.b, F.q)) {
          be();
          return sag(betragHinweis(F.b, F.q));
        }
        if (!F.ti.trim()) return sag('Dein Faktencheck braucht noch einen Titel.');
        if (F.x.trim().split(/\s+/).length < 20) return sag('Schreib mindestens 20 Wörter.');
        if (fe.length) return sag('Das fehlt noch: ' + fe.join(', ') + '.');
        gut(
          'Dein erster Faktencheck ist fertig',
          'Betrag und Fundstelle passen zusammen. Alles andere prüft die Academy nicht. Lies den Text noch einmal selbst.',
        );
        $('#r').insertAdjacentHTML(
          'afterbegin',
          `<div class="post"><span class="stempel">${ok}</span><h2 style="margin-top:12px">${h(F.ti)}</h2><p style="white-space:pre-wrap;overflow-wrap:anywhere">${h(F.x)}</p></div>`,
        );
        $('#r .reihe').innerHTML = '<a class="b o" href="#schreiben" id="feil">Im Schreibtrainer feilen</a>';
        $('#r .reihe').insertAdjacentHTML(
          'beforebegin',
          `<div class="tr" style="margin-top:18px"><h3>Die Kosten kennst du. Finde jetzt heraus, wann die Entscheidung fiel.</h3><a class="b" href="${h(A.anmelden || '#schicht-interview')}" id="weiter">Bürgermeisterin befragen</a></div>`,
        );
        $('#weiter').onclick = () => S.schicht || beginne();
        $('#feil').onclick = () => {
          const t = F.ti + '\n\n' + F.x,
            a = S.sch.x.eigen || '';
          S.sch.id = 'eigen';
          if (!a.includes(F.x)) S.sch.x.eigen = a.trim() ? a + '\n\n' + t : t;
          save();
        };
      };
    }
  }

  /* Interview-Trainer */
  let laut = false,
    lauf = 0;
  const ARTEN = {
    offen: 'Offene Frage, sie lädt zum Erzählen ein.',
    genau: 'Genaue Frage, sie verlangt eine Tatsache.',
    geschlossen: 'Lässt sich mit Ja oder Nein beantworten.',
    doppelt: 'Zwei Fragen auf einmal. Dein Gegenüber sucht sich die leichtere aus.',
    suggestiv: 'Die Frage legt die Antwort nahe.',
    aussage: 'Das ist eine Aussage. Stell eine Frage.',
  };
  const stimme = window.speechSynthesis,
    still = () => stimme?.cancel(),
    sprich = (t) => {
      still();
      const u = new SpeechSynthesisUtterance(t),
        v = stimme.getVoices().filter((v) => v.lang.toLowerCase().startsWith('de'));
      u.lang = 'de-AT';
      u.voice = v.find((v) => /AT$/i.test(v.lang)) || v[0] || null;
      stimme.speak(u);
    };
  // Die Redaktionsschicht führt ihr eigenes Gespräch. So bleibt das freie Üben daneben unberührt.
  const inSchicht = () => location.hash.startsWith('#schicht') && !!S.schicht,
    hier = () => (inSchicht() ? S.schicht : S),
    leer = (id) => ({ id, st: 'vor', plan: ['', '', ''], chat: [], aus: null, entwurf: '' });
  const rolle = () => ROLLEN.find((r) => r.id === hier().tr?.id);

  function trainer() {
    const T = hier().tr;
    if (!T) return wahlRolle();
    if (T.st === 'vor') return vorbereiten();
    if (T.st === 'gespraech') return gespraech();
    if (T.st === 'vergleich') return vergleich();
    return auswertung();
  }
  const akte = (r) =>
    `<div class="reihe" style="flex-wrap:nowrap"><span class="av">${r.ini}</span><div><h3>${r.name}</h3><p class="klein mut">${r.amt}</p></div></div>`;
  function wahlRolle() {
    if (A.anmelden) {
      M.innerHTML = `<div class="k pad st"><h1 tabindex="-1">Interview-Trainer</h1><p>Für den Trainer brauchst du ein Konto. Dann bleibt dein Gespräch gespeichert und du kannst später weitermachen.</p><div class="reihe"><a class="b" href="${h(A.anmelden)}">Anmelden</a><a class="b o" href="#interview">So funktioniert ein Interview</a></div></div>`;
      return;
    }
    M.innerHTML = `<div class="kopf"><h1 class="l" tabindex="-1">Wen möchtest du interviewen?</h1><p>Du bereitest drei Fragen vor, führst ein Gespräch mit höchstens ${MAXFRAGEN} Fragen und bekommst danach eine Auswertung. Alle Personen sind erfunden.</p><p><a href="#interview">Zuerst ansehen: So funktioniert ein Interview</a></p></div><div class="g">${ROLLEN.map((r) => `<button class="k rolle" data-r="${r.id}"><span class="pad"><span class="kick" style="margin:0">${r.stufe} · ${r.art}</span>${akte(r)}<span>${r.lage}</span><span class="fuss"><span class="b">Vorbereiten</span></span></span></button>`).join('')}</div>`;
    $$('[data-r]').forEach(
      (b) =>
        (b.onclick = () => {
          hier().tr = leer(b.dataset.r);
          save();
          zeig();
        }),
    );
  }
  function vorbereiten() {
    const r = rolle();
    M.innerHTML = `<div class="tg"><div class="k pad st"><p class="kick">Schritt 1 von 3 · Vorbereitung</p><h1 tabindex="-1">Was willst du von ${r.name} wissen?</h1><p>Schreib drei Fragen auf. Du siehst sie während des Gesprächs neben dir und kannst jederzeit davon abweichen.</p>${[0, 1, 2].map((i) => `<div><label for="p${i}">Frage ${i + 1}</label><textarea id="p${i}" rows="2"></textarea><p class="klein mut" id="h${i}" style="min-height:21px"></p></div>`).join('')}<div class="reihe"><button class="b" id="los">Gespräch beginnen</button>${inSchicht() ? '' : '<button class="b o" id="zur">Andere Person</button>'}</div></div><aside class="k pad st">${akte(r)}<p>${r.lage}</p><h3>Das weißt du schon</h3><ul class="akte">${r.akte.map((a) => `<li>${a}</li>`).join('')}</ul><h3>Dein Ziel</h3><p>${r.ziel}</p>${inSchicht() ? '<h3>Tipp</h3><p>Frag zuerst: „Wann ist die Entscheidung zur Schließung gefallen?“</p>' : ''}</aside></div>`;
    hier().tr.plan.forEach((x, i) => {
      const t = $('#p' + i),
        z = () => ($('#h' + i).textContent = t.value.trim().length > 8 ? pruefe(t.value)[1] : '');
      t.value = x;
      z();
      t.oninput = () => {
        hier().tr.plan[i] = t.value;
        save();
        z();
      };
    });
    $('#los').onclick = () => {
      hier().tr.st = 'gespraech';
      if (!hier().tr.chat.length) hier().tr.chat = [{ v: 'sie', x: r.start }];
      save();
      zeig();
    };
    if ($('#zur')) $('#zur').onclick = neu;
  }
  function neu() {
    lauf++;
    still();
    hier().tr = inSchicht() ? leer(AUFTRAG.rolle) : null;
    save();
    zeig();
  }
  const nFragen = (c = hier().tr.chat) => c.filter((c) => c.v === 'ich').length;
  // Zweiter Versuch: versuche[0] bleibt unverändert, chat beginnt mit derselben Vorgeschichte bis vor die Frage an der Stelle ab.
  const zweiter = (T) => T.versuche?.length === 1;
  const NACH = (i) => `<button class="nach" data-nach="${i}">Hier noch einmal nachfragen</button>`;
  function nachfragen(i) {
    const T = hier().tr;
    lauf++;
    still();
    Object.assign(T, { versuche: [T.chat], ab: i, chat: T.chat.slice(0, i), st: 'gespraech', aus: null, entwurf: '', neu: '', wahl: 1 });
    save();
    zeig();
  }
  const nachKnopf = () => $$('[data-nach]').forEach((b) => (b.onclick = () => nachfragen(+b.dataset.nach)));
  function gespraech() {
    const r = rolle();
    const T0 = hier().tr;
    if (T0.chat.at(-1)?.v === 'ich') T0.entwurf = T0.chat.pop().x;
    const zwei = zweiter(T0);
    M.innerHTML = `<h1 class="vh" tabindex="-1">Gespräch mit ${r.name}</h1><div class="tg"><section class="k"><div class="pad reihe" style="padding-block:18px;border-bottom:1px solid var(--line);justify-content:space-between">${akte(r)}<span class="klein mut" id="zae"></span></div>${zwei ? `<div class="pad st nochmal"><h2>Zweiter Versuch</h2><p>Bis hierher ist das Gespräch gleich. Vorher hast du gefragt:</p><p class="orig">${h(T0.versuche[0][T0.ab].x)}</p><p>Frag jetzt genauer. ${inSchicht() ? 'Probier es zum Beispiel mit: „An welchem Tag wurde der verbindliche Beschluss gefasst?“' : 'Nenn den Punkt, der offen geblieben ist.'}</p></div>` : ''}<div class="chat" id="ch" tabindex="0" role="log" aria-label="Gespräch"></div><div class="ein"><label for="fr">Deine Frage</label><textarea id="fr" rows="2"></textarea><div class="reihe" style="margin-top:10px"><button class="b" id="se">Fragen</button><button class="b o" id="vor" hidden aria-pressed="false">Antworten vorlesen</button><button class="b o" id="en">${zwei ? 'Antworten vergleichen' : 'Beenden und auswerten'}</button></div><p class="klein mut" id="mo" role="status" style="margin-top:10px">${A.ki ? 'Eine KI spielt die Rolle. Schreib nichts Privates über dich oder andere.' : ''}</p></div></section><aside class="k pad st"><h2>Deine Fragen</h2>${hier().tr.plan.some((p) => p.trim()) ? hier().tr.plan.map((p, i) => (p.trim() ? `<button class="b o" data-p="${i}" style="text-transform:none;font-size:15px;text-align:left;justify-content:flex-start;width:100%;line-height:1.35">${h(p)}</button>` : '')).join('') : '<p class="mut">Du hast keine vorbereitet.</p>'}<h3>Akte</h3><ul class="akte">${r.akte.map((a) => `<li>${a}</li>`).join('')}</ul><p class="klein"><b>Ziel:</b> ${r.ziel}</p><button class="b o" id="ab">${zwei ? 'Zurück zum ersten Gespräch' : inSchicht() ? 'Neu beginnen' : 'Abbrechen'}</button></aside></div>`;
    const t = $('#fr');
    t.value = hier().tr.entwurf || '';
    t.oninput = () => {
      hier().tr.entwurf = t.value;
      save();
    };
    t.onkeydown = (e) => {
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        frage();
      }
    };
    $('#se').onclick = frage;
    $('#ab').onclick = !zwei
      ? neu
      : () => {
          lauf++;
          still();
          Object.assign(T0, { chat: T0.versuche[0], versuche: null, entwurf: '' });
          save();
          zeig();
        };
    $('#en').onclick = () => {
      lauf++;
      still();
      if (zwei) Object.assign(T0, { versuche: [T0.versuche[0], T0.chat], st: 'vergleich' });
      else T0.st = 'aus';
      save();
      zeig();
    };
    $$('[data-p]').forEach(
      (b) =>
        (b.onclick = () => {
          t.value = hier().tr.plan[b.dataset.p];
          t.oninput();
          t.focus();
        }),
    );
    $('#vor').hidden = !stimme;
    $('#vor').setAttribute('aria-pressed', laut);
    $('#vor').onclick = () => {
      laut = !laut;
      $('#vor').setAttribute('aria-pressed', laut);
      $('#vor').textContent = laut ? 'Vorlesen ausschalten' : 'Antworten vorlesen';
      if (!laut) still();
    };
    mal();
  }
  function mal(tmp, neu) {
    const c = $('#ch');
    if (!c) return;
    c.innerHTML =
      [...hier().tr.chat, ...(neu ? [neu] : [])]
        .map((x, i) =>
          x.v === 'ich'
            ? `<div class="m ich">${h(x.x)}</div><p class="pr" style="margin-bottom:0"><b>${h(x.p)}</b> ${h(ARTEN[x.p] || '')}</p>${tmp == null && !zweiter(hier().tr) ? NACH(i) : ''}`
            : `<div class="m">${h(x.x)}</div>`,
        )
        .join('') + (tmp != null ? `<div class="m" id="tmp">${h(tmp)}</div>` : '');
    c.scrollTop = c.scrollHeight;
    nachKnopf();
    const n = nFragen(),
      T = hier().tr;
    $('#zae').textContent = `${n} von ${MAXFRAGEN} Fragen`;
    $('#en').disabled = tmp != null || n < (zweiter(T) ? nFragen(T.versuche[0].slice(0, T.ab)) + 1 : 1);
    const zu = n >= MAXFRAGEN;
    $('#se').disabled = zu || tmp != null;
    $('#fr').disabled = zu;
    if (zu && tmp == null) $('#mo').textContent = zweiter(T) ? 'Die Zeit ist um. Vergleiche jetzt beide Antworten.' : 'Die Zeit ist um. Lass dein Gespräch jetzt auswerten.';
  }
  async function frage() {
    const t = $('#fr'),
      q = t.value.trim(),
      r = rolle(),
      H = hier(),
      T = H.tr;
    if (!q || $('#se').disabled) return;
    const L = ++lauf,
      neu = { v: 'ich', x: q, p: pruefe(q)[0] };
    // Frage und Antwort kommen gemeinsam ins Gespräch. Bis dahin bleibt die Frage ein Entwurf, auch wenn die Seite zugeht.
    T.entwurf = q;
    t.value = '';
    mal('…', neu);
    t.focus();
    try {
      const a = await D.frage({ rolle: r.id, chat: [...T.chat, neu], ...(H === S ? {} : { auftrag: AUFTRAG.id }) });
      if (L !== lauf || H.tr !== T) return;
      T.chat.push(neu, { v: 'sie', x: a.antwort });
      if (T.entwurf === q) T.entwurf = '';
      save();
      if (!$('#ch') || hier() !== H) return;
      if ($('#fr').value.trim() === q) $('#fr').value = '';
      mal();
      if (a.quelle === 'text' && nFragen() < MAXFRAGEN)
        $('#mo').textContent = A.ki
          ? 'Die KI ist gerade nicht erreichbar oder dein Tageslimit ist erreicht. Diese Antwort kommt aus einem festen Text.'
          : 'Übungsmodus ohne KI: Die Antworten kommen aus einem festen Text.';
      if (laut) sprich(a.antwort);
    } catch (f) {
      if (L !== lauf || hier() !== H || H.tr !== T || !$('#ch')) return;
      if (!$('#fr').value.trim()) $('#fr').value = T.entwurf = q;
      save();
      mal();
      $('#mo').textContent = f.message;
    }
  }
  async function auswertung() {
    const H = hier(),
      T = H.tr,
      r = rolle(),
      ort = location.hash;
    if (!T.aus) {
      const L = ++lauf;
      M.innerHTML =
        '<div class="k pad"><h1 tabindex="-1">Dein Gespräch wird ausgewertet</h1><p role="status" style="margin-top:10px">Das dauert einen Moment.</p></div>';
      let a;
      try {
        a = await D.auswertung({ rolle: r.id, chat: T.chat });
      } catch (f) {
        if (L === lauf && H.tr === T && location.hash === ort) {
          M.innerHTML = `<div class="k pad st"><h1 tabindex="-1">Das hat nicht geklappt</h1><p>${h(f.message)}</p><div class="reihe"><button class="b" id="nochmal">Noch einmal auswerten</button><button class="b o" id="weg">Neues Gespräch</button></div></div>`;
          $('#nochmal').onclick = () => zeig();
          $('#weg').onclick = neu;
        }
        return;
      }
      if (L !== lauf || H.tr !== T) return;
      T.aus = a;
      S.ok.t = 1;
      save();
      if (location.hash !== ort) return;
    }
    const a = T.aus;
    M.innerHTML = `<div class="tg"><section class="k pad"><p class="kick">Auswertung · ${r.name}</p><h1 tabindex="-1">So lief dein Gespräch</h1><p style="margin-top:12px;font-size:17px">${h(a.fazit)}</p>${a.kriterien
      .map((k) => {
        const p = Math.max(1, Math.min(5, Number(k.punkte) || 1));
        return `<div class="pkt"><b>${h(k.name)}</b><div class="bar"><i style="width:${p * 20}%"></i></div><span>${p}/5</span></div><p class="klein mut">${h(k.warum)}</p>`;
      })
      .join('')}
 ${a.einfach ? '<p class="klein mut" style="margin-top:18px">Diese Auswertung zählt nur Fragen und Treffer. Mit KI bewertet der Trainer auch Nachhaken, Fakten und Respekt.</p>' : ''}${titelKarte(T)}<div class="reihe" style="margin-top:24px"><button class="b o" id="noch">Noch einmal mit ${r.name.split(' ')[0]}</button>${H === S ? '<button class="b o" id="and">Andere Person</button><a class="b o" href="#schreiben" id="text">Text daraus schreiben</a>' : ''}<button class="b o" id="kop">Protokoll kopieren</button></div></section>
 <aside class="st"><div class="k pad"><h3>Dein Gespräch</h3><p>Du bist nicht zufrieden mit einer Antwort? Spring vor deine Frage zurück und stell sie anders.</p>${verlauf(T.chat, 0, r, true)}</div>${a.beste?.frage ? `<div class="k pad"><h3>Deine beste Frage</h3><p class="orig">${h(a.beste.frage)}</p><p>${h(a.beste.warum)}</p></div>` : ''}${a.schwach?.frage ? `<div class="k pad"><h3>Das geht besser</h3><p class="orig">${h(a.schwach.frage)}</p><p>${h(a.schwach.warum)}</p>${a.schwach.besser ? `<p style="margin-top:10px"><b>Besser:</b> ${h(a.schwach.besser)}</p>` : ''}</div>` : ''}<details class="k" style="padding:12px 28px"><summary>Was ${r.name} zurückhielt</summary><p style="padding-bottom:14px">${h(a.geheim)}</p></details></aside></div>`;
    nachKnopf();
    titelBinden(T, T.chat, () => {
      if (H !== S) return (location.hash = '#schicht-schreiben');
      $('#th').textContent = 'Dein Titel ist gespeichert. Jede Angabe, die der Trainer erkennt, hat einen Beleg.';
    });
    if ($('#text'))
      $('#text').onclick = () => {
        S.sch.id = 'interview';
        save();
      };
    $('#noch').onclick = () => {
      hier().tr = { ...leer(T.id), plan: T.plan };
      save();
      zeig();
    };
    if ($('#and')) $('#and').onclick = neu;
    $('#kop').onclick = async (e) => {
      const b = e.currentTarget;
      try {
        await navigator.clipboard.writeText(T.chat.map((c) => (c.v === 'ich' ? 'Frage: ' : r.name + ': ') + c.x).join('\n\n'));
        b.textContent = 'Kopiert';
      } catch {
        b.textContent = 'Kopieren nicht möglich';
      }
    };
  }

  /* Nachfragen: zwei Antworten vergleichen, Titel mit Belegen */
  const verlauf = (chat, ab, r, nach) =>
    `<ol class="verlauf">${chat
      .map((c, i) =>
        i < ab || (nach && !i) ? '' : `<li><b>${c.v === 'ich' ? 'Du' : r.name.split(' ').at(-1)}</b> ${h(c.x)}${nach && c.v === 'ich' ? NACH(i) : ''}</li>`,
      )
      .join('')}</ol>`;
  const belege = (chat) => {
    const r = rolle();
    return [
      ...chat.filter((c) => c.v === 'sie').map((c) => c.x),
      ...r.akte,
      r.lage,
      ...(inSchicht() ? AUFGABEN.find((a) => a.id === AUFTRAG.aufgabe).notizen : []),
    ].join('\n');
  };
  const titelKarte = (T, neu) =>
    `<div class="feld" style="margin-top:24px"><h2>${neu ? 'Bleibt es bei deinem Titel?' : 'Wie lautet dein Titel?'}</h2><label for="tt">${neu ? 'Ändere oder bestätige ihn' : 'Verwende nur, was du belegen kannst'}</label><input type="text" id="tt" maxlength="200" value="${h(T.titel)}"><p class="klein" id="th" role="status"></p><button class="b" id="tb">${inSchicht() ? 'Titel bestätigen und schreiben' : 'Titel bestätigen'}</button></div>`;
  function titelBinden(T, chat, weiter, anderes = () => null) {
    $('#tt').oninput = (e) => {
      T.titel = e.target.value;
      T.titelok = false;
      save();
      $('#th').textContent = '';
    };
    $('#tb').onclick = () => {
      const x = (T.titel || '').trim(),
        c = typeof chat === 'function' ? chat() : chat,
        bes = T.id === 'brandner',
        f = titelOhneBeleg(x, belege(c), bes),
        a = anderes();
      if (x.split(/\s+/).length < 3) return ($('#th').textContent = 'Schreib einen Titel mit mindestens drei Wörtern.');
      if (f)
        return ($('#th').textContent =
          f + (a && !titelOhneBeleg(x, belege(a), bes) ? ' Der Beleg kommt nur im anderen Gespräch vor. Wähl dieses Gespräch oder ändere den Titel.' : ''));
      T.titelok = true;
      save();
      weiter();
    };
  }
  function vergleich() {
    const H = hier(),
      T = H.tr,
      r = rolle();
    M.innerHTML = `<div class="kopf"><h1 class="l" tabindex="-1">Was hat die zweite Frage gebracht?</h1><p>Beide Gespräche sind bis zu dieser Stelle gleich. Ab hier hast du anders gefragt.</p></div>
 <div class="paar">${T.versuche.map((c, i) => `<section class="k pad"><p class="kick">${i ? 'Zweiter Versuch' : 'Erster Versuch'}</p>${verlauf(c, T.ab, r)}<label class="waehle"><input type="radio" name="vw" value="${i}" ${T.wahl === i ? 'checked' : ''}> Mit diesem Gespräch weiterarbeiten</label></section>`).join('')}</div>
 <section class="k pad" style="margin-top:24px"><label for="nw">Was weißt du jetzt, das vorher offen war?</label><textarea id="nw" rows="3"></textarea>${titelKarte(T, true)}<div class="reihe" style="margin-top:16px"><button class="b o" id="nv">Andere Nachfrage probieren</button></div></section>`;
    $('#nw').value = T.neu || '';
    $('#nw').oninput = (e) => {
      T.neu = e.target.value;
      save();
    };
    $$('[name=vw]').forEach(
      (b) =>
        (b.onchange = () => {
          T.wahl = +b.value;
          $('#th').textContent = '';
          save();
        }),
    );
    $('#nv').onclick = () => {
      Object.assign(T, { versuche: [T.versuche[0]], chat: T.versuche[0].slice(0, T.ab), st: 'gespraech', entwurf: '' });
      save();
      zeig();
    };
    titelBinden(
      T,
      () => T.versuche[T.wahl],
      () => {
        if ((T.neu || '').trim().split(/\s+/).length < 3) {
          $('#th').textContent = 'Beantworte zuerst die Frage über dem Titel: Was weißt du jetzt, das vorher offen war?';
          return $('#nw').focus();
        }
        // Das andere Gespräch bleibt in versuche erhalten, gearbeitet wird nur mit dem gewählten.
        Object.assign(T, { chat: T.versuche[T.wahl], st: 'aus', aus: null });
        save();
        if (H !== S) location.hash = '#schicht-schreiben';
        else zeig();
      },
      () => T.versuche[1 - T.wahl],
    );
  }

  /* So funktioniert ein Interview */
  const vid = (i) => `${film(i, 'border-radius:8px')}<p class="klein mut" style="margin-top:8px">Video: ${h(VIDEOS[i][0])}</p>`;
  let uhr = 0;
  function anleitung() {
    const teil = (t, x, l, r) =>
      `<section class="schritt"><div><h2>${t}</h2><p style="margin-top:8px">${x}</p><ul>${l.map((y) => `<li>${y}</li>`).join('')}</ul></div><div>${r}</div></section>`;
    M.innerHTML = `<div class="kopf"><h1 class="l" tabindex="-1">So funktioniert ein Interview</h1><p>Ein gutes Interview entsteht zur Hälfte, bevor du die erste Frage stellst.</p></div>
 ${teil('Vorher: Wissen sammeln', 'Je mehr du weißt, desto weniger lässt du dir erzählen.', ['Lies nach, was dein Gegenüber schon gesagt hat.', 'Notiere drei Fakten, die du belegen kannst.', 'Sag beim Anfragen, wer du bist, worum es geht und wo der Text erscheint.'], vid(5))}
 ${teil('Fragen bauen', 'Schreib dir wenige Fragen auf, dafür gute.', ['Beginne mit Wie, Was oder Warum.', 'Überrasch dein Gegenüber mit einer Frage, die sonst niemand stellt.', 'Heb dir die heikelste Frage für die Mitte auf.'], vid(2))}
 ${teil('Im Gespräch: zuhören und nachhaken', 'Spiel beide Szenen ab. Derselbe Skispringer, zwei völlig verschiedene Interviews.', ['Stell immer nur eine Frage auf einmal.', 'Hak bei dem nach, was du gerade gehört hast.', 'Halte Pausen aus. Oft kommt danach das Beste.'], '<div class="k"><div class="reihe" style="padding:16px 22px;border-bottom:1px solid var(--line)"><button class="b o" data-s="nein">So wird es zäh</button><button class="b" data-s="ja">So wird es gut</button></div><div class="szene" id="sz" aria-live="polite"><p class="mut" style="margin:auto">Wähle eine Szene.</p></div></div>')}
 ${teil('Danach: Zitate freigeben, Text bauen', 'Jetzt wird aus dem Gespräch ein Beitrag.', ['Zitiere möglichst im Wortlaut.', 'Lege die Zitate zur Freigabe vor, nicht aber den ganzen Beitrag. So steht es in Regel 3 von campus a.', 'Beginne mit der stärksten Aussage und nicht mit der ersten Frage.'], vid(1))}
 <div class="tr" style="display:flex;flex-wrap:wrap;gap:16px;align-items:center;justify-content:space-between"><h2>Jetzt du</h2><a class="b" href="#trainer" id="jetzt" style="margin:0">Zum Interview-Trainer</a></div>`;
    $('#jetzt').onclick = () => {
      S.ok.i = 1;
      save();
    };
    $$('[data-s]').forEach(
      (b) =>
        (b.onclick = () => {
          const z = SZENEN[b.dataset.s],
            c = $('#sz'),
            me = ++uhr,
            ruhig = matchMedia('(prefers-reduced-motion: reduce)').matches;
          c.innerHTML = '';
          let i = 0;
          const n = () => {
            if (me !== uhr || !c.isConnected || i >= z.length) return;
            const [v, x, k] = z[i++];
            c.insertAdjacentHTML(
              'beforeend',
              `<div class="m ${v === 'ich' ? 'ich' : ''}">${h(x)}</div>${k ? `<p class="pr" style="margin:0"><b>${h(k)}</b></p>` : ''}`,
            );
            if (ruhig) n();
            else setTimeout(n, v === 'ich' ? 1300 : 1700);
          };
          n();
        }),
    );
  }

  /* Schreibtrainer */
  function schreiben() {
    const T = S.sch,
      SI = inSchicht(),
      frei = AUFGABEN.filter((x) => x.id !== AUFTRAG.aufgabe),
      a = SI ? AUFGABEN.find((x) => x.id === AUFTRAG.aufgabe) : frei.find((x) => x.id === T.id) || frei[0],
      tr = hier().tr,
      r = tr && rolle(),
      pro = r && tr.chat.some((c) => c.v === 'ich') ? tr.chat.map((c) => (c.v === 'ich' ? 'Frage: ' : r.name + ': ') + c.x) : [],
      akte = a.akte ?? pro;
    const text = (oben, unten) =>
      `<section class="k pad"><h2>${a.titel}</h2><p style="margin:6px 0 16px">${a.text}</p>${oben}<label for="sx">Dein Text</label><textarea id="sx" rows="${SI ? 12 : 9}" maxlength="6000"></textarea><div class="reihe" style="margin-top:12px"><button class="b ${SI ? 'o' : ''}" id="sp">Text prüfen</button><button class="b o" id="sk" ${A.ki ? '' : 'hidden'}>Rückmeldung der KI</button><span class="klein mut" id="sw"></span></div><div id="sm" role="status" class="klein mut" style="margin-top:10px"></div><div id="se"></div>${unten}</section>`;
    const hilft = `<div class="k pad"><h3 style="margin-bottom:6px">Hilft bei dieser Aufgabe</h3>${a.v.map((i) => `<a class="li" href="#lektion-${i}"><img src="${bild(i)}" alt=""><b>${h(VIDEOS[i][0])}</b></a>`).join('')}</div>`;
    if (SI) {
      if (['eingereicht', 'freigegeben'].includes(A.abgabe?.zustand)) return abgabe();
      const v = A.abgabe?.fassungen.at(-1);
      M.innerHTML = `${zurSchicht('Meldung schreiben')}<div class="tg schreibtisch">${text(
        `${v?.kommentare.length ? `<div class="rueck" style="margin:0 0 16px"><h3>Die Redaktion fragt nach</h3>${kommentare(v)}<a href="#schicht-abgabe">Versionen vergleichen</a></div>` : ''}<label for="st">Titel</label><input type="text" id="st" maxlength="200" style="margin-bottom:14px">`,
        `<div id="sa"></div>`,
      )}<aside class="st"><details class="k pad quelle" open><summary>Notizen aus dem Faktencheck</summary><ul class="akte">${a.notizen.map((x) => `<li>${h(x)}</li>`).join('')}</ul></details><details class="k pad quelle" open><summary>Protokoll: ${r.name}</summary>${pro.length ? pro.map((x) => `<p style="margin-top:10px">${h(x)}</p>`).join('') : '<p style="margin:6px 0 14px">Du hast noch kein Gespräch geführt.</p><a class="b" href="#schicht-interview">Zum Interview</a>'}</details>${hilft}</aside></div>`;
      const st = $('#st');
      st.value = S.schicht.titel || tr.titel || '';
      st.oninput = () => {
        S.schicht.titel = st.value;
        save();
      };
      einreichen($('#sa'), () => ({ titel: st.value.trim(), text: $('#sx').value.trim() }), pro.length);
    } else
M.innerHTML = `<div class="kopf"><h1 class="l" tabindex="-1">Schreibtrainer</h1><p>Schreib selbst. Der Trainer markiert Stellen, zu denen es einen Tipp von Ambra gibt, und zeigt dir das passende Video.</p></div><div class="tabs" role="group" aria-label="Aufgabe" style="margin:0 0 20px">${frei.map((x) => `<button data-a="${x.id}" aria-pressed="${x === a}">${x.titel}</button>`).join('')}</div>
 <div class="tg">${text('', '')}
 <aside class="st"><div class="k pad"><h3>${a.id === 'interview' ? 'Dein Protokoll' : 'Akte'}</h3>${akte.length ? (a.akte ? `<ul class="akte">${akte.map((x) => `<li>${h(x)}</li>`).join('')}</ul>` : akte.map((x) => `<p style="margin-top:10px">${h(x)}</p>`).join('')) : a.akte ? '<p>Hier zählen deine eigenen Recherchen.</p>' : '<p style="margin:6px 0 14px">Noch kein Interview geführt.</p><a class="b" href="#trainer">Zum Interview-Trainer</a>'}</div>${hilft}</aside></div>`;
    const t = $('#sx'),
      zahl = () => {
        const n = t.value.trim() ? t.value.trim().split(/\s+/).length : 0;
        $('#sw').textContent = `${n} Wörter · Ziel: ${a.lang}`;
        return n;
      };
    t.value = T.x[a.id] || '';
    zahl();
    t.oninput = () => {
      T.x[a.id] = t.value;
      save();
      zahl();
    };
    $$('[data-a]').forEach(
      (b) =>
        (b.onclick = () => {
          T.id = b.dataset.a;
          save();
          lauf++;
          schreiben();
          $(`[data-a=${T.id}]`).focus();
        }),
    );
    const da = () => {
      if (zahl() < 8) {
        $('#sm').textContent = 'Schreib zuerst ein paar Sätze.';
        return false;
      }
      $('#sm').textContent = '';
      if (zahl() >= 20) {
        S.ok.s = 1;
        save();
      }
      return true;
    };
    $('#sp').onclick = () => {
      if (!da()) return;
      lauf++;
      const x = t.value,
        f = pruefeText(x);
      let o = '',
        p = 0;
      for (const y of f) {
        if (y.a < p || y.lang) continue;
        o += h(x.slice(p, y.a)) + `<mark>${h(x.slice(y.a, y.b))}</mark>`;
        p = y.b;
      }
      o += h(x.slice(p));
      const g = [];
      for (const y of f) {
        const e = g.find((z) => z.v === y.v && !y.lang);
        if (e) e.n++;
        else g.push({ ...y, n: 1 });
      }
      $('#se').innerHTML =
        `<div class="rueck"><h3>${f.length ? `${f.length} ${f.length === 1 ? 'Stelle' : 'Stellen'} zum Anschauen` : 'Keine der Regeln schlägt an'}</h3><p>${f.length ? 'Du entscheidest. Nicht jeder Hinweis ist ein Fehler, und Zitate prüft der Trainer nicht.' : 'Lies den Text jetzt noch einmal laut vor.'}</p></div>${f.length ? `<div class="ansicht">${o}</div>${g.map((y) => `<div class="fund"><a href="#lektion-${y.v}" aria-label="Lektion: ${h(VIDEOS[y.v][0])}"><img src="${bild(y.v)}" alt=""></a><div><b>${/^[!;:]$/.test(y.s) ? 'Zeichen ' + y.s : h(y.s)}${y.n > 1 ? ` (${y.n}-mal)` : ''}</b><p>${h(y.t)}</p><a class="klein" href="#lektion-${y.v}">${h(VIDEOS[y.v][0])}</a></div></div>`).join('')}` : ''}`;
    };
    $('#sk').onclick = async () => {
      if (!da()) return;
      const me = ++lauf,
        b = $('#sk');
      b.disabled = true;
      $('#sm').textContent = 'Die KI liest deinen Text. Das dauert einen Moment.';
      let e = null,
        c = '';
      try {
        e = await D.schreiben({ aufgabe: a.id, text: SI ? $('#st').value + '\n\n' + t.value : t.value, protokoll: a.akte ? [] : akte });
      } catch (x) {
        c = x.message;
      }
      if (me !== lauf || !b.isConnected) {
        b.disabled = false;
        return;
      }
      b.disabled = false;
      if (!e || !Array.isArray(e.hinweise)) {
        $('#sm').textContent = (c || 'Die KI ist gerade nicht erreichbar.') + ' „Text prüfen“ funktioniert trotzdem.';
        return;
      }
      $('#sm').textContent = '';
      $('#se').innerHTML = `<div class="rueck"><h3>Das gelingt dir</h3><p>${h(e.lob)}</p></div>${e.hinweise
        .slice(0, 3)
        .map((y) => `<div style="padding:14px 0;border-bottom:1px solid var(--line)"><b>„${h(y.stelle)}“</b><p>${h(y.hinweis)}</p></div>`)
        .join(
          '',
        )}${e.frage ? `<p style="margin-top:14px"><b>Das will ich noch wissen:</b> ${h(e.frage)}</p>` : ''}<p class="klein mut" style="margin-top:14px">Die KI gibt Hinweise und schreibt nicht für dich.</p>`;
    };
  }

  /* Fünf Minuten am Redigiertisch */
  function redigieren(id) {
    const u = REDIGIEREN[id];
    if (!u) return kurse();
    const k = kursVon(id),
      p = k.teile.indexOf(id),
      nx = k.teile[p + 1];
    M.innerHTML = `<p style="margin-bottom:16px"><a href="#kurs-${k.id}">${h(k.titel)}</a> <span class="mut">· Satz ${p + 1} von ${k.teile.length}</span></p><div class="zwei"><article class="k pad"><p class="kick">Ausgangssatz</p><h1 tabindex="-1" class="vh">${h(u.t)}</h1><p class="orig">${h(u.a)}</p><div class="post"><p class="klein mut">Quelle</p><h3>${h(u.q[0])}</h3><p>${h(u.q[1])}</p></div></article>
 <section class="k pad"><h2>${h(u.t)}</h2><p style="margin:6px 0 14px">${h(u.f)}</p><label for="ta">Deine Fassung</label><textarea id="ta" rows="4" maxlength="1000"></textarea><button class="b" id="pr" style="margin-top:14px">Mit möglicher Lösung vergleichen</button><div id="r" aria-live="polite"></div></section></div>`;
    const t = $('#ta'),
      R = $('#r');
    t.value = S.txt[id] || '';
    t.oninput = () => {
      S.txt[id] = t.value;
      save();
    };
    const glatt = (x) => x.toLowerCase().replace(/[^a-zäöüß0-9]+/g, ' ').trim();
    $('#pr').onclick = () => {
      const x = t.value.trim();
      if (x.split(/\s+/).length < 4 || glatt(x) === glatt(u.a)) {
        R.innerHTML = '<div class="rueck"><p>Schreib zuerst deine eigene Fassung. Danach siehst du eine mögliche Lösung.</p></div>';
        return;
      }
      S.ok[id] = 1;
      save();
      R.innerHTML = `<div class="paar eng"><div><h3>Deine Fassung</h3><p class="orig">${h(x)}</p></div><div><h3>Eine mögliche Lösung</h3><p class="orig">${h(u.l)}</p></div></div><div class="rueck"><h3>Warum</h3><p>${h(u.w)}</p><p style="margin-top:8px">Deine Fassung darf anders klingen. Vergleiche, ob sie dasselbe leistet, und ändere sie, wenn du magst.</p></div><div class="reihe" style="margin-top:18px"><a class="b" href="${nx ? ziel(nx) : '#kurs-' + k.id}">${nx ? 'Nächster Satz' : 'Kurs abschließen'}</a></div>`;
    };
  }

  /* Redaktionsschicht: Fakten prüfen, fragen, schreiben, überarbeiten. Der Auftrag steht in website/daten/auftrag.php. */
  const zurSchicht = (wo) => `<p style="margin-bottom:16px"><a href="#schicht">Redaktionsschicht</a> <span class="mut">· ${wo}</span></p>`;
  function beginne() {
    S.schicht = { id: AUFTRAG.id, ort: '', tr: leer(AUFTRAG.rolle), titel: '', b: {} };
    save();
  }
  function stationen() {
    const f = KURSE[0].teile,
      z = A.abgabe?.zustand,
      T = S.schicht?.tr,
      offen = f.find((t) => !S.ok[t]);
    return [
      ['Fakten prüfen', 'Trenne Behauptungen von Meinungen und finde die Kosten.', '#fall-' + (offen ?? 'f5'), !offen],
      ['Bürgermeisterin befragen', 'Finde heraus, wann die Entscheidung fiel.', '#schicht-interview', !!T?.titelok && T.st === 'aus'],
      ['Meldung schreiben', 'Titel und 80 bis 120 Wörter, mit Notizen und Protokoll daneben.', '#schicht-schreiben', !!z && z !== 'ueberarbeitung'],
      ['Mit der Redaktion überarbeiten', z ? `Stand: ${ZUSTAND[z]}` : 'Du bekommst Kommentare und vergleichst deine Versionen.', '#schicht-abgabe', z === 'freigegeben'],
    ];
  }
  const weiterOrt = () => {
    const st = stationen(),
      z = A.abgabe?.zustand;
    if (z) return '#schicht-abgabe';
    return S.schicht?.ort || (st.find((x) => !x[3]) || st[0])[2];
  };
  const schichtKnopf = () =>
    A.anmelden
      ? `<a class="b" href="${h(A.anmelden)}">Anmelden und beginnen</a>`
      : `<a class="b" href="${weiterOrt()}" data-schicht>${S.schicht ? 'Weitermachen' : 'Schicht beginnen'}</a>`;
  const schichtKarte = () =>
    `<article class="k"><a class="bild" href="#schicht" aria-label="Redaktionsschicht öffnen"><img src="${A.basis}img/fall.svg" alt=""></a><div class="pad st"><div><p class="kick">Deine erste Redaktionsschicht</p><h1 tabindex="-1">${h(AUFTRAG.titel)}</h1></div><p>${h(AUFTRAG.text)}</p><div class="reihe">${schichtKnopf()}<a href="#schicht">Alle Stationen</a></div></div></article>`;
  M.addEventListener('click', (e) => {
    if (e.target.closest('[data-schicht]') && !S.schicht) beginne();
  });
  function schicht(r) {
    const teil = r.slice(8);
    if (teil && S.schicht && !A.anmelden) {
      if (teil === 'interview') {
        trainer();
        return M.insertAdjacentHTML('afterbegin', zurSchicht('Interview'));
      }
      if (teil === 'schreiben') return schreiben();
      if (teil === 'abgabe') return abgabe();
    }
    const n = weiterOrt(),
      st = stationen();
    M.innerHTML = `<div class="tg"><section class="k pad"><p class="kick">Redaktionsschicht</p><h1 tabindex="-1">${h(AUFTRAG.titel)}</h1><p style="margin:10px 0 18px;font-size:17px">${h(AUFTRAG.text)}</p>${schichtKnopf()}${A.anmelden ? '<p class="klein mut" style="margin-top:10px">Mit einem Konto bleibt dein Stand gespeichert und die Redaktion kann dir antworten.</p>' : ''}<ol class="stationen">${st
      .map(([t, x, z, da], i) => {
        const jetzt = z === n && !!S.schicht && !da,
          innen = `<span class="hk ${da ? 'x' : ''}">${da ? HAK : i + 1}<span class="vh">${da ? ' erledigt' : ''}</span></span><span><b>${t}</b><span class="klein mut">${h(x)}</span></span>`;
        return `<li ${jetzt ? 'aria-current="step"' : ''}>${S.schicht && !A.anmelden ? `<a href="${z}">${innen}</a>` : `<div>${innen}</div>`}</li>`;
      })
      .join('')}</ol></section><aside class="k pad st"><h2>So läuft es</h2><p>Du arbeitest wie in einer Redaktion: prüfen, fragen, schreiben, überarbeiten. Du kannst jederzeit aufhören und später an derselben Stelle weitermachen.</p><p class="klein mut">Ort, Personen und Unterlagen sind erfunden.</p></aside></div>`;
  }

  /* Abgabe an die Redaktion und Vergleich der Versionen */
  function einreichen(ort, inhalt, gespraech) {
    const B = (S.schicht.b = {
      betrag: S.fall.b,
      betrag_q: S.fall.q,
      zeit: '',
      zeit_q: '',
      umfrage: '',
      ...S.schicht.b,
    });
    const l = Object.entries(AUFTRAG.fundstellen).map(([k, v]) => [k, v[0]]);
    ort.innerHTML = `<div class="feld" style="margin-top:28px"><h2>Woher weißt du das?</h2><p class="klein mut">Trag ein, was in deiner Meldung steht. Was nicht vorkommt, lässt du leer.</p>
 <div class="paar eng"><div><label for="b1">Betrag</label><input type="text" id="b1" data-b="betrag" maxlength="80"></div><div><label for="b2">Fundstelle zum Betrag</label><select id="b2" data-b="betrag_q">${stellen(l, B.betrag_q)}</select></div>
 <div><label for="b3">Wann fiel der Beschluss?</label><input type="text" id="b3" data-b="zeit" maxlength="80"></div><div><label for="b4">Fundstelle zum Zeitpunkt</label><select id="b4" data-b="zeit_q">${stellen(l, B.zeit_q)}</select></div></div>
 <label for="b5">Wer hat bei der Umfrage mitgestimmt?</label><select id="b5" data-b="umfrage"><option value="">Kommt in meiner Meldung nicht vor</option>${Object.entries(AUFTRAG.umfrage).map(([k, v]) => `<option value="${k}" ${B.umfrage === k ? 'selected' : ''}>${h(v)}</option>`).join('')}</select>
 <p class="klein" id="ah" role="alert"></p><button class="b" id="ab">${A.abgabe ? `Version ${A.abgabe.fassungen.length + 1} an die Redaktion schicken` : 'An die Redaktion schicken'}</button><p class="klein mut" style="margin-top:8px">Diese Version bleibt danach unverändert. Die Redaktion sieht deinen Namen, den Text und diese Angaben.</p></div>`;
    $$('[data-b]', ort).forEach((x) => {
      x.value = B[x.dataset.b];
      x.oninput = () => {
        B[x.dataset.b] = x.value;
        save();
      };
    });
    const sag = (t) => ($('#ah').textContent = t);
    $('#ab').onclick = async (e) => {
      const { titel, text } = inhalt(),
        n = text ? text.split(/\s+/).length : 0,
        b = e.currentTarget;
      if (!gespraech) return sag('Führ zuerst das Interview mit der Bürgermeisterin.');
      if (!titel) return sag('Deine Meldung braucht einen Titel.');
      if (n < 80 || n > 120) return sag(`Deine Meldung hat ${n} Wörter. Die Redaktion braucht 80 bis 120.`);
      if (B.betrag.trim() && betragHinweis(B.betrag, B.betrag_q)) return sag(betragHinweis(B.betrag, B.betrag_q));
      if ((B.betrag.trim() && !B.betrag_q) || (B.zeit.trim() && !B.zeit_q)) return sag('Wähl zu jeder Angabe die Fundstelle.');
      const v = A.abgabe?.fassungen.at(-1);
      if (v && v.titel === titel && v.text === text) return sag('Diese Version hat die Redaktion schon. Ändere zuerst etwas.');
      b.disabled = true;
      sag('Deine Meldung wird verschickt.');
      try {
        A.abgabe = await D.abgeben({ auftrag: AUFTRAG.id, titel, text, belege: { ...B } });
        location.hash = '#schicht-abgabe';
      } catch (f) {
        if (!b.isConnected) return;
        b.disabled = false;
        sag(f.message);
      }
    };
  }
  const ganz = (s) => s.replace(/\s+/g, ' ').trim(),
    // Ein Punkt nach einer Zahl wie in „9. Dezember“ beendet keinen Satz.
    saetze = (s) => s.match(/[^\n]*?[^\d\n][.!?]+[“"«]?(?=\s|$)|[^\n]+/g) || [];
  // Markiert die Zitate der Kommentare mit ihrer Nummer und hebt Sätze hervor, die in der Version davor nicht vorkamen.
  function markiert(text, liste, davor) {
    const an = [];
    liste.forEach((k, i) => {
      const w = k.zitat.trim().split(/\s+/).map((x) => x.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')),
        m = text.match(new RegExp(w.join('\\s+')));
      if (k.zitat.trim() && m) an.push([m.index, m.index + m[0].length, i + 1]);
    });
    const neu = [];
    if (davor != null) {
      const alt = new Set(saetze(davor).map(ganz));
      let p = 0;
      for (const x of saetze(text)) {
        const a = text.indexOf(x, p);
        p = a + x.length;
        if (ganz(x) && !alt.has(ganz(x))) neu.push([a + x.length - x.trimStart().length, p]);
      }
    }
    const ecken = [...new Set([0, text.length, ...an.flatMap((x) => [x[0], x[1]]), ...neu.flat()])].sort((a, b) => a - b);
    return ecken
      .slice(0, -1)
      .map((a, i) => {
        const b = ecken[i + 1];
        let o = h(text.slice(a, b));
        if (an.some((x) => x[0] <= a && x[1] >= b)) o = `<mark>${o}${an.filter((x) => x[1] === b).map((x) => `<sup>${x[2]}</sup>`).join('')}</mark>`;
        return neu.some((x) => x[0] <= a && x[1] >= b) ? `<ins>${o}</ins>` : o;
      })
      .join('');
  }
  const kommentare = (f) => `<ol class="kommentare">${f.kommentare.map((k) => `<li><q>${h(k.zitat)}</q><br>${h(k.text)}</li>`).join('')}</ol>`;
  function abgabe() {
    const a = A.abgabe;
    if (!a) return (location.hash = '#schicht-schreiben');
    const karte = (f, i) => {
      const d = a.fassungen[i - 1];
      return `<section class="k pad st"><p class="kick">Version ${f.nummer} · ${h(f.erstellt)}</p><div class="fassung st"><h2>${markiert(f.titel, f.kommentare, d?.titel)}</h2><p class="wortlaut">${markiert(f.text, f.kommentare, d?.text)}</p></div>${f.kommentare.length ? `<h3>Kommentare zu Version ${f.nummer}</h3>${kommentare(f)}` : ''}</section>`;
    };
    const k = a.fassungen.map(karte),
      demo = A.modus === 'demo';
    M.innerHTML = `${zurSchicht('Überarbeiten')}<div class="kopf"><h1 class="l" tabindex="-1">Deine Meldung</h1><p><span class="status ${a.zustand === 'freigegeben' ? 'gut' : a.zustand === 'ueberarbeitung' ? 'offen' : ''}">${ZUSTAND[a.zustand]}</span></p><p>${
      {
        eingereicht: 'Die Redaktion liest deine Meldung. Sobald sie geantwortet hat, siehst du hier ihre Kommentare.',
        ueberarbeitung: 'Lies die Kommentare. Die Nummer zeigt dir, zu welcher Stelle eine Frage gehört.',
        freigegeben: 'Deine Meldung ist fertig. Vergleiche, was sich seit der ersten Version verändert hat.',
      }[a.zustand]
    }</p>${demo ? '<p class="klein mut">In der Demo antwortet keine echte Redaktion. Der Kommentar ist ein fester Text.</p>' : ''}<div class="reihe">${a.zustand === 'eingereicht' ? '<button class="b" id="nach">Nach Rückmeldung sehen</button>' : a.zustand === 'ueberarbeitung' ? '<a class="b" href="#schicht-schreiben">Meldung überarbeiten</a>' : `<a class="b" href="#kurs-redigieren">Weiter am Redigiertisch</a>`}</div></div>
 ${k.length > 1 ? '<p class="klein mut" style="margin-bottom:12px"><ins>So markiert</ins> sind neue oder geänderte Sätze.</p>' : ''}<div class="paar">${k.slice(-2).join('')}</div>${k.length > 2 ? `<details class="k pad" style="margin-top:24px"><summary>Ältere Versionen</summary><div class="paar">${k.slice(0, -2).join('')}</div></details>` : ''}`;
    // Neue Kommentare kommen mit der Seite vom Server.
    if ($('#nach'))
      $('#nach').onclick = async () => {
        await sichern(true);
        location.reload();
      };
  }

  function zeig(fokus = true) {
    const r = location.hash.slice(1) || 'start';
    uhr++;
    if (r !== 'trainer' && r !== 'schicht-interview') still();
    // Die Schicht merkt sich, wo du zuletzt warst.
    if (S.schicht && /^(fall-f|schicht-)/.test(r) && S.schicht.ort !== '#' + r) {
      S.schicht.ort = '#' + r;
      save();
    }
    if (r.startsWith('kurs-')) kurs(r.slice(5));
    else if (r.startsWith('fall-')) fall(r.slice(5));
    else if (r.startsWith('redigieren-')) redigieren(r.slice(11));
    else if (r.startsWith('schicht')) schicht(r);
    else if (r.startsWith('lektion-')) lektion(+r.slice(8));
    else (({ start, kurse, trainer, interview: anleitung, schreiben })[r] || start)();
    const o = r.startsWith('kurs') || r.startsWith('lekt') || r.startsWith('fall') || r.startsWith('redigieren') ? 'kurse' : r.startsWith('schicht') ? 'start' : r === 'interview' ? 'trainer' : r;
    $$('header nav a').forEach((a) => (a.hash === '#' + o ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current')));
    if (fokus) {
      scrollTo(0, 0);
      $('h1', M)?.focus({ preventScroll: true });
    }
  }
  addEventListener('hashchange', () => zeig());
  zeig(false);
})();

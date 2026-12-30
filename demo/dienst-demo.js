/* Dienst der Demo: erfüllt den Vertrag aus docs/ARCHITEKTUR.md ohne Server und ohne Netz. */
(() => {
  const SCHLUESSEL = 'academy-demo';
  const ABGABE = 'academy-demo-abgabe';
  const MAX_ZEICHEN = 600;
  const texte = window.ACADEMY_DEMO || {};

  const WARUM = {
    offen: 'Offene Frage, sie lädt zum Erzählen ein.',
    geschlossen: 'Lässt sich mit Ja oder Nein beantworten.',
    doppelt: 'Zwei Fragen auf einmal. Dein Gegenüber sucht sich die leichtere aus.',
    suggestiv: 'Die Frage legt die Antwort nahe.',
    aussage: 'Das ist eine Aussage. Stell eine Frage.',
  };

  const warte = (ms) => new Promise((fertig) => setTimeout(fertig, ms));
  const fehler = (code, text) => Object.assign(new Error(text), { code });

  function geladen(schluessel = SCHLUESSEL) {
    try {
      const stand = JSON.parse(localStorage.getItem(schluessel));
      return stand && typeof stand === 'object' && !Array.isArray(stand) ? stand : null;
    } catch {
      return null;
    }
  }

  function pruefeEingabe(rolle, chat) {
    const r = Object.hasOwn(texte, rolle) ? texte[rolle] : null;
    if (!r || !Array.isArray(chat)) throw fehler('eingabe', 'Dieses Gespräch kann nicht gelesen werden.');
    return r;
  }

  const meine = (chat) => chat.filter((c) => c.v === 'ich');
  const verbraucht = (chat, antwort) => chat.some((c) => c.v === 'sie' && c.x === antwort);

  function antwortAus(r, chat) {
    const { x: frage, p: art } = chat.at(-1);
    if (art !== 'geschlossen') {
      const thema = r.off.nach.find(([muster, antwort]) => new RegExp(muster, 'iu').test(frage) && !verbraucht(chat, antwort));
      if (thema) return thema[1];
    }
    const liste = art === 'geschlossen' || art === 'suggestiv' ? r.off.zu : r.off.offen;
    return liste[meine(chat).length % liste.length];
  }

  function auswertungAus(r, chat) {
    const fragen = meine(chat);
    const n = fragen.length;
    const offen = fragen.filter((c) => c.p === 'offen').length;
    const treffer = r.off.nach.filter(([, antwort]) => verbraucht(chat, antwort)).length;
    const punkte = (x) => Math.max(1, Math.min(5, Math.round(x)));
    const beste = fragen.find((c) => c.p === 'offen');
    const schwach = fragen.find((c) => !['offen', 'genau'].includes(c.p));
    const lob = treffer === 1
      ? 'Einmal hast du einen Punkt getroffen, der dein Gegenüber zum Reden brachte.'
      : `${treffer}-mal hast du einen Punkt getroffen, der dein Gegenüber zum Reden brachte.`;
    return {
      einfach: true,
      fazit: `Du hast ${n} ${n === 1 ? 'Frage' : 'Fragen'} gestellt, davon ${offen} offen. ${treffer ? lob : 'Frag noch gezielter nach den Fakten aus der Akte.'}`,
      kriterien: [
        { name: 'Offene Fragen', punkte: punkte(1 + (4 * offen) / n), warum: `${offen} von ${n} Fragen laden zum Erzählen ein.` },
        { name: 'Treffer', punkte: punkte(1 + treffer * 1.4), warum: `${treffer} von ${r.off.nach.length} möglichen Themen hast du geöffnet.` },
      ],
      beste: beste ? { frage: beste.x, warum: WARUM.offen } : null,
      schwach: schwach ? { frage: schwach.x, besser: '', warum: WARUM[schwach.p] || WARUM.aussage } : null,
      geheim: r.geheim,
    };
  }

  // Ersatz für die Redaktion: Beim nächsten Laden kommt zu Version 1 ein fester Kommentar, danach ist die Meldung freigegeben.
  function redaktion() {
    const a = geladen(ABGABE);
    if (!Array.isArray(a?.fassungen) || !a.fassungen.length) return null;
    if (a.zustand !== 'eingereicht') return a;
    const f = a.fassungen.at(-1);
    if (a.fassungen.length > 1) a.zustand = 'freigegeben';
    else {
      const saetze = f.text.match(/[^\n]*?[^\d\n][.!?]+[“"«]?(?=\s|$)|[^\n]+/g) || [f.text];
      const umfrage = saetze.find((s) => /80 Prozent|80 %|Umfrage/i.test(s));
      f.kommentare = [umfrage ? { zitat: umfrage.trim(), text: 'Wer hat tatsächlich abgestimmt?' } : { zitat: saetze[0].trim(), text: 'Woher weißt du das? Nenne die Quelle im Satz.' }];
      a.zustand = 'ueberarbeitung';
    }
    merke(ABGABE, a);
    return a;
  }
  // Gesperrter oder voller Speicher: Die Demo läuft weiter, nur ohne Merken.
  function merke(schluessel, wert) {
    try { localStorage.setItem(schluessel, JSON.stringify(wert)); } catch { /* siehe oben */ }
  }

  window.AcademyDienst = {
    async speichern(stand) {
      merke(SCHLUESSEL, stand);
      return { ok: true };
    },

    async frage({ rolle, chat } = {}) {
      const r = pruefeEingabe(rolle, chat);
      const letzte = chat.at(-1);
      if (letzte?.v !== 'ich' || typeof letzte.x !== 'string' || !letzte.x.trim()) throw fehler('eingabe', 'Schreib zuerst eine Frage.');
      if (letzte.x.length > MAX_ZEICHEN) throw fehler('eingabe', `Eine Frage darf höchstens ${MAX_ZEICHEN} Zeichen lang sein.`);
      if (meine(chat).length > (window.ACADEMY?.maxfragen ?? 8)) {
        throw fehler('eingabe', 'Mehr Fragen sind nicht möglich. Lass dein Gespräch jetzt auswerten.');
      }
      const antwort = antwortAus(r, chat);
      await warte(500 + Math.min(900, antwort.length * 6));
      return { antwort, quelle: 'text' };
    },

    async auswertung({ rolle, chat } = {}) {
      const r = pruefeEingabe(rolle, chat);
      if (!meine(chat).length) throw fehler('eingabe', 'Stell zuerst mindestens eine Frage.');
      await warte(700);
      return auswertungAus(r, chat);
    },

    async schreiben() {
      throw fehler('ki_aus', 'Die Rückmeldung mit KI gibt es in der Demo nicht.');
    },

    async abgeben({ titel, text }) {
      const a = window.ACADEMY.abgabe ?? { fassungen: [] };
      const heute = new Date().toLocaleDateString('de-AT', { day: 'numeric', month: 'long', year: 'numeric' });
      const neu = {
        zustand: 'eingereicht',
        fassungen: [...a.fassungen, { nummer: a.fassungen.length + 1, titel, text, erstellt: heute, kommentare: [] }],
      };
      merke(ABGABE, neu);
      return neu;
    },
  };

  if (window.ACADEMY) {
    window.ACADEMY.stand = geladen();
    window.ACADEMY.abgabe = redaktion();
  }
})();

// Sofortige Prüfung ohne KI: ist die Frage offen, geschlossen, doppelt oder suggestiv?
function pruefe(q) {
  const s = q.trim().toLowerCase(),
    n = (s.match(/\?/g) || []).length;
  if (
    /(oder|nicht wahr|stimmt's|richtig)\s*\?$/.test(s) ||
    /^(sie|du) (finden|glauben|sind|haben|findest|bist|hast)[^?]* (doch|sicher|bestimmt)/.test(s)
  )
    return ['suggestiv', 'Die Frage legt die Antwort nahe.'];
  if (/(^|\s)(welche[mnsr]?) (tag|datum|monat|jahr|uhrzeit|summe|betrag)/.test(s) && n < 2) return ['genau', 'Genaue Frage, sie verlangt eine Tatsache.'];
  if (n > 1) return ['doppelt', 'Zwei Fragen auf einmal. Dein Gegenüber sucht sich die leichtere aus.'];
  if (
    /(^|[.,!?] ?|\s)(wie|was|warum|wieso|weshalb|woran|wodurch|womit|wovon|wovor|worüber|wofür|welche[rnsm]?|inwiefern|erzählen sie|erzähl|beschreiben sie|beschreib|schildern sie)\b/.test(
      s,
    )
  )
    return ['offen', 'Offene Frage, sie lädt zum Erzählen ein.'];
  if (/(^|[.,!?] ?|\s)(wer|wann|wo|wohin|woher|wem|wen|wessen)\b/.test(s)) return ['genau', 'Genaue Frage, sie verlangt eine Tatsache.'];
  if (n) return ['geschlossen', 'Lässt sich mit Ja oder Nein beantworten.'];
  return ['aussage', 'Das ist eine Aussage. Stell eine Frage.'];
}
// Schreibtrainer: feste Regeln aus Ambras Schreibtipps. Jede Regel verweist auf ihr Video in VIDEOS.
const L = '(?<![A-Za-zÄÖÜäöüß])',
  R = '(?![A-Za-zÄÖÜäöüß])';
const w = (s, f = 'gi') => new RegExp(L + '(?:' + s + ')' + R, f);
const REGELN = [
  { re: w('man'), v: 14, t: 'Wer ist „man“? Nenne die Menschen.' },
  { re: w('dass'), v: 15, t: 'Geht der Satz auch ohne „dass“?' },
  { re: w('sehr|extrem|total|besonders'), v: 20, t: 'Finde ein stärkeres Wort.' },
  { re: w('plötzlich'), v: 24, t: 'Streich es, es fehlt niemandem.' },
  { re: w('wurden?|worden'), v: 13, t: 'Passiv. Wer handelt hier?' },
  { re: w('Leute|Leuten|Personen'), v: 23, t: 'Besser: Menschen.' },
  { re: w('schöne[rnms]?|schön'), v: 33, t: 'Was genau war zu sehen?' },
  { re: w('letzte[nms]? (?:Jahr|Monat|Woche|Jahres|Monats)'), v: 25, t: 'Besser: vergangen.' },
  { re: w('nicht un[a-zäöüß]+'), v: 29, t: 'Doppelte Verneinung. Sag es direkt.' },
  { re: w('ins Visier|an der Front|unter Beschuss|an vorderster Front'), v: 17, t: 'Militärische Sprache. Schreib es friedlich.' },
  {
    re: w('(?:einen|den) Korb|die Kirche im Dorf|den Kürzeren|unter dem Strich|auf Augenhöhe|grünes Licht|am Ende des Tages'),
    v: 16,
    t: 'Eine Phrase. Was ist wirklich passiert?',
  },
  { re: w('Meetings?|Feedbacks?|Teams?|Computer|Events?|Challenges?|checken|Tools?'), v: 21, t: 'Gibt es dafür ein deutsches Wort?' },
  { re: /(?<![\w/])(?:km\/h|(?:kg|km|cm|ml|ca\.|usw\.|bzw\.|z\. ?B\.|u\. ?a\.)(?![a-zäöü]))/g, v: 34, t: 'Schreib die Abkürzung aus.' },
  {
    re: /(?<![\d.,:/])(?:[1-9]|1[0-2])(?![\d.,:/%]|\s*(?:Uhr|Prozent|%|Jänner|Februar|März|April|Mai|Juni|Juli|August|September|Oktober|November|Dezember))/g,
    v: 35,
    t: 'Bis zwölf in Worten.',
  },
  {
    re: /(?<![A-Za-zÄÖÜäöüß])über(?= (?:\d|zwei|drei|vier|fünf|sechs|sieben|acht|neun|zehn|elf|zwölf|hundert|tausend))/gi,
    v: 36,
    t: 'Eleganter: mehr als.',
  },
  { re: /!/g, v: 30, t: 'Rufzeichen nur bei Befehlen oder Schreien.' },
  { re: / [–—-] |;/g, v: 28, t: 'Bau den Satz ohne Gedankenstrich und Strichpunkt.' },
  { re: /:(?=\s)(?!\s*„)/g, v: 27, t: 'Geht es ohne Doppelpunkt?' },
  { re: /(?<=(?:^|[.!?]\s+))(?:Und|Oder|Aber|Denn)(?=\s)/g, v: 19, t: 'Kein Bindewort am Satzanfang.' },
];
function pruefeText(x) {
  const zit = [...x.matchAll(/„[^“]*“/g)].map((m) => [m.index, m.index + m[0].length]),
    inZitat = (i) => zit.some((z) => i >= z[0] && i < z[1]);
  let f = [];
  for (const r of REGELN)
    for (const m of x.matchAll(r.re))
      if (!inZitat(m.index)) f.push({ a: m.index, b: m.index + m[0].length, s: m[0].trim(), v: r.v, t: r.t });
  for (const m of x.matchAll(/(?:[^.!?\n]|(?<=\d)\.)+[.!?]?/g)) {
    const n = m[0].trim().split(/\s+/).filter(Boolean).length;
    if (n > 20 && !inZitat(m.index))
      f.push({
        a: m.index,
        b: m.index + m[0].length,
        s: m[0].trim().split(/\s+/).slice(0, 4).join(' ') + ' …',
        v: 12,
        t: `${n} Wörter in einem Satz. Mach zwei daraus.`,
        lang: true,
      });
  }
  return f.sort((p, q) => p.a - q.a || q.b - p.b);
}
// Gespielte Szenen für die Interview-Anleitung. v: ich oder sie, n: Kommentar dazu
const SZENEN = {
  nein: [
    ['ich', 'Sind Sie stolz auf Ihren Sieg und wie geht es dem Knie?', 'Zwei Fragen auf einmal'],
    ['sie', 'Ja, eh.'],
    ['ich', 'Das war sicher ein tolles Gefühl, oder?', 'Die Antwort liegt schon in der Frage'],
    ['sie', 'Ja, schon.'],
    ['ich', 'Und was sind Ihre nächsten Ziele?', 'Sprung zur nächsten Frage auf dem Zettel'],
    ['sie', 'Gut springen halt.'],
  ],
  ja: [
    ['ich', 'Sie sitzen oben am Balken. Was hören Sie?', 'Eine Frage, ein konkreter Moment'],
    ['sie', 'Nichts. Es war ganz still. Das passiert mir sonst nie.'],
    ['ich', 'Warum gerade an diesem Tag?', 'Nachhaken bei dem, was er gerade gesagt hat'],
    ['sie', 'Weil ich eigentlich schon aufgehört hatte.'],
    ['ich', 'Aufgehört?', 'Ein Wort reicht. Dann warten'],
    ['sie', 'Die Kündigung lag drei Tage auf dem Küchentisch. Meine Oma hat gesagt, spring noch ein einziges Mal.'],
  ],
};

// Redaktionsschicht: „62.000 Euro“, „62 000,00“ und „62 Tausend“ werden zu 62000. Der Server rechnet gleich (kern/abgabe.php).
function betragVon(text) {
  const m = String(text).match(/\d[\d.\s']*/);
  if (!m) return 0;
  const zahl = Number(m[0].replace(/\D/g, '').slice(0, 12));
  return /tausend|tsd/i.test(text) ? zahl * 1000 : zahl;
}
// Sucht im Titel Angaben, die in keinem Beleg vorkommen. Kennt nur Zahlen, Monate und die Frage, ob etwas beschlossen ist.
function titelOhneBeleg(titel, belege, beschluss) {
  const t = titel.toLowerCase(),
    b = belege.toLowerCase(),
    glatt = (s) => s.replace(/(\d)[.\s\u00a0](?=\d{3})/g, '$1'),
    ent = /beschl[uo]ss|beschließt|beschlie(ß|ss)en|entschied|entscheidung/;
  const fehlt = (glatt(t).match(/\d+/g) || []).filter((z) => !/^20\d\d$/.test(z) && !(glatt(b).match(/\d+/g) || []).includes(z));
  for (const m of 'jänner februar märz april mai juni juli august september oktober november dezember'.split(' '))
    if (new RegExp(`(^|[^a-zäöüß])${m}($|[^a-zäöüß])`).test(t) && !b.includes(m)) fehlt.push(m[0].toUpperCase() + m.slice(1));
  if (/parkpl/.test(t) && !/parkpl/.test(b)) fehlt.push('Parkplätze');
  if (beschluss && ent.test(t) && !/beschl[uo]ss|entschieden/.test(b)) return 'Besprochen ist noch nicht beschlossen. In deinen Belegen steht kein Beschluss.';
  if (beschluss && ent.test(t) && /oktober/.test(t) && !/(beschl[uo]ss|entschieden)[^.]*oktober|oktober[^.]*(beschl[uo]ss|entschieden)/.test(b))
    return 'Im Oktober wurde nur gesprochen. Sieh nach, wann der Beschluss fiel.';
  return fehlt.length ? `Dafür fehlt dir in diesem Gespräch und in deiner Akte der Beleg: ${fehlt.join(', ')}.` : '';
}

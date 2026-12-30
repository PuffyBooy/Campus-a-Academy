/* Dienst der echten Website: erfüllt den Vertrag aus docs/ARCHITEKTUR.md über die Schnittstelle in website/kern/. */
(() => {
  'use strict';
  const A = window.ACADEMY;
  const SCHLUESSEL = 'academy';
  const fehler = (code, text) => Object.assign(new Error(text), { code });

  async function sende(pfad, daten, ende = false) {
    const text = JSON.stringify(daten);
    let r, antwort;
    try {
      r = await fetch(A.api + pfad, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Academy-Token': A.token },
        body: text,
        credentials: 'same-origin',
        // Beim Verlassen der Seite läuft die Anfrage weiter. Browser erlauben das nur bis 64 KB.
        keepalive: ende && new Blob([text]).size < 60000,
      });
      antwort = await r.json();
    } catch {
      throw fehler('netz', 'Keine Verbindung zur Academy. Versuch es gleich noch einmal.');
    }
    if (!r.ok)
      throw fehler(antwort?.fehler?.code || 'netz', antwort?.fehler?.text || 'Das hat nicht geklappt. Versuch es gleich noch einmal.');
    return antwort;
  }

  // Nur was sich geändert hat, geht an den Server. So überschreibt ein altes offenes Fenster keine neueren Texte von einem anderen Gerät.
  const kopie = (x) => JSON.parse(JSON.stringify(x ?? null));
  const gleich = (a, b) => JSON.stringify(a) === JSON.stringify(b);
  const teil = (neu, alt) => Object.fromEntries(Object.entries(neu || {}).filter(([k, v]) => !gleich(v, alt?.[k])));
  let gesichert = kopie(A.stand) || {};
  function geaendert(stand) {
    const t = teil(stand, gesichert);
    if (t.ok) t.ok = teil(stand.ok, gesichert.ok);
    if (t.txt) t.txt = teil(stand.txt, gesichert.txt);
    if (t.sch) t.sch = { id: stand.sch.id, x: teil(stand.sch.x, gesichert.sch?.x) };
    return t;
  }

  // Läuft die Anmeldung ab, wartet Ungespeichertes in diesem Fenster auf dasselbe Konto.
  const REST = 'academy-rest';
  const rest = {
    merken(teile) {
      try {
        sessionStorage.setItem(REST, JSON.stringify({ id: A.nutzer.id, teile }));
        return true;
      } catch {
        return false;
      }
    },
    holen() {
      try {
        const r = JSON.parse(sessionStorage.getItem(REST));
        sessionStorage.removeItem(REST);
        return r?.id === A.nutzer.id ? r.teile : null;
      } catch {
        return null;
      }
    },
  };

  async function amServer(stand, ende) {
    const jetzt = kopie(stand);
    const teile = geaendert(jetzt);
    if (!Object.keys(teile).length) return { ok: true };
    try {
      const antwort = await sende('stand', { stand: teile }, ende);
      gesichert = jetzt;
      return antwort;
    } catch (f) {
      if (f.code === 'anmeldung' && rest.merken(teile)) f.message += ' Was du zuletzt geschrieben hast, bleibt in diesem Fenster erhalten.';
      throw f;
    }
  }

  window.AcademyDienst = {
    // Ohne Konto bleibt der Stand in diesem Browser.
    async speichern(stand, ende) {
      if (A.nutzer) return amServer(stand, ende);
      try {
        localStorage.setItem(SCHLUESSEL, JSON.stringify(stand));
      } catch {
        /* Gesperrter oder voller Speicher: Die App läuft weiter, nur ohne Merken. */
      }
      return { ok: true };
    },
    frage: (daten) => sende('interview/frage', daten),
    auswertung: (daten) => sende('interview/auswertung', daten),
    schreiben: (daten) => sende('schreiben/rueckmeldung', daten),
    abgeben: (daten) => sende('abgabe', daten),
  };

  if (A.nutzer) {
    const r = rest.holen();
    if (r) {
      const s = A.stand || {};
      A.stand = { ...s, ...r, ok: { ...s.ok, ...r.ok }, txt: { ...s.txt, ...r.txt } };
      if (r.sch) A.stand.sch = { id: r.sch.id, x: { ...s.sch?.x, ...r.sch.x } };
      amServer(A.stand).catch(() => rest.merken(r));
    }
  } else {
    try {
      const stand = JSON.parse(localStorage.getItem(SCHLUESSEL));
      if (stand && typeof stand === 'object' && !Array.isArray(stand)) A.stand = stand;
    } catch {
      /* siehe oben */
    }
  }
})();

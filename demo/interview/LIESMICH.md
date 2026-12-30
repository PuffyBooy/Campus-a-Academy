# Interview mit der 3D-Figur

Eigene Testseite unter `/interview/`, unabhängig von der Academy. Gefragt wird nur mit dem Mikrofon.

- `app.js` Ablauf, `ohr.js` Spracherkennung, `mikro.js` und `mikro-worklet.js` Tonaufnahme, `stimme.js` Stimme und Lippen, `mimik.js` Gesicht je Stimmung, `rolle.js` Rolle, Vorbereitung und Texte, `artikel.js` freiwilliger Artikel, `schluessel.js` Schlüssel und KI
- Mit Azure bleibt ein einziges Mikrofon für das ganze Gespräch offen und wird zwischen den Fragen stumm geschaltet. Der Ton läuft über einen eigenen AudioWorklet, weil die Sicherheitsregeln den der Azure-Bibliothek sperren und ihr Ersatz neben der 3D-Figur Ton verliert.
- Stimmung und Geduld (0 bis 10) liefert die KI mit jeder Antwort. Ohne KI schätzt `wirkung()` in `rolle.js`. Harte, belegte Fragen kosten keine Geduld. Bei 0 bricht sie ab.
- Ohne Schlüssel: Erkennung und Stimme des Browsers, feste Antworten. Gedacht für Chrome und Edge. Firefox hat keine Spracherkennung.
- Mit Schlüsseln: Azure Speech (de-AT) und Claude. Jeder trägt sie auf der Seite selbst ein. **Nie einen Schlüssel ins Repo schreiben, es ist öffentlich.**
- Die `Content-Security-Policy` in `index.html` erlaubt nur Azure und Anthropic. Ändert sich die `importmap`, muss ihr Hash neu berechnet werden.

## Herkunft

- Figur `brandner.glb`: MPFB 2 mit MakeHuman-Grundfigur, Haaren, Kleidung, Mundformen und Gesichtsbewegungen, alles CC0. Eine erfundene Person.
- `raum.webp`: selbst in Blender gebaut.
- `lib/three` und `lib/talkinghead`: MIT, Lizenz liegt dabei. `lib/speech-sdk.js`: Microsoft Cognitive Services Speech SDK, MIT, Lizenz liegt dabei.

# Aufbau

Die Academy besteht aus einem Plugin (Inhalte, Logik, App) und einem Theme (Rahmen und Farben). Die Lern-App ist reines JavaScript ohne Bauschritt und kennt WordPress nur über die Datei `dienst-wp.js`. Dadurch läuft dieselbe App auch als Demo ohne Server.

```
plugin/campus-a-academy/
  campus-a-academy.php   Start, Aktivierung
  daten/                 Rollen und Aufgaben (Geheimnisse bleiben am Server)
  inc/daten.php          Zugriff auf Rollen und Aufgaben
  inc/einstellungen.php  Einstellungsseite, academy_option()
  inc/zugang.php         Sperre, Benutzerrollen, Adminleiste
  inc/stand.php          Lernstand speichern und laden
  inc/ki.php             KI-Aufruf und Tageslimit
  inc/trainer.php        Interview und Schreibrückmeldung
  inc/datenschutz.php    Export und Löschung persönlicher Daten
  inc/mail.php           SMTP und gestaltete Mails
  inc/einladen.php       Menschen einladen
  inc/einrichtung.php    Seiten anlegen, Checkliste
  inc/app.php            Shortcode [academy], Skripte
  app/                   Lern-App: kurse.js, faelle.js, regeln.js, dienst-wp.js, academy.js, academy.css, img/
theme/campus-a-academy/  Kopf, Fuß, Schrift, Farben, Anmeldeseite
demo/                    Demo ohne Server für GitHub Pages
tests/                   Tests
```

`app/img/privat/` und `theme/.../assets/privat/` enthalten Fotos und Logo von campus a. Sie stehen in `.gitignore`, weil das Repo öffentlich ist. Fehlen sie, zeigt die App gezeichnete Bilder und einen Schriftzug.

## Vertrag zwischen App und Server

Vor den Skripten steht `window.ACADEMY`:

```js
{ modus: 'wp' | 'demo', basis: '…/app/', bilder: true|false, maxfragen: 8,
  rollen: [...öffentliche Felder], aufgaben: [...], stand: {...}|null, ki: true|false,
  rest: '…/wp-json/academy/v1/', nonce: '…', nutzer: { name: '…' } }
```

`dienst-wp.js` und `demo/dienst-demo.js` stellen beide `window.AcademyDienst` bereit. Alle Funktionen geben ein Promise zurück und werfen bei Fehlern ein `Error` mit `code` (`limit`, `ki_aus`, `eingabe`, `anmeldung`, `netz`):

| Funktion | REST (POST, `academy/v1`) | Antwort |
|---|---|---|
| `speichern(stand)` | `/stand` `{stand}` | `{ok:true}` |
| `frage({rolle, chat})` | `/interview/frage` | `{antwort, quelle:'ki'\|'text'}` |
| `auswertung({rolle, chat})` | `/interview/auswertung` | `{einfach, fazit, kriterien:[{name,punkte,warum}], beste:{frage,warum}\|null, schwach:{frage,besser,warum}\|null, geheim}` |
| `schreiben({aufgabe, text, protokoll})` | `/schreiben/rueckmeldung` | `{lob, hinweise:[{stelle,hinweis}], frage}` |

`chat` ist eine Liste aus `{v:'ich'|'sie', x:'Text', p:'offen'|'genau'|'geschlossen'|'doppelt'|'suggestiv'|'aussage'}`. `p` steht nur bei `ich`. Der erste Eintrag ist immer die Begrüßung der Rolle, bei `frage` ist der letzte Eintrag `ich`.

Fällt die KI aus oder ist sie nicht eingerichtet, antworten `frage` und `auswertung` aus festen Texten (`quelle:'text'`, `einfach:true`). Ein Thema aus `off.nach` gilt als verbraucht, wenn seine Antwort schon im Chat steht. `schreiben` meldet dann `ki_aus`.

Fehler am Server sind `WP_Error` mit den Codes `academy_limit` (429), `academy_ki_aus` (503), `academy_eingabe` (400) und `academy_anmeldung` (401).

`stand` hat die Form `{ok:{lektion:1}, txt:{}, sch:{id,x:{}}, fall:{u,ti,x}, tr:null|{…}}`.

## Einstellungen

`academy_option( $name )` liest eine Einstellung mit Vorgabe: `gesperrt` (true), `ki_modell` (`claude-sonnet-5-6`), `limit_person` (30 KI-Aufrufe am Tag), `limit_gesamt` (500), `registrierung` (false).
Geheimnisse stehen nur in `wp-config.php`: `ACADEMY_KI_SCHLUESSEL`, `ACADEMY_SMTP_HOST`, `ACADEMY_SMTP_PORT`, `ACADEMY_SMTP_USER`, `ACADEMY_SMTP_PASS`, `ACADEMY_MAIL_VON`.

Rechte: `academy_lernen` (Lernende, Redaktion, Administration) und `academy_verwalten` (Redaktion, Administration). WordPress-Rollen: `academy_lernende` und `academy_redaktion`.

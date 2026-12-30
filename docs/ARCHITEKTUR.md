# Aufbau

Die Academy ist eine eigenständige Website in PHP 8.1+ mit MySQL oder MariaDB, ohne Framework, ohne Composer und ohne Bauschritt. Der Ordner `website/` ist genau das, was auf den Webspace kommt. Die Lern-App ist reines JavaScript und spricht nur mit `AcademyDienst`. Dadurch läuft sie auch als Demo ohne Server.

```
website/
  index.php              einziger Einstieg, lädt kern/start.php
  .htaccess              alles an index.php, interne Ordner gesperrt
  config.php             legt die Installation an, nie im Repo
  kern/start.php         Konstante ACADEMY, Hilfen, lädt alle Module        (Server)
  kern/db.php            PDO, schema.php: Tabellen und Versionen             (Server)
  kern/sitzung.php       Anmeldung, Sitzungen, Token gegen CSRF              (Server)
  kern/zugang.php        Seiten: anmelden, abmelden, passwort-*, registrieren, konto (Server)
  kern/stand.php ki.php trainer.php datenschutz.php                          (Server)
  kern/rahmen.php        academy_seite(): Kopf, Fuß, Formulargerüst          (App)
  kern/app.php           Startseite mit der Lern-App                         (App)
  kern/abgabe.php        Redaktionsschicht: Abgaben, Versionen, Sitzung      (Redaktion)
  kern/mail.php          Versand über SMTP oder mail(), gestaltete Mails     (Verwaltung)
  kern/fremd/phpmailer/  unveränderte Bibliothek samt Lizenz                 (Verwaltung)
  kern/verwaltung.php    Übersicht, Menschen, Einstellungen, Rechtstexte     (Verwaltung)
  kern/installieren.php  Installation im Browser                             (Verwaltung)
  daten/                 Rollen, Aufgaben und Auftrag, Geheimnisse bleiben am Server
  app/                   öffentlich: academy.js, academy.css, seiten.css, kurse.js, faelle.js, regeln.js, dienst-server.js, img/, schrift/
demo/                    Demo ohne Server für GitHub Pages
  interview/             Test: Interview mit sprechender 3D-Figur, eigene Seite unter /interview/
tests/                   Tests
bauen.sh                 baut dist/campus-a-academy.zip
verteilen.sh             lädt die Academy per FTPS hoch, Workflow „Website aktualisieren“
```

`website/app/img/privat/` enthält Fotos und Logo von campus a und steht in `.gitignore`, weil das Repo öffentlich ist. Fehlt der Ordner, zeigt die App gezeichnete Bilder und einen Schriftzug.

## Kern

- Jede Datei beginnt mit `defined( 'ACADEMY' ) || exit;`. Funktionen heißen `academy_…`.
- `config.php` gibt ein Array zurück: `db` (`host`, `name`, `user`, `pass`, `praefix`; für Tests auch `dsn`), `adresse` (ohne Schrägstrich am Ende), `geheim` (Zufall, 64 Hex-Zeichen), `ki_schluessel`, `ki_url` (nur Tests), `mail` (`host`, `port`, `user`, `pass`, `von`). `academy_config( 'mail.host', $vorgabe )` liest daraus. Fehlt die Datei, führt jede Adresse zu `/installieren`.
- `academy_db(): PDO` (Ausnahmen an, echte vorbereitete Abfragen, utf8mb4). `academy_t( 'konten' )` gibt den Tabellennamen mit Präfix. `academy_schema_anlegen()` ist wiederholbar und bringt ältere Stände auf den neuesten.
- `academy_route( 'GET'|'POST', '/pfad', callable, ?string $recht = null )`: Rechte sind `offen` (auch bei gesperrter Seite), `null` (offen, außer die Seite ist gesperrt), `lernen`, `verwalten`, `leiten`. Jedes POST prüft das Token von selbst: Formularfeld `token` oder Kopfzeile `X-Academy-Token`.
- `academy_url( '/pfad' )`, `academy_weiter( '/pfad' )` (nur eigene Adressen), `academy_token()`, `academy_token_feld()`, `academy_meldung( $text, $art = 'gut'|'fehler' )` (erscheint auf der nächsten Seite), `e( $text )` zum Ausgeben, `academy_json( $daten, $status = 200 )`, `academy_fehler_json( $code, $status, $text )`.
- `academy_ich(): ?array` (Konto ohne Passwort), `academy_darf( $recht ): bool`.
- `academy_option( $name )` und `academy_option_setzen( $name, $wert )` mit Vorgaben: `gesperrt` (true), `registrierung` (false), `ki_modell` (`claude-sonnet-5-6`), `limit_person` (30 KI-Aufrufe am Tag), `limit_gesamt` (500), `impressum`, `datenschutz` (Klartext mit Absätzen, leer).
- `academy_seite( $titel, $html, $opt = array() )` gibt eine ganze Seite aus. `$opt`: `breit` (bool), `aktiv` (Menüpunkt), `skripte` (Pfade), `status`.

## Konten

Tabelle `konten`: `id`, `name`, `email` (eindeutig, klein geschrieben), `passwort` (Hash oder null), `rolle` (`lernende`, `redaktion`, `leitung`), `aktiv`, `erstellt`, `eingeladen`, `angemeldet`. `leitung` darf alles, `redaktion` hat `lernen` und `verwalten`, `lernende` hat `lernen`.

`academy_konto_anlegen( $name, $email, $rolle, ?$passwort )`, `academy_konto( $id )`, `academy_konto_mit_email( $email )`, `academy_konto_aendern( $id, $felder )`, `academy_konto_loeschen( $id )` (samt Lernstand, Sitzungen, Schlüsseln), `academy_schluessel_neu( $konto_id, 'einladung'|'passwort' ): string` (7 Tage oder 1 Stunde, nur der Hash wird gespeichert, ein neuer macht ältere ungültig). Der Link lautet `/passwort-setzen?k=…`. Es bleibt immer mindestens eine aktive `leitung`.

`academy_mail( $an, $betreff, $ueberschrift, array $absaetze, $knopf_text = '', $knopf_url = '' ): bool`

`academy_ki_an(): bool`, `academy_ki( $system, $messages, $schema, $max_tokens )`, `academy_ki_verbrauch(): array`

## CSS-Klassen für Seiten

`academy_seite()` lädt `app/academy.css` und `app/seiten.css`. Verfügbar: `.k` Karte, `.pad` Innenabstand, `.b` Knopf, `.b.o` Knopf mit Rand, `.reihe` nebeneinander, `.klein`, `.mut` gedämpft, `.kick` Überzeile, `.feld` Formularzeile (label, input, `.hilfe`), `.formular` schmale Formularkarte, `.tabelle` (in `.rollt`), `.status.gut`, `.status.offen`, `.meldung.gut`, `.meldung.fehler`, `.st` Abstand zwischen Kindern, `.zwei` zwei Spalten.

## Vertrag zwischen App und Server

Vor den Skripten steht `window.ACADEMY`:

```js
{ modus: 'server' | 'demo', basis: '…/app/', bilder: true|false, maxfragen: 8,
  rollen: [...nur id, name, amt, art, stufe, ini, lage, akte, ziel, start], aufgaben: [...],
  auftrag: {...ohne kriterien}, abgabe: {zustand, fassungen}|null,
  stand: {...}|null, ki: true|false, api: '…/api/', token: '…', nutzer: { id: 1, name: '…' }|null, anmelden: 'Adresse'|null }
```

`app/dienst-server.js` und `demo/dienst-demo.js` stellen beide `window.AcademyDienst` bereit. Alle Funktionen geben ein Promise zurück und werfen bei Fehlern ein `Error` mit `code` (`limit`, `ki_aus`, `eingabe`, `anmeldung`, `netz`):

| Funktion | POST (JSON) | Antwort |
|---|---|---|
| `speichern(stand)` | `/api/stand` `{stand}` | `{ok:true}` |
| `frage({rolle, chat, auftrag?})` | `/api/interview/frage` | `{antwort, quelle:'ki'\|'text'\|'fest'}` |
| `auswertung({rolle, chat})` | `/api/interview/auswertung` | `{einfach, fazit, kriterien:[{name,punkte,warum}], beste:{frage,warum}\|null, schwach:{frage,besser,warum}\|null, geheim}` |
| `schreiben({aufgabe, text, protokoll})` | `/api/schreiben/rueckmeldung` | `{lob, hinweise:[{stelle,hinweis}], frage}` |
| `abgeben({auftrag, titel, text, belege})` | `/api/abgabe` | `{zustand, fassungen:[{nummer,titel,text,erstellt,kommentare:[{zitat,text}]}]}` |

Fehlerantwort: `{fehler:{code:'limit', text:'…'}}` mit Status 429 (`limit`), 503 (`ki_aus`), 400 (`eingabe`), 401 (`anmeldung`).

`chat` ist eine Liste aus `{v:'ich'|'sie', x:'Text', p:'offen'|'genau'|'geschlossen'|'doppelt'|'suggestiv'|'aussage'}`. `p` steht nur bei `ich`. Der erste Eintrag ist immer die Begrüßung der Rolle, bei `frage` ist der letzte Eintrag `ich`. `protokoll` ist eine Liste von Zeilen und zählt nur bei Aufgaben mit `akte: null`.

Fällt die KI aus, ist sie nicht eingerichtet oder ist das Tageslimit erreicht, antworten `frage` und `auswertung` aus festen Texten (`quelle:'text'`, `einfach:true`). Ein Thema aus `off.nach` gilt als verbraucht, wenn seine Antwort schon im Chat steht. `schreiben` meldet `ki_aus` oder `limit`.

`stand` hat die Form `{ok:{lektion:1}, txt:{}, sch:{id,x:{}}, fall:{u,ti,x,b,q}, tr:null|{id,st,plan,chat,aus,entwurf,versuche,ab,wahl,neu,titel,titelok}, schicht:null|{id,ort,tr,titel,b}}`. Die App schickt nur geänderte Teile. Der Server vereint `ok`, `txt` und `sch.x` je Schlüssel, `fall`, `tr` und `schicht` ersetzt er. Ohne Anmeldung (offene Seite) speichert die App im Browser. Die KI gibt es nur mit Anmeldung.

## Redaktionsschicht

`daten/auftrag.php` verbindet über seine `id` den Fall „Fakten prüfen“, die Interviewrolle und die Schreibaufgabe. Neue Texte trägst du dort, in `daten/rollen.php`, in `daten/aufgaben.php` und in `app/faelle.js` ein.

- **Stand:** `schicht.ort` ist die letzte Station, `schicht.tr` ein eigenes Gespräch neben dem freien Üben, `schicht.b` die Angaben mit Fundstelle.
- **Nachfragen:** `tr.versuche` hält beide Gespräche, `tr.ab` die Stelle, an der sie sich trennen. Nach der Wahl arbeitet die App nur mit `tr.chat` weiter. Themen in `off.nach` mit `true` an dritter Stelle bekommen in der Schicht immer die feste Antwort, auch mit KI. So sind beide Versuche vergleichbar.
- **Titel:** `titelOhneBeleg()` in `app/regeln.js` erkennt nur Zahlen, Monate, Parkplätze und die Frage, ob etwas beschlossen ist.
- **Abgabe:** Zustände `eingereicht`, `ueberarbeitung`, `freigegeben`. Eine Version ändert sich nie. Eine neue ist nur nach der Rückgabe möglich, Kommentare hängen an Version und Zitat und erscheinen für die Lernenden erst mit der Rückgabe.
- **Redaktionssitzung:** Angaben mit Fundstelle zählt der Server, die Einschätzung der Redaktion geht vor. Die Ansicht begleitet Lernende, sie benotet nicht. `kriterien` in `auftrag.php` bleibt am Server. In der Demo gibt es keine Verwaltung, die Antwort der Redaktion ist dort ein fester Text.

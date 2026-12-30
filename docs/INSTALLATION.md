# Installation bei World4You

Diese Anleitung führt dich von der leeren Subdomain bis zur ersten Einladung. Plane etwa eine Stunde ein. Die Menünamen stammen aus den Hilfeseiten von World4You, Stand Dezember 2026. Wo etwas nicht belegt ist, steht **Nicht bestätigt** dabei.

In den Beispielen steht `beispiel.at` für deine Domain und `academy.beispiel.at` für die neue Adresse.

## Was du brauchst

- ein Webhosting-Paket bei World4You mit deiner Domain und einer freien Datenbank
- eine freie Mailbox im Paket für den Versand
- `campus-a-academy.zip`
- das kostenlose FTP-Programm [FileZilla](https://filezilla-project.org)
- einen Passwortmanager

Das ZIP baust du im Projektordner mit `./bauen.sh`. Es liegt dann in `dist/`. Mit `./bauen.sh --privat` kommen die Fotos und das Logo von campus a dazu. Diese Fassung darf nicht ins öffentliche Repo.

## 1. PHP prüfen

Öffne [my.world4you.com](https://my.world4you.com) und geh zu **Dein Paket > Webspace > Einstellungen**. Wähle die Version mit dem Zusatz „(empfohlen)“. Die Academy braucht mindestens PHP 8.1. Die Einstellung kann auch andere Websites im selben Paket betreffen. Prüfe sie nach dem Wechsel. ([PHP wechseln](https://faq.world4you.com/de/articles/4765-wie-kann-ich-php-auf-eine-aktuelle-version-wechseln), [verfügbare Versionen](https://faq.world4you.com/de/articles/4510-welche-php-version-steht-zur-verfuegung))

## 2. Subdomain anlegen

1. Geh zu **Dein Paket > Domains > Subdomains**.
2. Trag als Subdomain `academy` ein.
3. Trag als Zielverzeichnis einen neuen, leeren Ordner ein, zum Beispiel `/academy`. Nimm nie den Ordner deiner bestehenden Website.

([Subdomain setzen](https://faq.world4you.com/de/articles/4416-wie-setze-ich-eine-subdomain))

## 3. SSL einschalten

Ein normales Zertifikat gilt nicht für Subdomains. Du brauchst ein Wildcard-Zertifikat, und es wird auf der Hauptdomain aktiviert.

1. Geh zu **Dein Paket > Domains > SSL / TLS**.
2. Aktiviere für die Hauptdomain ein Wildcard-Zertifikat. World4You bietet auch ein kostenloses an.
3. Öffne `https://academy.beispiel.at`. Mach erst weiter, wenn der Browser keine Warnung zum Zertifikat zeigt. Eine leere Seite oder ein Fehler 403 ist jetzt noch normal.

Hauptdomain und Subdomain müssen auf das Webhosting bei World4You zeigen. Eine zweite Ebene wie `test.academy.beispiel.at` deckt das Zertifikat nicht ab. ([Subdomains verschlüsseln](https://faq.world4you.com/de/articles/4702-wie-kann-ich-meine-subdomains-verschluesseln))

## 4. Datenbank anlegen

1. Geh zu **Dein Paket > Webspace > Datenbank erstellen** und klicke auf **Datenbank erstellen**.
2. Danach zeigt dir World4You die Zugangsdaten. Speichere Server, Name, Benutzer und Passwort im Passwortmanager. Du brauchst sie in Schritt 7.

Hast du keine Datenbank frei, geht auch eine bestehende. Alle Tabellen der Academy beginnen mit `academy_`, andere Tabellen bleiben unberührt. Eine eigene Datenbank ist trotzdem besser, weil du sie einzeln sichern kannst. ([Datenbank anlegen](https://faq.world4you.com/de/articles/4497-wie-kann-ich-eine-mysql-datenbank-anlegen-und-bearbeiten))

## 5. Mailbox anlegen

1. Geh zu **Dein Paket > E-Mail und Exchange** und klicke auf **Neue E-Mail-Adresse**.
2. Wähle **Standard-Mailbox**, zum Beispiel `academy@beispiel.at`. Eine Alias-Weiterleitung reicht nicht, weil sie kein eigenes Postfach ist.
3. Setz ein langes, eigenes Passwort.

([Adresse anlegen](https://faq.world4you.com/de/articles/4596-wo-und-wie-lege-ich-eine-neue-e-mail-adresse-oder-einen-alias-an))

Die Daten für den Versand:

| Angabe | Wert |
|---|---|
| Server | `smtp.world4you.com` |
| Port | `587`, die Academy verschlüsselt dann mit STARTTLS |
| Benutzername | die ganze Mailadresse |

([Serverdaten](https://faq.world4you.com/de/articles/4616-wie-lauten-die-e-mail-server-fuer-smtp-imap-und-pop3-bei-world4you), [Versand über eine Website](https://faq.world4you.com/de/articles/4470-wie-kann-ich-per-smtp-mails-ueber-meine-webseite-versenden))

Jedes Postfach hat ein Tageslimit. Du findest es unter **Dein Paket > E-Mail & Exchange > Mailverwaltung**. Schau nach, bevor du eine ganze Klasse einlädst. ([Tageslimit](https://faq.world4you.com/de/articles/4607-was-bedeutet-die-fehlermeldung-550-daily-smtp-quota-reached))

**Nicht bestätigt:** ob SPF und DKIM für deine Domain schon eingerichtet sind. Landen Mails im Spam, frag den Support danach.

## 6. Dateien hochladen

1. Entpacke `campus-a-academy.zip` auf deinem Computer.
2. Geh im Kundencenter zu **Dein Paket > Webspace > FTP**. Dort stehen die Zugangsdaten für FileZilla.
3. Verbinde dich mit FileZilla und öffne rechts den Ordner `academy`.
4. Öffne links den entpackten Ordner. Markiere alles **darin** und zieh es nach rechts. Direkt in `academy` liegen danach `index.php`, `.htaccess` und die Ordner `app`, `daten` und `kern`.

Die Datei `.htaccess` muss dabei sein. Der Mac blendet sie im Finder aus, FileZilla zeigt sie an. Ohne sie funktionieren die Adressen nicht. ([Dateien mit FTP hochladen](https://faq.world4you.com/de/articles/4488))

WebFTP im Browser geht für einzelne Dateien auch. Die Hilfe beschreibt dort das Herunterladen als ZIP, aber kein Entpacken. **Nicht bestätigt:** ob WebFTP ein hochgeladenes ZIP entpacken kann.

## 7. Installieren

1. Öffne `https://academy.beispiel.at/installieren`.
2. Die Seite fragt nach einem Code. So kann niemand Fremdes die Academy vor dir einrichten. Lade in FileZilla den Ordner `kern` neu, lade die Datei `INSTALLATIONSCODE.php` herunter und öffne sie mit einem Texteditor. Gib den Code auf der Seite ein.
3. Prüfe die Liste oben. „Hinweis“ ist kein Hindernis, „Fehlt“ schon.
4. Trag die Daten der Datenbank aus Schritt 4 ein. Der Server heißt bei World4You möglicherweise nicht `localhost`. Nimm, was im Kundencenter steht. Den Präfix lässt du, wie er ist.
5. Prüfe die Adresse. Sie muss mit `https://` beginnen.
6. Leg dein eigenes Konto an. Es hat die Rolle Leitung und darf alles.
7. Trag die Maildaten aus Schritt 5 ein. Den KI-Schlüssel kannst du auch später eintragen.
8. Klicke auf **Installieren**.

Geht etwas schief, sagt dir die Seite, was nicht stimmt. Du kannst es beliebig oft wieder versuchen. Kann die Academy `config.php` nicht selbst speichern, zeigt sie dir den Inhalt zum Hochladen. Sobald `config.php` da ist, gibt es die Installationsseite nicht mehr.

`config.php` enthält alle Passwörter und Schlüssel. Schick sie nie per Mail und leg sie nie ins Repo.

## 8. KI-Schlüssel holen

Ohne Schlüssel läuft die Academy auch. Interviews antworten dann aus festen Texten, die Rückmeldung zu eigenen Texten ist aus. Für eine erste Vorführung kann das reichen.

1. Leg in der [Claude Console](https://platform.claude.com) ein Konto an und kauf Guthaben. Lass das automatische Aufladen aus. Dann ist das Guthaben die äußerste Grenze. Es verfällt nach einem Jahr und wird nicht erstattet. ([Bezahlung](https://support.claude.com/en/articles/8977456-how-do-i-pay-for-my-api-usage))
2. Erstell auf der Seite [Workspaces](https://platform.claude.com/settings/workspaces) einen eigenen Workspace, zum Beispiel „Academy“.
3. Öffne ihn, geh zu **Spend limits** und setz bei **Monthly spend limit** einen kleinen Betrag.
4. Wähle auf der Seite [API keys](https://platform.claude.com/settings/keys) diesen Workspace und klicke auf **Create key**. Kopier den Schlüssel gleich in den Passwortmanager.
5. Trag ihn in der Academy unter **Verwaltung > Einstellungen** ein.

([Workspaces und Limits](https://support.claude.com/en/articles/9796807-creating-and-managing-workspaces-in-the-claude-console))

Zusätzlich begrenzt die Academy die Aufrufe pro Person und für alle zusammen pro Tag. Beides stellst du auf derselben Seite ein.

## 9. Einrichtung abschließen

Öffne **Verwaltung**. Die Liste zeigt, was noch fehlt, und nennt den nächsten Schritt.

1. Klicke auf **Testmail an mich senden** und prüfe, ob sie ankommt. Schau auch im Spam nach.
2. Klicke auf **KI testen**, wenn du einen Schlüssel eingetragen hast.
3. Fülle unter **Rechtstexte** das Impressum und den Datenschutz aus. Über **Vorlage einsetzen** bekommst du einen Anfang. Alles in eckigen Klammern ist eine Lücke. Solange eine Klammer im Text steht, zählt er nicht als fertig. Die Vorlage ist kein geprüfter Rechtstext. Welche Angaben ins Impressum gehören, erklärt die [WKO](https://www.wko.at/internetrecht/website-impressum).
4. Öffne die Academy in einem privaten Fenster. Du solltest nur die Anmeldung sehen. Impressum und Datenschutz bleiben immer offen.

Die Academy ist am Anfang gesperrt. Das änderst du unter **Einstellungen**.

## 10. Menschen einladen

Öffne **Verwaltung > Menschen** und dort **Menschen einladen**. Trag Name und Mailadresse ein oder füge mehrere Zeilen in der Form `Vorname Nachname, name@beispiel.at` ein. Pro Durchgang gehen 50.

- **Lernende** nutzen die Academy.
- **Redaktion** sieht zusätzlich die Übersicht, kommentiert und genehmigt Meldungen unter **Verwaltung > Abgaben** und leitet die Redaktionssitzung.
- **Leitung** darf alles. Diese Rolle vergibst du nur einzeln.

Jede Person bekommt einen Link und setzt ihr Passwort selbst. Der Link gilt 7 Tage. Ein Link über „Passwort vergessen“ gilt eine Stunde.

Klappt eine Mail nicht, bleibt das Konto bestehen. Behebe den Fehler, klicke in der Liste auf den Namen und dann auf **Einladung erneut senden**. Der frühere Link gilt dann nicht mehr. Auf derselben Seite änderst du die Rolle, sperrst oder löschst ein Konto.

Lade zuerst dich selbst mit einer zweiten Adresse ein und geh den ganzen Weg einmal durch. Gib außerdem einer zweiten Person die Rolle Leitung. So kommt ihr auch hinein, wenn jemand ausfällt.

## Aktualisieren

1. Mach eine Sicherung.
2. Bau das ZIP neu, entpacke es und lade den Inhalt wie in Schritt 6 hoch. Bestätige das Überschreiben für alle Dateien.
3. Öffne die Academy und mach einen kurzen Test: anmelden, eine Lektion öffnen, ein Interview starten.

`config.php` ist nicht im ZIP und bleibt deshalb stehen. Die Tabellen bringt die Academy beim ersten Aufruf selbst auf den neuen Stand. Eigene Änderungen an `.htaccess` gehen beim Überschreiben verloren. Hast du das ZIP früher mit `--privat` gebaut, bleiben die Bilder auf dem Webspace auch dann liegen, wenn das neue ZIP sie nicht enthält.

## Automatisch über GitHub aktualisieren

Einmal eingerichtet, lädt GitHub jede Änderung von selbst auf den Webspace, sobald alle Tests bestanden sind. Die Seite läuft weiter bei World4You, denn GitHub Pages kann weder PHP noch eine Datenbank.

1. Leg im Kundencenter unter **Dein Paket > Webspace > FTP** einen eigenen FTP-Account an und teil ihm nur den Ordner der Academy zu, zum Beispiel `/academy`. So kommt GitHub an nichts anderes. ([Mehrere FTP-Accounts](https://faq.world4you.com/de/articles/4490-wozu-brauche-ich-mehrere-ftp-accounts))
2. Öffne auf GitHub [Settings > Secrets and variables > Actions](https://github.com/PuffyBooy/Campus-a-Academy/settings/secrets/actions) und leg mit **New repository secret** drei Einträge an:

   | Name | Wert |
   |---|---|
   | `FTP_SERVER` | Name des Servers aus dem Kundencenter, ohne `ftp://` |
   | `FTP_BENUTZER` | Benutzername des neuen FTP-Accounts |
   | `FTP_PASSWORT` | sein Passwort |

3. Öffne [Website aktualisieren](https://github.com/PuffyBooy/Campus-a-Academy/actions/workflows/website.yml) und klicke auf **Run workflow**. Grün heißt, die Dateien sind oben. Ab jetzt läuft es bei jeder Änderung von selbst.
4. Bei einer neuen Installation geh danach zu Schritt 7. Schritt 6 brauchst du dann nicht.
5. Fotos und Logo von campus a liegen nicht auf GitHub, weil das Repo öffentlich ist. Lade den Ordner `app/img/privat` aus dem ZIP mit FileZilla einmal an dieselbe Stelle am Webspace. Danach bleibt er dort.

GitHub löscht am Webspace nichts. `config.php`, die Datenbank und die Fotos rührt es nicht an. Neue Tabellen legt die Academy beim nächsten Aufruf selbst an. Mach trotzdem regelmäßig eine Sicherung.

Kann der FTP-Account nicht auf einen Ordner beschränkt werden, leg bei den Secrets im Reiter **Variables** die Variable `FTP_ORDNER` mit dem Pfad an, zum Beispiel `/academy`. Liegt am Ziel eine andere Website, bricht GitHub ab und lädt nichts hoch.

**Nicht bestätigt:** ob das Zertifikat des FTP-Servers zu dem Namen im Kundencenter passt. Meldet GitHub „Certificate verification“, frag den Support nach dem richtigen Namen für FTPS. Zum Abschalten löschst du die drei Secrets.

## Sicherung

Du brauchst zwei Teile: die Datenbank und `config.php`. Alles andere steckt im ZIP.

- **Datenbank**: **Dein Paket > Webspace > Datenbanken**, phpMyAdmin öffnen, **Exportieren**, Format SQL. ([Anleitung](https://faq.world4you.com/de/articles/4501-wie-kann-ich-eine-sicherung-meiner-mysql-datenbank-erzeugen))
- **config.php**: mit FileZilla aus dem Ordner `academy` herunterladen. Du kannst auch den ganzen Ordner sichern.

Mach das vor jeder Aktualisierung und sonst einmal im Monat. In der Sicherung stehen persönliche Daten, Passwörter und Schlüssel. Bewahr sie verschlüsselt auf.

World4You sichert auch selbst, aber in unregelmäßigen Abständen. Verlass dich nicht nur darauf. Einspielen kannst du diese Sicherungen unter **Dein Paket > Webspace > Backup**. Bei der Datenbank wird dabei zuerst die bestehende gelöscht. ([Backup einspielen](https://faq.world4you.com/de/articles/4481-wie-kann-ich-ein-backup-meiner-website-erstellen-einspielen)) Ein [Test von heise](https://www.heise.de/download/specials/World4you-im-Test-Moderner-Webhoster-aus-Oesterreich-10279922) nennt dafür Kosten von rund 22 Euro je Vorgang. **Nicht bestätigt:** ob das noch gilt. Schau vor dem Klick auf den Preis.

## Auf einen anderen Hoster umziehen

Die Academy läuft auf jedem Webspace mit Apache, PHP ab 8.1 und MySQL oder MariaDB.

1. Sichere die Datenbank und den ganzen Ordner.
2. Leg beim neuen Hoster eine leere Datenbank an und spiel die SQL-Datei ein.
3. Lade alle Dateien hoch, auch `.htaccess` und `config.php`.
4. Öffne `config.php` im Texteditor und trag unter `db` die neuen Werte für `host`, `name`, `user` und `pass` ein. Ändert sich die Adresse, passe `adresse` an, ohne Schrägstrich am Ende. Alles andere lässt du stehen, vor allem `geheim` und `praefix`.
5. Schalte SSL ein.
6. Bleibt das Postfach nicht bei World4You, trag unter **Verwaltung > Einstellungen** die neuen Maildaten ein.
7. Geh die Liste unter **Verwaltung** noch einmal durch. Kündige den alten Vertrag erst, wenn alles läuft.

## Bevor echte Schülerinnen und Schüler hineinkommen

Für eine Vorführung mit Testkonten reicht die gesperrte Seite. Vor dem echten Einsatz kläre diese Punkte. Das ist keine Rechtsberatung.

- **Verantwortung**: Wer betreibt die Academy rechtlich? Diese Stelle gehört ins Impressum und in die Datenschutzerklärung.
- **Rechtstexte**: Sind beide Texte vollständig und geprüft?
- **Alter**: In Österreich können Jugendliche ab dem 14. Geburtstag selbst in Onlinedienste einwilligen. Darunter braucht es die Eltern. ([WKO](https://www.wko.at/datenschutz/eu-dsgvo-einwilligungserklaerung)) Klär mit der Schule, ob sie zusätzlich etwas verlangt.
- **Verträge**: Gibt es Verträge zur Auftragsverarbeitung mit World4You und mit Anthropic?
- **KI und Minderjährige**: Anthropic verlangt Schutzmaßnahmen, einen klaren Hinweis auf die KI und die Einhaltung der Regeln zum Kinder- und Datenschutz. Lies die [Vorgaben](https://support.claude.com/en/articles/9307344-responsible-use-of-anthropic-s-models-guidelines-for-organizations-serving-minors).
- **Eingaben**: Wissen alle, dass sie keine echten Namen oder privaten Dinge in Interviews und Texte schreiben sollen?
- **Bildrechte**: Hast du für jedes Foto und das Logo eine Erlaubnis?
- **Löschen**: Jede Person kann ihre Daten unter **Dein Konto** herunterladen und das Konto löschen. Die Leitung löscht Konten unter **Verwaltung > Menschen**. Probier beides mit einem Testkonto.
- **Ansprechperson**: Wer antwortet, wenn etwas Verletzendes auftaucht oder jemand Hilfe braucht?
- **Sicherheit**: Hat jedes Konto der Leitung ein langes, eigenes Passwort? Sind alte Testkonten gelöscht?
- **Sicherung**: Hast du eine Sicherung schon einmal wieder eingespielt?
- **Kosten**: Sind das Limit in der Console und die Tageslimits in der Academy gesetzt?

## Wenn etwas nicht geht

| Problem | Lösung |
|---|---|
| `/installieren` zeigt Fehler 404 vom Webserver | `.htaccess` fehlt. Lade sie aus dem ZIP hoch, neben `index.php`. |
| „Es fehlt die Datei …“ | Das Hochladen war unvollständig. Lade alles noch einmal hoch. |
| Der Code stimmt nicht | Lade den Ordner `kern` in FileZilla neu und lade die Datei frisch herunter. |
| Fehler nach einer Änderung an `config.php` | Spiel die Kopie zurück und prüfe Anführungszeichen und Beistriche. |
| Mail: Benutzername oder Passwort abgelehnt | Die ganze Adresse als Benutzer eintragen. Das Passwort in der Mailverwaltung neu setzen. |
| Mail: Server nicht erreichbar | Server und Port prüfen. Danach den Support fragen, ob dein Paket Verbindungen auf Port 587 erlaubt. |
| Mail: Tageslimit erreicht | Bis zum nächsten Tag warten. Das Limit lässt sich laut World4You einmal am Tag in der Mailverwaltung zurücksetzen. |
| Link in der Einladung ist abgelaufen | Unter **Verwaltung > Menschen** erneut senden. |
| Einstellungen lassen sich nicht speichern | Der Ordner `academy` braucht im FTP-Programm die Rechte 755. Sonst `config.php` von Hand ändern, die Seite zeigt dir wie. |

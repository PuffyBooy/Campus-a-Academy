# Installation bei World4You

Diese Anleitung führt dich von der leeren Subdomain bis zur ersten Einladung. Plane etwa zwei Stunden ein. Die Menünamen stammen aus den Hilfeseiten von World4You, Stand Dezember 2026. Wo etwas nicht belegt ist, steht **Nicht bestätigt** dabei.

In den Beispielen steht `beispiel.at` für deine Domain und `academy.beispiel.at` für die neue Adresse.

## Was du brauchst

- ein Webhosting-Paket bei World4You mit deiner Domain
- eine freie Mailbox im Paket für den Versand
- `campus-a-academy-theme.zip` und `campus-a-academy-plugin.zip`
- einen einfachen Texteditor (Notepad, TextEdit im Modus „Reiner Text“), kein Word
- einen Passwortmanager

Die ZIP-Dateien baust du im Projektordner mit `./bauen.sh`. Sie liegen dann in `dist/`. Mit `./bauen.sh --privat` kommen die Fotos und das Logo von campus a dazu. Diese Fassung darf nicht ins öffentliche Repo.

## 1. PHP prüfen

Öffne [my.world4you.com](https://my.world4you.com) und geh zu **Dein Paket > Webspace > Einstellungen**. Wähle die Version mit dem Zusatz „(empfohlen)“. Das Plugin braucht mindestens PHP 8.1. Die Einstellung kann auch andere Websites im selben Paket betreffen. Prüfe sie nach dem Wechsel. ([PHP wechseln](https://faq.world4you.com/de/articles/4765-wie-kann-ich-php-auf-eine-aktuelle-version-wechseln), [verfügbare Versionen](https://faq.world4you.com/de/articles/4510-welche-php-version-steht-zur-verfuegung))

## 2. Subdomain anlegen

1. Geh zu **Dein Paket > Domains > Subdomains**.
2. Trag als Subdomain `academy` ein.
3. Trag als Zielverzeichnis einen neuen, leeren Ordner ein, zum Beispiel `/academy`. Nimm nie den Ordner deiner bestehenden Website.

([Subdomain setzen](https://faq.world4you.com/de/articles/4416-wie-setze-ich-eine-subdomain))

## 3. SSL einschalten

Ein normales Zertifikat gilt nicht für Subdomains. Du brauchst ein Wildcard-Zertifikat, und es wird auf der Hauptdomain aktiviert.

1. Geh zu **Dein Paket > Domains > SSL / TLS**.
2. Aktiviere für die Hauptdomain ein Wildcard-Zertifikat. World4You bietet auch ein kostenloses an.
3. Öffne `https://academy.beispiel.at`. Mach erst weiter, wenn der Browser keine Warnung zeigt.

Hauptdomain und Subdomain müssen auf das Webhosting bei World4You zeigen. Eine zweite Ebene wie `test.academy.beispiel.at` deckt das Zertifikat nicht ab. ([Subdomains verschlüsseln](https://faq.world4you.com/de/articles/4702-wie-kann-ich-meine-subdomains-verschluesseln))

## 4. WordPress installieren

1. Öffne in deinem Paket **Easy.Install** und klicke auf **Neue Software installieren**.
2. Wähle **WordPress** und als Verzeichnis den Ordner aus Schritt 2, also `/academy`. Das Verzeichnis `/` gehört zur Hauptdomain. Dort könntest du eine bestehende Website stören.
3. Klicke auf **Installation starten**. Die Zugangsdaten siehst du danach und bekommst sie per Mail. Speichere sie im Passwortmanager.

Der Installer trägt immer die Hauptdomain als Adresse ein. Das musst du einmal ändern:

1. Geh zu **Dein Paket > Webspace > Datenbanken** und öffne bei der neuen Datenbank phpMyAdmin.
2. Öffne die Tabelle `wp_options`. Der Anfang `wp_` kann anders lauten.
3. Setz bei `siteurl` und bei `home` den Wert in `option_value` auf `https://academy.beispiel.at`, ohne Schrägstrich am Ende.
4. Melde dich unter `https://academy.beispiel.at/wp-admin` an. Der Link aus der Mail funktioniert nicht mehr, Benutzername und Passwort schon.

([WordPress auf einer Subdomain](https://faq.world4you.com/de/articles/4832-wie-kann-ich-wordpress-auf-meiner-subdomain-installieren), [Easy.Install](https://faq.world4you.com/de/articles/4555-wie-installiere-ich-wordpress-bei-world4you))

Danach in WordPress:

- **Einstellungen > Allgemein**: Titel der Website, Sprache Deutsch, Zeitzone Wien.
- **Einstellungen > Permalinks**: „Beitragsname“ wählen und speichern.
- **Aktualisierungen**: WordPress auf den neuesten Stand bringen.

## 5. Theme und Plugin hochladen

1. **Design > Themes > Theme hinzufügen > Theme hochladen**: `campus-a-academy-theme.zip` wählen, installieren, aktivieren.
2. **Plugins > Plugin hinzufügen > Plugin hochladen**: `campus-a-academy-plugin.zip` wählen, installieren, aktivieren.

Das Plugin legt beim Aktivieren die Seite „Academy“ an und macht sie zur Startseite, falls dort noch die neuesten Beiträge stehen. Dazu kommen Entwürfe für „Impressum“ und „Datenschutz“. Die Website ist ab jetzt gesperrt. Nur angemeldete Menschen sehen sie, Impressum und Datenschutz bleiben nach dem Veröffentlichen offen.

Meldet WordPress, dass die Datei zu groß ist, entpacke das ZIP und lade den Ordner `campus-a-academy` über WebFTP hoch. Das Plugin gehört nach `wp-content/plugins/`, das Theme nach `wp-content/themes/`. **Nicht bestätigt:** welche Uploadgrenze in deinem Paket gilt.

## 6. Mailbox anlegen

1. Geh zu **Dein Paket > E-Mail und Exchange** und klicke auf **Neue E-Mail-Adresse**.
2. Wähle **Standard-Mailbox**, zum Beispiel `academy@beispiel.at`. Eine Alias-Weiterleitung reicht nicht, weil sie kein eigenes Postfach ist.
3. Setz ein langes, eigenes Passwort.

([Adresse anlegen](https://faq.world4you.com/de/articles/4596-wo-und-wie-lege-ich-eine-neue-e-mail-adresse-oder-einen-alias-an))

Die Daten für den Versand:

| Angabe | Wert |
|---|---|
| Server | `smtp.world4you.com` |
| Port | `587` |
| Verschlüsselung | STARTTLS |
| Benutzername | die ganze E-Mail-Adresse |

([Serverdaten](https://faq.world4you.com/de/articles/4616-wie-lauten-die-e-mail-server-fuer-smtp-imap-und-pop3-bei-world4you), [Versand über eine Website](https://faq.world4you.com/de/articles/4470-wie-kann-ich-per-smtp-mails-ueber-meine-webseite-versenden))

Port 465 kann das Plugin auch. World4You nennt ihn aber nicht, also nimm 587. Jedes Postfach hat ein Tageslimit. Du findest es unter **Dein Paket > E-Mail & Exchange > Mailverwaltung**. Schau nach, bevor du eine ganze Klasse einlädst. ([Tageslimit](https://faq.world4you.com/de/articles/4607-was-bedeutet-die-fehlermeldung-550-daily-smtp-quota-reached))

**Nicht bestätigt:** ob SPF und DKIM für deine Domain schon eingerichtet sind. Landen Mails im Spam, frag den Support danach.

## 7. KI-Schlüssel holen

Ohne Schlüssel läuft die Academy auch. Interviews antworten dann aus festen Texten, die Rückmeldung zu eigenen Texten ist aus. Für eine erste Vorführung kann das reichen.

1. Leg in der [Claude Console](https://platform.claude.com) ein Konto an und kauf Guthaben. Lass das automatische Aufladen aus. Dann ist das Guthaben die äußerste Grenze. Es verfällt nach einem Jahr und wird nicht erstattet. ([Bezahlung](https://support.claude.com/en/articles/8977456-how-do-i-pay-for-my-api-usage))
2. Erstell auf der Seite [Workspaces](https://platform.claude.com/settings/workspaces) einen eigenen Workspace, zum Beispiel „Academy“.
3. Öffne ihn, geh zu **Spend limits** und setz bei **Monthly spend limit** einen kleinen Betrag.
4. Wähle auf der Seite [API keys](https://platform.claude.com/settings/keys) diesen Workspace und klicke auf **Create key**. Kopier den Schlüssel gleich in den Passwortmanager.

([Workspaces und Limits](https://support.claude.com/en/articles/9796807-creating-and-managing-workspaces-in-the-claude-console))

Zusätzlich begrenzt das Plugin die Aufrufe pro Person und pro Tag. Das stellst du unter **Academy > Einstellungen** ein.

## 8. Geheimnisse in wp-config.php eintragen

Passwörter und Schlüssel stehen nur in dieser Datei. Schick sie nie per Mail und leg sie nie ins Repo.

1. Geh zu **Dein Paket > Webspace > FTP** und klicke bei WebFTP auf **Einloggen**. ([WebFTP](https://faq.world4you.com/de/articles/4495-was-ist-ftp-und-webftp))
2. Öffne den Ordner `academy` und lade `wp-config.php` herunter. Heb eine unveränderte Kopie auf.
3. Öffne die Datei im Texteditor. Füge den Block unten vor der Zeile ein, die mit „That's all, stop editing“ beginnt. Auf Deutsch lautet sie ähnlich. Fehlt sie, füge ihn vor `require_once ABSPATH . 'wp-settings.php';` ein.
4. Lade die Datei wieder hoch und ersetze die alte.
5. Öffne die Website. Bleibt sie weiß oder zeigt einen Fehler, lade die Kopie wieder hoch und prüfe die Anführungszeichen.

**Nicht bestätigt:** ob WebFTP Dateien direkt im Browser bearbeiten kann. Herunterladen und Hochladen ist beschrieben und reicht.

```php
define( 'ACADEMY_SMTP_HOST', 'smtp.world4you.com' );
define( 'ACADEMY_SMTP_PORT', 587 );
define( 'ACADEMY_SMTP_USER', 'academy@beispiel.at' );
define( 'ACADEMY_SMTP_PASS', 'PASSWORT-DER-MAILBOX' );
define( 'ACADEMY_MAIL_VON', 'academy@beispiel.at' );
define( 'ACADEMY_KI_SCHLUESSEL', 'DEIN-KI-SCHLUESSEL' );
```

Benutzer und Absender müssen dieselbe Adresse sein. Kommt im Passwort ein `'` oder ein `\` vor, wähle lieber ein anderes. Ohne KI lässt du die letzte Zeile weg.

Lösch die heruntergeladenen Kopien danach vom Computer.

## 9. Einrichtung abschließen

Öffne **Academy > Einrichtung**. Die Liste zeigt, was noch fehlt, und sagt dir den nächsten Schritt.

1. Klicke auf **Testmail an mich senden** und prüfe, ob sie ankommt. Schau auch im Spam nach.
2. Klicke unter **Academy > Einstellungen** auf **KI testen**.
3. Fülle „Impressum“ und „Datenschutz“ aus. Alles in eckigen Klammern ist eine Lücke. Die Vorlage ist kein geprüfter Rechtstext. Welche Angaben ins Impressum gehören, erklärt die [WKO](https://www.wko.at/internetrecht/website-impressum).
4. Lass den Slug der beiden Seiten auf `impressum` und `datenschutz`. Nur so bleiben sie trotz Sperre erreichbar.
5. WordPress legt selbst einen Entwurf „Datenschutzerklärung“ an. Leg ihn in den Papierkorb, damit es nur eine Seite gibt.
6. Öffne die Website in einem privaten Fenster. Du solltest nur die Anmeldung sehen.

## 10. Menschen einladen

Öffne **Academy > Einladen**. Trag Name und E-Mail-Adresse ein oder füge mehrere Zeilen in der Form `Vorname Nachname, name@beispiel.at` ein. Pro Durchgang gehen 50.

- **Lernende** nutzen die Academy.
- **Redaktion** darf sie auch verwalten und Seiten bearbeiten.

Jede Person bekommt einen Link und legt ihr Passwort selbst fest. Der Link gilt 7 Tage. Ein normaler Link über „Passwort vergessen“ gilt 24 Stunden.

Klappt eine Mail nicht, bleibt das Konto bestehen. Behebe den Fehler und klicke in der Liste auf **Einladung erneut senden**. Der frühere Link gilt dann nicht mehr.

Lade zuerst dich selbst mit einer zweiten Adresse ein und geh den ganzen Weg einmal durch.

## Aktualisieren

1. Mach eine Sicherung.
2. Bau die ZIP-Dateien neu und lade sie wie in Schritt 5 hoch.
3. Klicke auf **Installiertes durch Hochgeladenes ersetzen**. Lösch das Plugin vorher nicht.
4. Lade die Website neu und mach einen kurzen Test: anmelden, eine Lektion öffnen, ein Interview starten.

Für WordPress selbst reicht **Aktualisierungen** im Menü.

## Sicherung

Du brauchst zwei Teile: die Dateien und die Datenbank.

- **Dateien**: in WebFTP den Ordner `academy` markieren und als ZIP herunterladen. ([Anleitung](https://faq.world4you.com/de/articles/4567-wie-kann-ich-ein-backup-eine-sicherung-meiner-website-mit-wordpress-erstellen))
- **Datenbank**: **Dein Paket > Webspace > Datenbanken**, phpMyAdmin öffnen, **Exportieren**, Format SQL. ([Anleitung](https://faq.world4you.com/de/articles/4501-wie-kann-ich-eine-sicherung-meiner-mysql-datenbank-erzeugen))

Mach das vor jeder Aktualisierung und sonst einmal im Monat. In der Sicherung stehen persönliche Daten, Passwörter und Schlüssel. Bewahr sie verschlüsselt auf.

World4You sichert auch selbst, aber in unregelmäßigen Abständen. Verlass dich nicht nur darauf. Einspielen kannst du diese Sicherungen unter **Dein Paket > Webspace > Backup**. Bei der Datenbank wird dabei zuerst die bestehende gelöscht. ([Backup einspielen](https://faq.world4you.com/de/articles/4481-wie-kann-ich-ein-backup-meiner-website-erstellen-einspielen)) Ein [Test von heise](https://www.heise.de/download/specials/World4you-im-Test-Moderner-Webhoster-aus-Oesterreich-10279922) nennt dafür Kosten von rund 22 Euro je Vorgang. **Nicht bestätigt:** ob das noch gilt. Schau vor dem Klick auf den Preis.

## Auf einen anderen Hoster umziehen

1. Sichere Dateien und Datenbank wie oben.
2. Leg beim neuen Hoster eine leere Datenbank an und spiel die SQL-Datei ein.
3. Lade alle Dateien hoch.
4. Trag in `wp-config.php` die neuen Werte für `DB_NAME`, `DB_USER`, `DB_PASSWORD` und `DB_HOST` ein.
5. Ändert sich die Adresse, setz `siteurl` und `home` neu, wie in Schritt 4.
6. Bleibt das Postfach nicht bei World4You, trag die neuen Maildaten ein.
7. Aktiviere SSL, speichere die Permalinks einmal neu und geh **Academy > Einrichtung** noch einmal durch.
8. Kündige den alten Vertrag erst, wenn alles läuft.

([Umzug laut World4You](https://www.world4you.com/blog/hosting/blogs/wordpress-umziehen))

## Bevor echte Schülerinnen und Schüler hineinkommen

Für eine Vorführung mit Testkonten reicht die gesperrte Seite. Vor dem echten Einsatz kläre diese Punkte. Das ist keine Rechtsberatung.

- **Verantwortung**: Wer betreibt die Academy rechtlich? Diese Stelle gehört ins Impressum und in die Datenschutzerklärung.
- **Rechtstexte**: Sind beide Seiten vollständig, geprüft und veröffentlicht?
- **Alter**: In Österreich können Jugendliche ab dem 14. Geburtstag selbst in Onlinedienste einwilligen. Darunter braucht es die Eltern. ([WKO](https://www.wko.at/datenschutz/eu-dsgvo-einwilligungserklaerung)) Klär mit der Schule, ob sie zusätzlich etwas verlangt.
- **Verträge**: Gibt es Verträge zur Auftragsverarbeitung mit World4You und mit Anthropic?
- **KI und Minderjährige**: Anthropic verlangt Schutzmaßnahmen, einen klaren Hinweis auf die KI und die Einhaltung der Regeln zum Kinder- und Datenschutz. Lies die [Vorgaben](https://support.claude.com/en/articles/9307344-responsible-use-of-anthropic-s-models-guidelines-for-organizations-serving-minors).
- **Eingaben**: Wissen alle, dass sie keine echten Namen oder privaten Dinge in Interviews und Texte schreiben sollen?
- **Bildrechte**: Hast du für jedes Foto und das Logo eine Erlaubnis?
- **Löschen**: Weißt du, wie du ein Konto löschst und Daten exportierst? WordPress hat dafür **Werkzeuge > Personenbezogene Daten exportieren** und **löschen**. Probier beides mit einem Testkonto.
- **Ansprechperson**: Wer antwortet, wenn etwas Verletzendes auftaucht oder jemand Hilfe braucht?
- **Sicherheit**: Hat jedes Administrationskonto ein langes, eigenes Passwort? Sind alte Testkonten gelöscht?
- **Sicherung**: Hast du eine Sicherung schon einmal wieder eingespielt?
- **Kosten**: Sind das Limit in der Console und die Tageslimits im Plugin gesetzt?

## Wenn etwas nicht geht

| Problem | Lösung |
|---|---|
| Weiße Seite nach einer Änderung | `wp-config.php` aus der Kopie zurückspielen. Hilft das nicht, den Ordner `wp-content/plugins/campus-a-academy` umbenennen. |
| Startseite geht, Unterseiten zeigen Fehler 404 | **Einstellungen > Permalinks** öffnen und speichern. |
| Mail: Benutzername oder Passwort abgelehnt | Die ganze Adresse als Benutzer eintragen. Das Passwort in der Mailverwaltung neu setzen. |
| Mail: Server nicht erreichbar | Host und Port prüfen. Danach den Support fragen, ob dein Paket Verbindungen auf Port 587 erlaubt. |
| Mail: Tageslimit erreicht | Bis zum nächsten Tag warten. Das Limit lässt sich laut World4You einmal am Tag in der Mailverwaltung zurücksetzen. |
| Link in der Einladung ist abgelaufen | In **Academy > Einladen** erneut senden. |

# Tests

`php tests/server.php` prüft die Serverseite. Der Test kopiert `website/` in einen eigenen Ordner, startet dort einen Webserver und eine Attrappe der KI und räumt am Ende auf. Die echte KI wird nie angerufen und keine Mail verschickt.

Er braucht PHP mit `curl`, `pdo_mysql` und `proc_open` und eine Datenbank. Vorgabe ist die Datenbank `academy_test` auf `127.0.0.1` mit Benutzer und Passwort `academy_test`. Andere Werte kommen aus `ACADEMY_TEST_DB_HOST`, `ACADEMY_TEST_DB_NAME`, `ACADEMY_TEST_DB_USER` und `ACADEMY_TEST_DB_PASS`. Alle Tabellen bekommen einen eigenen Präfix und werden am Ende gelöscht.

Mit `ACADEMY_TEST_LANGSAM=1` läuft zusätzlich ein Test mit einer KI, die zu lange braucht. Er dauert etwa 45 Sekunden.

## MariaDB starten

Nach `apt-get install mariadb-server`, als root:

```bash
install -d -o mysql /tmp/maria /tmp/maria/data
[ -d /tmp/maria/data/mysql ] || mariadb-install-db --user=mysql --datadir=/tmp/maria/data
setsid nohup mariadbd --user=mysql --datadir=/tmp/maria/data --socket=/tmp/maria/s.sock --pid-file=/tmp/maria/p.pid --port=3306 --bind-address=127.0.0.1 >/tmp/maria/log 2>&1 &
sleep 4
mariadb -S /tmp/maria/s.sock -uroot -e "
  CREATE DATABASE IF NOT EXISTS academy_test CHARACTER SET utf8mb4;
  CREATE USER IF NOT EXISTS academy_test@'127.0.0.1' IDENTIFIED BY 'academy_test';
  GRANT ALL ON academy_test.* TO academy_test@'127.0.0.1';"
```

## Von Hand ansehen

`tests/server/router.php` ersetzt für `php -S` die Regeln aus `.htaccess`:

```bash
php -S 127.0.0.1:8080 -t website tests/server/router.php
```

Fehlt noch ein Modul in `kern/`, hilft `ACADEMY_ENTWICKLUNG=1` davor.

## Im Browser

`node tests/durchlauf.js` geht den ganzen Weg von der Installation über die Einladung bis zur Auswertung eines Interviews, `node tests/demo.js` prüft die Demo und `node tests/interview.js` das Interview mit der 3D-Figur. Alle drei brauchen Playwright mit Chromium. Ein Ordner als Angabe hinter `durchlauf.js` legt dort Bilder aller Seiten in zwei Breiten ab.

## Hochladen

`bash tests/verteilen.sh` prüft `verteilen.sh` als root gegen einen eigenen FTPS-Server (lftp, vsftpd): Einstellungen und Fotos bleiben, andere Websites bleiben unberührt, ohne gültiges Zertifikat geht nichts hinaus.

#!/usr/bin/env bash
# Lädt die Academy verschlüsselt per FTPS auf den Webspace. Läuft in .github/workflows/website.yml.
# Braucht FTP_SERVER, FTP_BENUTZER und FTP_PASSWORT. FTP_ORDNER ist der Ordner aus Sicht dieses Zugangs, Vorgabe /.
# Am Webspace wird nie etwas gelöscht: config.php, INSTALLATIONSCODE.php und app/img/privat/ bleiben, wie sie sind.
set -euo pipefail

: "${FTP_SERVER:?fehlt}" "${FTP_BENUTZER:?fehlt}" "${FTP_PASSWORT:?fehlt}"
ordner="${FTP_ORDNER:-/}"
[[ "$FTP_SERVER" =~ ^[A-Za-z0-9.-]+$ ]] || { echo 'Fehler: FTP_SERVER darf nur der Name des Servers sein, ohne ftp:// und ohne Schrägstrich.' >&2; exit 1; }
[[ "$FTP_BENUTZER" =~ ^[A-Za-z0-9._@+-]+$ ]] || { echo 'Fehler: FTP_BENUTZER enthält ein unerwartetes Zeichen.' >&2; exit 1; }
[[ "$ordner" =~ ^/[A-Za-z0-9._/-]*$ && "$ordner" != *..* ]] || { echo 'Fehler: FTP_ORDNER muss mit / beginnen, zum Beispiel /academy.' >&2; exit 1; }

wurzel="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
bash "$wurzel/bauen.sh"
arbeit="$(mktemp -d)"
trap 'rm -rf "$arbeit"' EXIT
unzip -q "$wurzel/dist/campus-a-academy.zip" -d "$arbeit/web"
cd "$arbeit/web"
if [ -e config.php ] || [ -e app/img/privat ]; then
	echo 'Fehler: Das Paket enthält private Dateien. Nichts hochgeladen.' >&2
	exit 1
fi

export LFTP_PASSWORD="$FTP_PASSWORT"
ftp() {
	lftp -c "
		set cmd:fail-exit yes
		set ftp:ssl-force yes
		set ftp:ssl-protect-data yes
		set ssl:verify-certificate yes
		${FTP_TEST_CA:+set ssl:ca-file $FTP_TEST_CA}
		set ftp:list-options -a
		set net:max-retries 3
		set net:timeout 30
		set xfer:use-temp-file yes
		open --user $FTP_BENUTZER --env-password -p ${FTP_PORT:-21} ftp://$FTP_SERVER
		$1"
}

# Nur ein leerer Ordner oder eine vorhandene Academy ist ein gültiges Ziel. So trifft ein falscher Zugang nie eine andere Website.
# Versteckte Dateien wie .well-known legt der Hoster selbst an, nur .htaccess gehört zu einer Website.
da="$(ftp "cd $ordner; cls -1a")" || { echo 'Fehler: Keine sichere Verbindung zum Ordner. Prüf Server, Benutzer, Passwort und FTP_ORDNER.' >&2; exit 1; }
da="$(sed -E 's#/$##; s#^\./##' <<<"$da" | grep -vE '^$|^\.' || true)$(grep -x '\.htaccess' <<<"$da" || true)"
if [ -n "$da" ] && ! ftp "cd $ordner; cls -1 kern/start.php daten/rollen.php app/academy.js" >/dev/null 2>&1; then
	echo 'Fehler: Im Zielordner liegt etwas anderes als die Academy. Nichts hochgeladen. Nimm einen leeren Ordner oder prüf FTP_ORDNER.' >&2
	exit 1
fi

# start.php und index.php kommen zuletzt, damit sie keine Module laden, die noch fehlen.
ftp "cd $ordner
	mirror --reverse --transfer-all --no-perms --parallel=2 --exclude ^kern/start\\.php\$ --exclude ^index\\.php\$ . .
	put -O kern kern/start.php
	put index.php"
echo 'Fertig: Die Academy am Webspace ist aktuell.'

#!/usr/bin/env bash
# Baut dist/campus-a-academy.zip. Der Inhalt gehört direkt in den Ordner auf dem Webspace.
# Aufruf: ./bauen.sh [--privat]
set -euo pipefail

privat=0
case "${1:-}" in
	'') ;;
	--privat) privat=1 ;;
	*) echo "Aufruf: $0 [--privat]" >&2; exit 2 ;;
esac

wurzel="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ziel="$wurzel/dist/campus-a-academy.zip"
command -v zip >/dev/null || { echo 'Das Programm zip fehlt.' >&2; exit 1; }

arbeit="$(mktemp -d)"
trap 'rm -rf "$arbeit"' EXIT
mkdir -p "$wurzel/dist"
rm -f "$ziel"

fehlt=''
for datei in .htaccess index.php app/academy.js app/academy.css app/seiten.css app/dienst-server.js \
	kern/{start,db,schema,sitzung,zugang,stand,ki,trainer,abgabe,datenschutz,rahmen,app,mail,verwaltung,installieren}.php \
	kern/fremd/phpmailer/{PHPMailer,SMTP,Exception}.php; do
	[ -f "$wurzel/website/$datei" ] || fehlt="$fehlt $datei"
done
[ -z "$fehlt" ] || { echo "Fehler: In website/ fehlt:$fehlt. Kein ZIP gebaut." >&2; exit 1; }

cp -R "$wurzel/website" "$arbeit/web"
cd "$arbeit/web"

# Zugangsdaten und Reste einer Installation dürfen nie hinein.
rm -f config.php config-neu-*.php kern/INSTALLATIONSCODE.php

bilder=0
[ ! -d app/img/privat ] || bilder="$(find app/img/privat -type f ! -name '.*' | wc -l | tr -d ' ')"
if [ "$privat" = 0 ]; then
	rm -rf app/img/privat
	[ "$bilder" = 0 ] || echo "Hinweis: $bilder private Bilder sind nicht im ZIP. Mit --privat kommen sie dazu."
elif [ "$bilder" != 0 ]; then
	echo "Achtung: Das ZIP enthält $bilder private Bilder. Gib es nicht öffentlich weiter."
else
	echo 'Hinweis: Es gibt keine privaten Bilder.'
fi

# Entwicklungsdateien entfernen
find . -mindepth 1 \( \( -name '.*' ! -name .htaccess \) -o -name node_modules -o -name tests -o -name '*.log' -o -name '*.map' \
	-o -name '*~' -o -name '*.bak' -o -name '*.orig' -o -name '*.sql' -o -name '*.zip' -o -name package.json -o -name package-lock.json \
	-o -name composer.json -o -name composer.lock \) -prune -exec rm -rf {} +

if command -v php >/dev/null; then
	while IFS= read -r -d '' datei; do
		php -l "$datei" >/dev/null || { echo "Fehler: $datei hat einen Syntaxfehler. Kein ZIP gebaut." >&2; exit 1; }
	done < <(find . -name '*.php' -print0)
fi

zip -q -r -X "$ziel" .
echo "Fertig: dist/campus-a-academy.zip ($(du -h "$ziel" | cut -f1 | tr -d ' '))"

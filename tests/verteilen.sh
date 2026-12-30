#!/usr/bin/env bash
# Prüft verteilen.sh gegen einen eigenen FTPS-Server. Aufruf als root: bash tests/verteilen.sh
# Braucht lftp, vsftpd, openssl und zip. Port 8121 muss frei sein.
set -uo pipefail
wurzel="$(cd "$(dirname "$0")/.." && pwd)"
t="$(mktemp -d)"
chmod 755 "$t"
nutzer="w4ytest$$"
useradd -M -d "$t/web" -s /bin/bash "$nutzer"
echo "$nutzer:geheim, \"mit\" \$zeichen" | chpasswd
trap 'kill "$pid" 2>/dev/null; userdel "$nutzer"; rm -rf "$t"' EXIT
mkdir -p "$t/web" "$t/leer"
openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj /CN=localhost -addext subjectAltName=DNS:localhost -keyout "$t/k.pem" -out "$t/c.pem" 2>/dev/null
cat >"$t/conf" <<K
listen=YES
listen_port=8121
background=NO
anonymous_enable=NO
local_enable=YES
write_enable=YES
local_umask=022
chroot_local_user=YES
allow_writeable_chroot=YES
secure_chroot_dir=$t/leer
ssl_enable=YES
force_local_logins_ssl=YES
force_local_data_ssl=YES
require_ssl_reuse=NO
ssl_ciphers=HIGH
rsa_cert_file=$t/c.pem
rsa_private_key_file=$t/k.pem
pasv_min_port=8122
pasv_max_port=8140
seccomp_sandbox=NO
K
vsftpd "$t/conf" &
pid=$!
sleep 1
export FTP_SERVER=localhost FTP_PORT=8121 FTP_BENUTZER="$nutzer" FTP_PASSWORT='geheim, "mit" $zeichen' FTP_TEST_CA="$t/c.pem"
schlecht=0
pruefe() { if eval "$2"; then echo "ok     $1"; else echo "FEHLER $1"; schlecht=1; fi; }
lade() { bash "$wurzel/verteilen.sh" >"$t/log" 2>&1; }
neu() { rm -rf "$t/web"; mkdir "$t/web"; chown -R "$nutzer" "$t/web"; }

neu
pruefe 'Leerer Ordner bekommt die ganze Academy' 'lade && unzip -q "$wurzel/dist/campus-a-academy.zip" -d "$t/soll" && diff -r "$t/soll" "$t/web"'
mkdir -p "$t/web/app/img/privat"
echo geheim >"$t/web/config.php"; echo code >"$t/web/kern/INSTALLATIONSCODE.php"; echo foto >"$t/web/app/img/privat/a.jpg"
echo alt >"$t/web/kern/start.php"; echo alt >"$t/web/app/academy.js"; touch -d 2099-01-01 "$t/web/app/academy.js"
chown -R "$nutzer" "$t/web"
pruefe 'Update ersetzt Altes' 'lade && cmp "$t/soll/kern/start.php" "$t/web/kern/start.php" && cmp "$t/soll/app/academy.js" "$t/web/app/academy.js"'
pruefe 'Einstellungen, Code und Fotos bleiben' '[ "$(cat "$t/web/config.php" "$t/web/kern/INSTALLATIONSCODE.php" "$t/web/app/img/privat/a.jpg" | tr "\n" " ")" = "geheim code foto " ]'
pruefe 'Keine Reste der Übertragung' '[ -z "$(find "$t/web" -name ".in.*")" ]'
neu; echo andere >"$t/web/index.php"
pruefe 'Andere Website bleibt unberührt' '! lade && grep -q "etwas anderes" "$t/log" && [ "$(ls -A "$t/web")" = index.php ] && [ "$(cat "$t/web/index.php")" = andere ]'
neu; mkdir "$t/web/.well-known"
pruefe 'Ordner des Hosters stören nicht' 'lade && [ -f "$t/web/index.php" ]'
neu; echo x >"$t/web/.htaccess"
pruefe 'Auch versteckte Dateien zählen als belegt' '! lade && [ "$(cat "$t/web/.htaccess")" = x ]'
neu
pruefe 'Falsches Passwort' '! FTP_PASSWORT=falsch lade && [ -z "$(ls -A "$t/web")" ] && ! grep -q falsch "$t/log"'
pruefe 'Unbekanntes Zertifikat wird abgelehnt' '! FTP_TEST_CA= lade && [ -z "$(ls -A "$t/web")" ]'
pruefe 'Unterordner' 'mkdir "$t/web/academy" && chown "$nutzer" "$t/web/academy" && FTP_ORDNER=/academy lade && [ -f "$t/web/academy/index.php" ] && [ "$(ls -A "$t/web")" = academy ]'
pruefe 'Falscher Ordner' '! FTP_ORDNER=/gibtesnicht lade && grep -q "FTP_ORDNER" "$t/log"'
[ "$schlecht" = 0 ] || tail -20 "$t/log"
exit "$schlecht"

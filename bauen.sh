#!/usr/bin/env bash
# Baut die ZIP-Dateien für Plugin und Theme nach dist/.
# Aufruf: ./bauen.sh [--privat]
set -euo pipefail

privat=0
case "${1:-}" in
	'') ;;
	--privat) privat=1 ;;
	*) echo "Aufruf: $0 [--privat]" >&2; exit 2 ;;
esac

wurzel="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
name=campus-a-academy
command -v zip >/dev/null || { echo 'Das Programm zip fehlt.' >&2; exit 1; }

arbeit="$(mktemp -d)"
trap 'rm -rf "$arbeit"' EXIT
mkdir -p "$wurzel/dist"
fehler=0

# baue <plugin|theme> <Titel> <Datei, die es geben muss>
baue() {
	local art="$1" titel="$2" pflicht="$3" quelle="$wurzel/$1/$name" ziel="$wurzel/dist/$name-$1.zip" bilder
	rm -f "$ziel"
	if [ ! -f "$quelle/$pflicht" ]; then
		echo "Fehler: $art/$name/$pflicht fehlt, kein ZIP gebaut." >&2
		fehler=1
		return
	fi

	mkdir -p "$arbeit/$art"
	cp -R "$quelle" "$arbeit/$art/$name"
	bilder="$(find "$quelle" -type d -name privat -exec find {} -type f \; | wc -l | tr -d ' ')"
	if [ "$privat" = 0 ]; then
		find "$arbeit/$art/$name" -type d -name privat -prune -exec rm -rf {} +
		[ "$bilder" = 0 ] || echo "Hinweis: $bilder private Dateien im $titel sind nicht im ZIP. Mit --privat kommen sie dazu."
	elif [ "$bilder" != 0 ]; then
		echo "Achtung: Das ZIP für das $titel enthält $bilder private Dateien. Gib es nicht öffentlich weiter."
	else
		echo "Hinweis: Im $titel gibt es keine privaten Dateien."
	fi

	# Entwicklungsdateien entfernen
	find "$arbeit/$art/$name" -mindepth 1 \( -name '.*' -o -name node_modules -o -name tests -o -name '*.log' -o -name '*.md' \
		-o -name '*.map' -o -name '*~' -o -name '*.bak' -o -name '*.orig' -o -name package.json -o -name package-lock.json \
		-o -name composer.json -o -name composer.lock \) -prune -exec rm -rf {} +

	if command -v php >/dev/null; then
		while IFS= read -r -d '' datei; do
			php -l "$datei" >/dev/null || { echo "Fehler: Das $titel hat einen Syntaxfehler, kein ZIP gebaut." >&2; fehler=1; return; }
		done < <(find "$arbeit/$art/$name" -name '*.php' -print0)
	fi

	(cd "$arbeit/$art" && zip -q -r -X "$ziel" "$name")
	echo "Fertig: dist/$name-$art.zip ($(du -h "$ziel" | cut -f1 | tr -d ' '))"
}

baue plugin Plugin "$name.php"
baue theme Theme style.css
exit "$fehler"

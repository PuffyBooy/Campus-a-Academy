<?php
/**
 * Baut die Demo ohne Server nach _site/.
 * Aufruf: php demo/bauen.php
 * DEMO_PFAD ist der Ordner der Demo in der Adresse, Vorgabe /Campus-a-Academy. Nur 404.html braucht ihn.
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}

define( 'ACADEMY', 'demo' ); // Öffnet die Dateien in website/daten/.
define( 'WURZEL', dirname( __DIR__ ) . '/' );
define( 'ZIEL', WURZEL . '_site/' );

set_error_handler(
	static function ( int $art, string $text, string $datei, int $zeile ): never {
		throw new ErrorException( $text, 0, $art, $datei, $zeile );
	}
);

function leeren( string $ordner ): void {
	$dateien = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $ordner, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $dateien as $d ) {
		$d->isDir() && ! $d->isLink() ? rmdir( $d->getPathname() ) : unlink( $d->getPathname() );
	}
}

function kopieren( string $von, string $nach ): void {
	is_dir( dirname( ZIEL . $nach ) ) || mkdir( dirname( ZIEL . $nach ), 0755, true );
	copy( $von, ZIEL . $nach );
}

/** Kopiert die App. Private Bilder, versteckte Dateien und der Dienst für den Server bleiben draußen. */
function app_kopieren(): void {
	$app     = WURZEL . 'website/app/';
	$erlaubt = array( 'js', 'css', 'svg', 'png', 'jpg', 'jpeg', 'webp', 'ttf', 'woff2', 'txt' );
	$dateien = new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator( $app, FilesystemIterator::SKIP_DOTS ),
		static fn( SplFileInfo $d ) => ! $d->isLink() && ! in_array( $d->getFilename(), array( 'privat', 'dienst-server.js' ), true )
			&& '.' !== $d->getFilename()[0] && ( $d->isDir() || in_array( strtolower( $d->getExtension() ), $erlaubt, true ) )
	);
	foreach ( new RecursiveIteratorIterator( $dateien ) as $d ) {
		kopieren( $d->getPathname(), 'app/' . substr( $d->getPathname(), strlen( $app ) ) );
	}
}

/** Kopiert das Interview mit der 3D-Figur nach interview/. Es ist eine eigene Seite und hängt nicht an der App. */
function interview_kopieren(): void {
	$von = __DIR__ . '/interview/';
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $von, FilesystemIterator::SKIP_DOTS ) ) as $d ) {
		if ( ! $d->isLink() && '.' !== $d->getFilename()[0] && 'md' !== $d->getExtension() ) {
			kopieren( $d->getPathname(), 'interview/' . substr( $d->getPathname(), strlen( $von ) ) );
		}
	}
}

function e( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

/** JSON, das aus einem script-Element nicht ausbrechen kann. */
function json( mixed $wert ): string {
	return json_encode( $wert, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
}

/** Adresse mit Prüfsumme, damit der Browser nach einem Update nichts Altes zeigt. */
function adresse( string $pfad ): string {
	return $pfad . '?v=' . hash_file( 'crc32b', ZIEL . $pfad );
}

is_dir( ZIEL ) || mkdir( ZIEL, 0755, true );
leeren( ZIEL );
app_kopieren();
interview_kopieren();
kopieren( __DIR__ . '/dienst-demo.js', 'dienst-demo.js' );
kopieren( __DIR__ . '/demo.css', 'demo.css' );

$rollen      = require WURZEL . 'website/daten/rollen.php';
$oeffentlich = array_flip( array( 'id', 'name', 'amt', 'art', 'stufe', 'ini', 'lage', 'akte', 'ziel', 'start' ) );
$academy     = array(
	'modus'     => 'demo',
	'basis'     => 'app/',
	'bilder'    => false,
	'maxfragen' => 8,
	'rollen'    => array_map( static fn( $r ) => array_intersect_key( $r, $oeffentlich ), $rollen ),
	'aufgaben'  => require WURZEL . 'website/daten/aufgaben.php',
	'auftrag'   => array_diff_key( require WURZEL . 'website/daten/auftrag.php', array( 'kriterien' => 1 ) ),
	'abgabe'    => null, // Kommt wie stand aus dienst-demo.js.
	'stand'     => null, // dienst-demo.js setzt hier den Stand aus dem Browser ein.
	'ki'        => false,
	'api'       => '',
	'token'     => '',
	'nutzer'    => null,
);
// Nur für dienst-demo.js. In der App selbst dürfen Geheimnisse nicht stehen.
$texte = array();
foreach ( $rollen as $r ) {
	$texte[ $r['id'] ] = array( 'geheim' => $r['geheim'], 'off' => $r['off'] );
}

$pfad = rtrim( false === getenv( 'DEMO_PFAD' ) ? '/Campus-a-Academy' : getenv( 'DEMO_PFAD' ), '/' ) . '/';

foreach ( array( 'index', '404' ) as $seite ) {
	ob_start();
	require __DIR__ . "/$seite.php";
	file_put_contents( ZIEL . "$seite.html", ob_get_clean() );
}
file_put_contents( ZIEL . 'robots.txt', "User-agent: *\nDisallow: /\n" );
file_put_contents( ZIEL . '.nojekyll', '' );

echo "Demo gebaut: _site/\n";

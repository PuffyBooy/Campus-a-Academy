<?php
/**
 * Baut die Demo ohne Server nach _site/.
 * Aufruf: php demo/bauen.php
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}

define( 'ACADEMY_DEMO_BAU', true );
define( 'ABSPATH', __DIR__ . '/' ); // Öffnet inc/daten.php, damit die Liste der öffentlichen Felder nur dort steht.
define( 'ACADEMY_WURZEL', dirname( __DIR__ ) . '/' );
define( 'ACADEMY_PFAD', ACADEMY_WURZEL . 'plugin/campus-a-academy/' );
define( 'ACADEMY_ZIEL', ACADEMY_WURZEL . '_site/' );

set_error_handler(
	static function ( int $art, string $text, string $datei, int $zeile ): never {
		throw new ErrorException( $text, 0, $art, $datei, $zeile );
	}
);

require ACADEMY_PFAD . 'inc/daten.php';

function leeren( string $ordner ): void {
	if ( ! is_dir( $ordner ) ) {
		return;
	}
	$dateien = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $ordner, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $dateien as $d ) {
		$d->isDir() && ! $d->isLink() ? rmdir( $d->getPathname() ) : unlink( $d->getPathname() );
	}
}

function kopieren( string $von, string $nach ): void {
	if ( ! is_dir( dirname( ACADEMY_ZIEL . $nach ) ) ) {
		mkdir( dirname( ACADEMY_ZIEL . $nach ), 0755, true );
	}
	copy( ACADEMY_WURZEL . $von, ACADEMY_ZIEL . $nach );
}

/** Kopiert die App. Private Bilder, versteckte Dateien und der WordPress-Dienst bleiben draußen. */
function app_kopieren(): void {
	$erlaubt = array( 'js', 'css', 'svg', 'png', 'jpg', 'jpeg', 'webp' );
	$ordner  = new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator( ACADEMY_PFAD . 'app', FilesystemIterator::SKIP_DOTS ),
		static fn( SplFileInfo $d ) => ! $d->isLink() && 'privat' !== $d->getFilename() && 'dienst-wp.js' !== $d->getFilename()
			&& '.' !== $d->getFilename()[0] && ( $d->isDir() || in_array( strtolower( $d->getExtension() ), $erlaubt, true ) )
	);
	foreach ( new RecursiveIteratorIterator( $ordner ) as $d ) {
		$pfad = substr( $d->getPathname(), strlen( ACADEMY_WURZEL ) );
		kopieren( $pfad, 'app/' . substr( $d->getPathname(), strlen( ACADEMY_PFAD . 'app/' ) ) );
	}
}

/** JSON, das in einem script-Element nicht ausbrechen kann. */
function json( mixed $wert ): string {
	return json_encode( $wert, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
}

/** Adresse mit Prüfsumme, damit der Browser nach einem Update nichts Altes zeigt. */
function adresse( string $pfad ): string {
	return $pfad . '?v=' . hash_file( 'crc32b', ACADEMY_ZIEL . $pfad );
}

is_dir( ACADEMY_ZIEL ) || mkdir( ACADEMY_ZIEL, 0755, true );
leeren( ACADEMY_ZIEL );

app_kopieren();
kopieren( 'demo/dienst-demo.js', 'dienst-demo.js' );
kopieren( 'demo/demo.css', 'demo.css' );
kopieren( 'theme/campus-a-academy/style.css', 'theme/style.css' );
kopieren( 'theme/campus-a-academy/assets/lusitana-700.ttf', 'theme/assets/lusitana-700.ttf' );

$academy = array(
	'modus'     => 'demo',
	'basis'     => 'app/',
	'bilder'    => false,
	'maxfragen' => 8,
	'rollen'    => academy_rollen_oeffentlich(),
	'aufgaben'  => academy_aufgaben(),
	'stand'     => null,
	'ki'        => false,
	'rest'      => '',
	'nonce'     => '',
	'nutzer'    => array( 'name' => '' ),
);
$texte   = array();
foreach ( academy_rollen() as $r ) {
	$texte[ $r['id'] ] = array(
		'geheim' => $r['geheim'],
		'off'    => $r['off'],
	);
}

$skripte = array( 'app/kurse.js', 'app/faelle.js', 'app/regeln.js', 'dienst-demo.js', 'app/academy.js' );

foreach ( array( 'index', '404' ) as $seite ) {
	ob_start();
	require __DIR__ . "/$seite.php";
	file_put_contents( ACADEMY_ZIEL . "$seite.html", ob_get_clean() );
}
file_put_contents( ACADEMY_ZIEL . 'robots.txt', "User-agent: *\nDisallow: /\n" );
file_put_contents( ACADEMY_ZIEL . '.nojekyll', '' );

echo "Demo gebaut: _site/\n";

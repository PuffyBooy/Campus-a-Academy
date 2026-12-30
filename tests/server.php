<?php
/**
 * Tests der Serverseite: php tests/server.php
 * Was sie brauchen, steht in tests/README.md. Mit ACADEMY_TEST_ALLES=1 erscheinen auch die bestandenen.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
error_reporting( E_ALL );
const PASSWORT = 'probe-Passwort-1';
require __DIR__ . '/server/hilfen.php';

$ordner = sys_get_temp_dir() . '/academy-test-' . bin2hex( random_bytes( 5 ) );
$web    = "$ordner/web";
$log    = "$ordner/php.log";
register_shutdown_function(
	function () use ( $ordner ) {
		foreach ( $GLOBALS['test']['prozesse'] as $p ) {
			proc_terminate( $p );
			proc_close( $p );
		}
		if ( function_exists( 'academy_db' ) ) {
			$db = academy_db();
			$db->exec( 'SET FOREIGN_KEY_CHECKS = 0' );
			foreach ( $db->query( "SHOW TABLES LIKE '" . str_replace( '_', '\_', trim( academy_t( '' ), '`' ) ) . "%'" )->fetchAll( PDO::FETCH_COLUMN ) as $t ) {
				$db->exec( "DROP TABLE `$t`" );
			}
		}
		loesche( $ordner );
	}
);

try {
	kopiere( dirname( __DIR__ ) . '/website', $web );
	@unlink( "$web/config.php" );
	// Mails landen in einer Datei statt im Netz.
	file_put_contents( "$web/kern/mail.php", '<?php defined( "ACADEMY" ) || exit; function academy_mail( $an, $betreff, $ueberschrift, array $absaetze, $knopf_text = "", $knopf_url = "" ): bool { usleep( 300000 ); file_put_contents( ' . var_export( "$ordner/mails.txt", true ) . ', json_encode( compact( "an", "betreff", "absaetze", "knopf_url" ) ) . "\n", FILE_APPEND | LOCK_EX ); return true; }' );
	foreach ( array(
		'rahmen'       => 'function academy_seite( $titel, $html, $opt = array() ) { http_response_code( $opt["status"] ?? 200 ); $m = ""; foreach ( academy_meldungen() as $x ) $m .= "<p class=\"meldung $x[art]\">" . e( $x["text"] ) . "</p>"; echo "<!doctype html><title>", e( $titel ), "</title>", $m, $html; }',
		'app'          => 'academy_route( "GET", "/", function () { academy_seite( "Start", "<h1>Start</h1><script nonce=\"" . academy_nonce() . "\"></script>" ); } );',
		'verwaltung'   => '',
		'installieren' => 'academy_route( "GET", "/installieren", function () { echo "INSTALLATION ", academy_token(); }, "offen" ); academy_route( "POST", "/installieren", function () { academy_meldung( "geschafft" ); academy_weiter( "/installieren" ); }, "offen" );',
	) as $teil => $code ) {
		if ( ! is_file( "$web/kern/$teil.php" ) ) {
			echo "HINWEIS kern/$teil.php fehlt noch und wird durch einen Platzhalter ersetzt.\n";
			file_put_contents( "$web/kern/$teil.php", '<?php defined( "ACADEMY" ) || exit; ' . $code );
		}
	}
	// Eine Adresse nur für Tests, die alle Rechte und eine Panne zeigt.
	file_put_contents( "$web/kern/app.php", '
academy_route( "GET", "/test/verwalten", function () { academy_json( academy_ich() ); }, "verwalten" );
academy_route( "GET", "/test/leiten", function () { academy_json( academy_ki_testen() ); }, "leiten" );
academy_route( "GET", "/test/panne", function () { echo "halbe Seite"; throw new RuntimeException( "Geheime Einzelheit" ); }, "offen" );
academy_route( "POST", "/api/panne", function () { academy_db()->query( "SELECT * FROM gibtsnicht" ); }, "lernen" );
academy_route( "GET", "/test/weiter", function () { academy_weiter( $_GET["z"] ?? "" ); }, "offen" );
', FILE_APPEND );

	$ki_port = freier_port();
	$port    = freier_port();
	$basis   = "http://127.0.0.1:$port";
	$config  = array(
		'db'            => array(
			'host'    => getenv( 'ACADEMY_TEST_DB_HOST' ) ?: '127.0.0.1',
			'name'    => getenv( 'ACADEMY_TEST_DB_NAME' ) ?: 'academy_test',
			'user'    => getenv( 'ACADEMY_TEST_DB_USER' ) ?: 'academy_test',
			'pass'    => getenv( 'ACADEMY_TEST_DB_PASS' ) ?: 'academy_test',
			'praefix' => 't' . bin2hex( random_bytes( 4 ) ) . '_',
		),
		'adresse'       => $basis,
		'geheim'        => bin2hex( random_bytes( 32 ) ),
		'ki_schluessel' => 'test-schluessel-geheim',
		'ki_url'        => "http://127.0.0.1:$ki_port/v1/messages",
	);
	$umgebung = fn( array $anders = array() ) => array( 'TEST_CONFIG' => json_encode( array_replace_recursive( $config, $anders ) ) );
	$roh      = '<?php return json_decode( getenv( "TEST_CONFIG" ), true );';

	require __DIR__ . '/server/installation.php';

	file_put_contents( "$web/config.php", $roh );
	putenv( 'TEST_CONFIG=' . $umgebung()['TEST_CONFIG'] );
	define( 'ACADEMY', 'test' );
	require "$web/kern/start.php";
	academy_schema_anlegen();
	academy_schema_anlegen();
	pruefe( 'Tabellen lassen sich zweimal anlegen', academy_option( 'schema' ), ACADEMY_SCHEMA );
	foreach ( array( 'kommentare', 'fassungen', 'abgaben' ) as $tabelle ) {
		academy_db()->exec( 'DROP TABLE ' . academy_t( $tabelle ) );
	}
	academy_option_setzen( 'schema', 1 );
	academy_schema_pruefen();
	pruefe( 'Update von Schema 1 legt die neuen Tabellen an', array( academy_option( 'schema' ), (int) academy_db()->query( 'SELECT COUNT(*) FROM ' . academy_t( 'kommentare' ) )->fetchColumn() ), array( ACADEMY_SCHEMA, 0 ) );
	pruefe( 'Alle Tabellen verwenden InnoDB', academy_db()->query( "SELECT DISTINCT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE '{$config['db']['praefix']}%'" )->fetchAll( PDO::FETCH_COLUMN ), array( 'InnoDB' ) );

	$fall = "$ordner/fall.txt";
	$anf  = "$ordner/anfragen.txt";
	file_put_contents( $fall, 'gut' );
	file_put_contents( $anf, '' );
	starte( $ki_port, $ordner, __DIR__ . '/server/ki-attrappe.php', array( 'ATTRAPPE_FALL' => $fall, 'ATTRAPPE_LOG' => $anf ), "$ordner/ki.log" );
	starte( $port, $web, __DIR__ . '/server/router.php', $umgebung(), $log );

	$konten = array();
	foreach ( array( 'anna' => 'lernende', 'bert' => 'lernende', 'rita' => 'redaktion', 'lea' => 'leitung' ) as $name => $rolle ) {
		$konten[ $name ] = academy_konto_anlegen( ucfirst( $name ), "$name@example.test", $rolle, PASSWORT );
	}

	require __DIR__ . '/server/konten.php';
	require __DIR__ . '/server/abgabe.php';
	require __DIR__ . '/server/lernen.php';

	$pannen = preg_grep( '/PHP (Warning|Notice|Deprecated|Fatal|Parse)|Academy: /', file( $log ) );
	$pannen = array_filter( $pannen, fn( $z ) => ! str_contains( $z, 'Geheime Einzelheit' ) && ! str_contains( $z, 'Es fehlt die Datei kern/stand.php' ) && ! str_contains( $z, 'Datenbankfehler 42S02 1146' ) );
	pruefe( 'Keine Warnungen im Protokoll', array_values( $pannen ), array() );
	pruefe( 'Protokoll ohne Schlüssel und Texte', (bool) preg_match( '/test-schluessel|Oma|probe-Passwort/', file_get_contents( $log ) ), false );
} catch ( Throwable $f ) {
	pruefe( "Abbruch: $f", false );
}

printf( "%d bestanden, %d fehlgeschlagen\n", $GLOBALS['test']['gut'], $GLOBALS['test']['schlecht'] );
exit( $GLOBALS['test']['schlecht'] ? 1 : 0 );

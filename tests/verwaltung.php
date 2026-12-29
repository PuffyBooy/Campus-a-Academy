<?php
/**
 * Tests für Installation, Mailversand und Verwaltung: php tests/verwaltung.php
 * Braucht dasselbe wie tests/server.php. Mails gehen nur an einen eigenen Server auf diesem Rechner.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
error_reporting( E_ALL );
const PASSWORT     = 'probe-Passwort-1';
const POSTFACH     = 'academy@example.test';
const MAILPASSWORT = "Mail'pass\\wort <?php ?> ü";
const SCHLUESSEL   = 'sk-ant-test-0123456789abcdef';
require __DIR__ . '/server/hilfen.php';

$ordner  = sys_get_temp_dir() . '/academy-verwaltung-' . bin2hex( random_bytes( 5 ) );
$web     = "$ordner/web";
$log     = "$ordner/php.log";
$praefix = 'v' . bin2hex( random_bytes( 4 ) ) . '_';
$zugang  = array(
	'db_host' => getenv( 'ACADEMY_TEST_DB_HOST' ) ?: '127.0.0.1',
	'db_name' => getenv( 'ACADEMY_TEST_DB_NAME' ) ?: 'academy_test',
	'db_user' => getenv( 'ACADEMY_TEST_DB_USER' ) ?: 'academy_test',
	'db_pass' => getenv( 'ACADEMY_TEST_DB_PASS' ) ?: 'academy_test',
);
$db      = new PDO( "mysql:host={$zugang['db_host']};dbname={$zugang['db_name']};charset=utf8mb4", $zugang['db_user'], $zugang['db_pass'], array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC ) );

register_shutdown_function(
	function () use ( $ordner, $db, $praefix ) {
		foreach ( $GLOBALS['test']['prozesse'] as $p ) {
			proc_terminate( $p );
			proc_close( $p );
		}
		$db->exec( 'SET FOREIGN_KEY_CHECKS = 0' );
		foreach ( $db->query( "SHOW TABLES LIKE '" . str_replace( '_', '\_', $praefix ) . "%'" )->fetchAll( PDO::FETCH_COLUMN ) as $t ) {
			$db->exec( "DROP TABLE `$t`" );
		}
		loesche( $ordner );
	}
);

// ---------- Mailserver mit STARTTLS und Anmeldung ----------

const MAILSERVER = <<<'SERVER'
<?php
[, $ordner, $benutzer, $passwort] = $argv;
$s = stream_socket_server('tcp://127.0.0.1:0', $no, $str, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, stream_context_create(['ssl' => ['local_cert' => "$ordner/server.pem"]]));
file_put_contents("$ordner/port.neu", substr(strrchr(stream_socket_get_name($s, false), ':'), 1));
rename("$ordner/port.neu", "$ordner/port");
$nr = 0;
while ($c = @stream_socket_accept($s, 300)) {
	stream_set_timeout($c, 10);
	$tls = $auth = false; $von = ''; $an = [];
	$sag = fn($t) => @fwrite($c, "$t\r\n");
	file_put_contents("$ordner/verbindungen", '.', FILE_APPEND);
	$sag('220 localhost Test');
	while (($z = fgets($c)) !== false) {
		$z = rtrim($z, "\r\n"); $b = strtoupper(substr($z, 0, 4));
		if ($b === 'EHLO' || $b === 'HELO') { $sag('250-localhost'); if (!$tls) $sag('250-STARTTLS'); $sag('250-8BITMIME'); $sag('250 AUTH LOGIN PLAIN'); }
		elseif ($b === 'STAR') { $sag('220 los'); if (!@stream_socket_enable_crypto($c, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) break; $tls = true; }
		elseif ($b === 'AUTH') {
			if (!$tls) { $sag('538 erst verschluesseln'); continue; }
			if (stripos($z, 'AUTH PLAIN') === 0) {
				$d = trim(substr($z, 10)); if ($d === '') { $sag('334 '); $d = trim(fgets($c)); }
				[, $u, $p] = explode("\0", base64_decode($d)) + ['', '', ''];
			} else {
				$sag('334 VXNlcm5hbWU6'); $u = base64_decode(trim(fgets($c)));
				$sag('334 UGFzc3dvcmQ6'); $p = base64_decode(trim(fgets($c)));
			}
			$auth = $u === $benutzer && $p === $passwort;
			$sag($auth ? '235 ok' : "535 Falsche Daten fuer $u");
		}
		elseif ($b === 'MAIL') { if (!$auth) { $sag('530 erst anmelden'); continue; } $von = $z; $an = []; $sag('250 ok'); }
		elseif ($b === 'RCPT') { if (str_contains($z, 'abgelehnt@')) $sag('550 Daily SMTP quota reached'); else { $an[] = $z; $sag('250 ok'); } }
		elseif ($b === 'DATA') {
			$sag('354 los'); $m = '';
			while (($l = fgets($c)) !== false && rtrim($l, "\r\n") !== '.') $m .= str_starts_with($l, '..') ? substr($l, 1) : $l;
			file_put_contents(sprintf('%s/mail-%03d.json', $ordner, ++$nr), json_encode(['tls' => $tls, 'auth' => $auth, 'von' => $von, 'an' => $an, 'roh' => base64_encode($m)]));
			$sag('250 ok');
		}
		elseif ($b === 'QUIT') { $sag('221 tschuess'); break; }
		else $sag('250 ok');
	}
	fclose($c);
}
SERVER;

/** Startet den Mailserver und liefert seinen Port. Das Zertifikat gilt nur für localhost. */
function mailserver( string $ordner ): int {
	$cnf = "$ordner/openssl.cnf";
	file_put_contents( $cnf, "[req]\ndistinguished_name=dn\n[dn]\n[v3]\nsubjectAltName=DNS:localhost\nbasicConstraints=CA:TRUE\n" );
	$opt = array( 'config' => $cnf, 'x509_extensions' => 'v3', 'digest_alg' => 'sha256' );
	$pk  = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
	$crt = openssl_csr_sign( openssl_csr_new( array( 'commonName' => 'localhost' ), $pk, $opt ), null, $pk, 2, $opt );
	openssl_x509_export( $crt, $crt_pem );
	openssl_pkey_export( $pk, $pk_pem, null, $opt );
	file_put_contents( "$ordner/ca.pem", $crt_pem );
	file_put_contents( "$ordner/server.pem", $crt_pem . $pk_pem );
	file_put_contents( "$ordner/mailserver.php", MAILSERVER );
	$rohr                          = array();
	$GLOBALS['test']['prozesse'][] = proc_open( array( PHP_BINARY, "$ordner/mailserver.php", $ordner, POSTFACH, MAILPASSWORT ), array( array( 'file', '/dev/null', 'r' ), array( 'file', "$ordner/mail.log", 'a' ), array( 'file', "$ordner/mail.log", 'a' ) ), $rohr );
	for ( $i = 0; $i < 100 && ! is_file( "$ordner/port" ); $i++ ) {
		usleep( 50000 );
	}
	return (int) file_get_contents( "$ordner/port" );
}

/** Alle Mails bisher, entschlüsselt in kopf, text und html. */
function mails( string $ordner ): array {
	return array_map(
		function ( $datei ) {
			$m     = json_decode( file_get_contents( $datei ), true );
			$roh   = base64_decode( $m['roh'] );
			$teile = array( 'kopf' => (string) preg_replace( '/\r\n[ \t]+/', ' ', strstr( $roh, "\r\n\r\n", true ) ), 'text' => '', 'html' => '' );
			preg_match( '/boundary="?([^";\r\n]+)/', $roh, $b );
			foreach ( explode( '--' . $b[1], $roh ) as $teil ) {
				if ( ! preg_match( '#Content-Type: text/(plain|html)#i', $teil, $art ) ) {
					continue;
				}
				list( $kopf, $inhalt ) = explode( "\r\n\r\n", ltrim( $teil ), 2 );
				$inhalt                = preg_match( '/quoted-printable/i', $kopf ) ? quoted_printable_decode( $inhalt ) : ( preg_match( '/base64/i', $kopf ) ? base64_decode( $inhalt ) : $inhalt );
				$teile[ 'plain' === strtolower( $art[1] ) ? 'text' : 'html' ] = $inhalt;
			}
			return $teile + $m;
		},
		glob( "$ordner/mail-*.json" )
	);
}

function einladungslink( array $mail ): string {
	return preg_match( '#(/passwort-setzen\?k=[^\s"]+)#', $mail['text'], $m ) ? $m[1] : '';
}

try {
	kopiere( dirname( __DIR__ ) . '/website', $web );
	@unlink( "$web/config.php" );
	@unlink( "$web/kern/INSTALLATIONSCODE.php" );
	foreach ( array(
		'rahmen' => 'function academy_seite( $titel, $html, $opt = array() ) { http_response_code( $opt["status"] ?? 200 ); $m = ""; foreach ( academy_meldungen() as $x ) $m .= "<p class=\"meldung $x[art]\">" . e( $x["text"] ) . "</p>"; echo "<!doctype html><meta charset=utf-8><title>", e( $titel ), "</title>", $m, $html; }',
		'app'    => 'academy_route( "GET", "/", function () { academy_seite( "Start", "<h1>Start</h1>" ); } );',
	) as $teil => $code ) {
		if ( ! is_file( "$web/kern/$teil.php" ) ) {
			echo "HINWEIS kern/$teil.php fehlt noch und wird durch einen Platzhalter ersetzt.\n";
			file_put_contents( "$web/kern/$teil.php", '<?php defined( "ACADEMY" ) || exit; ' . $code );
		}
	}
	$mailport = mailserver( $ordner );
	$ki_port  = freier_port();
	$fall     = "$ordner/fall.txt";
	file_put_contents( $fall, 'gut' );
	file_put_contents( "$ordner/anfragen.txt", '' );
	starte( $ki_port, $ordner, __DIR__ . '/server/ki-attrappe.php', array( 'ATTRAPPE_FALL' => $fall, 'ATTRAPPE_LOG' => "$ordner/anfragen.txt" ), "$ordner/ki.log" );
	$port  = freier_port();
	$basis = "http://127.0.0.1:$port";
	starte( $port, $web, __DIR__ . '/server/router.php', array( 'SSL_CERT_FILE' => "$ordner/ca.pem" ), $log );
	$sql = function ( string $s, array $werte = array() ) use ( $db, $praefix ) {
		$q = $db->prepare( str_replace( '#', $praefix, $s ) );
		$q->execute( $werte );
		return $q->columnCount() ? $q->fetchAll() : array();
	};
	$hat = fn( array $antwort, string ...$texte ) => array_values( array_filter( $texte, fn( $t ) => ! str_contains( html_entity_decode( $antwort['text'], ENT_QUOTES ), $t ) ) );

	// ---------- Installation ----------

	$lea = new Besuch( $basis );
	// Als root gelten Schreibrechte nicht, dann entfallen die Tests dazu.
	$rechte = function_exists( 'posix_geteuid' ) && 0 !== posix_geteuid();
	if ( $rechte ) {
		chmod( "$web/kern", 0555 );
		$a = $lea->hole( '/installieren' );
		chmod( "$web/kern", 0755 );
		pruefe( 'Ordner nicht beschreibbar: Anleitung für einen eigenen Code', array( $a['status'], $hat( $a, 'Mach das bitte selbst', '<?php exit; ?>' ) ), array( 200, array() ) );
		file_put_contents( "$web/kern/INSTALLATIONSCODE.php", "<?php exit; ?>\r\nCode: meinEigenerCode77\r\n" );
		pruefe( 'Eigener Code gilt', $lea->formular( '/installieren', array( 'was' => 'code', 'code' => 'meineigenercode77' ) )['status'], 303 );
		unlink( "$web/kern/INSTALLATIONSCODE.php" );
	} else {
		echo "HINWEIS Als root entfallen die Tests zu Schreibrechten.\n";
	}
	$a = $lea->hole( '/installieren' );
	pruefe( 'Installation zeigt zuerst nur das Feld für den Code', array( $a['status'], $hat( $a, 'INSTALLATIONSCODE.php', 'name="code"' ), str_contains( $a['text'], 'db_pass' ) ), array( 200, array(), false ) );
	preg_match( '/^Code: (\S+)$/m', file_get_contents( "$web/kern/INSTALLATIONSCODE.php" ), $m );
	$code = $m[1];
	pruefe( 'Der Code steht nicht auf der Seite', str_contains( $a['text'], $code ), false );
	pruefe( 'Die Codedatei verrät im Web nichts', str_contains( $lea->hole( '/kern/INSTALLATIONSCODE.php' )['text'], $code ), false );

	$formular = $zugang + array(
		'was'        => 'installieren',
		'db_praefix' => $praefix,
		'adresse'    => "$basis/",
		'name'       => 'Lea <b>Leitung</b>',
		'email'      => 'Lea@example.test',
		'passwort'   => PASSWORT,
		'passwort2'  => PASSWORT,
	);
	$a = $lea->formular( '/installieren', array( 'was' => 'code', 'code' => 'AAAA-BBBB-CCCC' ) );
	pruefe( 'Falscher Code', array( $a['status'], $hat( $a, 'Dieser Code stimmt nicht' ) ), array( 403, array() ) );
	$a = $lea->formular( '/installieren', $formular );
	pruefe( 'Ohne Code lässt sich nichts installieren', array( $a['status'], is_file( "$web/config.php" ), count( $sql( "SHOW TABLES LIKE '#%'" ) ) ), array( 403, false, 0 ) );
	$a = $lea->formular( '/installieren', array( 'was' => 'code', 'code' => strtolower( str_replace( '-', ' ', $code ) ) ) );
	pruefe( 'Richtiger Code, klein und mit Leerzeichen', array( $a['status'], $a['ziel'] ), array( 303, '/installieren' ) );
	$a = $lea->hole( '/installieren' );
	pruefe( 'Danach erscheint das Formular mit vermuteter Adresse', $hat( $a, 'Voraussetzungen', 'name="db_pass"', 'value="' . $basis . '"' ), array() );
	$fremd = new Besuch( $basis );
	pruefe( 'Andere Besucher sehen weiter nur das Codefeld', str_contains( $fremd->hole( '/installieren' )['text'], 'db_pass' ), false );

	foreach ( array(
		'Falsches Passwort der Datenbank' => array( array( 'db_pass' => 'falsch-geheim' ), 'lehnt Benutzer oder Passwort ab' ),
		'Falsche Datenbank'               => array( array( 'db_name' => 'gibt_es_nicht' ), 'oder ihr Name stimmt nicht' ),
		'Server der Datenbank unerreichbar' => array( array( 'db_host' => '127.0.0.1:1' ), 'Der Datenbankserver ist nicht erreichbar' ),
		'Schlechter Präfix'               => array( array( 'db_praefix' => 'a`b' ), 'Der Präfix darf nur' ),
		'Schlechte Adresse'               => array( array( 'adresse' => 'javascript:alert(1)' ), 'Die Adresse der Website' ),
		'Verschiedene Passwörter'         => array( array( 'passwort2' => 'anderes-Passwort' ), 'sind verschieden' ),
		'Kurzes Passwort'                 => array( array( 'passwort' => 'kurz', 'passwort2' => 'kurz' ), 'mindestens 10 Zeichen' ),
		'Maildaten ohne Passwort'         => array( array( 'mail_host' => 'localhost', 'mail_user' => POSTFACH ), 'Trag das Passwort des Postfachs ein' ),
	) as $name => list( $anders, $text ) ) {
		$a = $lea->formular( '/installieren', $anders + $formular );
		pruefe( "$name: verständlicher Fehler, nichts gespeichert", array( $a['status'], $hat( $a, $text ), is_file( "$web/config.php" ), str_contains( $a['text'], 'falsch-geheim' ) || str_contains( $a['text'], PASSWORT ) ), array( 400, array(), false, false ) );
	}
	pruefe( 'Eingaben bleiben nach einem Fehler stehen', $hat( $a, 'value="' . $praefix . '"' ), array() );

	// Fremde Tabelle unter demselben Präfix
	$sql( 'CREATE TABLE `#konten` (nummer INT)' );
	$a = $lea->formular( '/installieren', $formular );
	pruefe( 'Fremde Tabellen bleiben unberührt', array( $a['status'], $hat( $a, 'Tabellen eines anderen Programms' ), count( $sql( "SHOW TABLES LIKE '#%'" ) ) ), array( 400, array(), 1 ) );
	$sql( 'DROP TABLE `#konten`' );

	// Abbruch nach dem Anlegen der Tabellen: config.php lässt sich nicht ersetzen, weil dort ein Ordner liegt.
	mkdir( "$web/config.php" );
	touch( "$web/config.php/x" );
	$a = $lea->formular( '/installieren', $formular );
	pruefe( 'config.php von Hand: Inhalt erscheint nur nach dem Code', array( $a['status'], $hat( $a, 'Fast fertig', "'praefix' => '$praefix'" ) ), array( 200, array() ) );
	pruefe( 'Kein Rest der neuen config.php', glob( "$web/config-neu-*" ), array() );
	unlink( "$web/config.php/x" );
	rmdir( "$web/config.php" );
	pruefe( 'Tabellen und Konto stehen trotzdem schon', $sql( 'SELECT rolle FROM `#konten`' ), array( array( 'rolle' => 'leitung' ) ) );

	$a = $lea->formular( '/installieren', $formular + array( 'mail_host' => 'localhost', 'mail_port' => $mailport, 'mail_user' => POSTFACH, 'mail_pass' => MAILPASSWORT, 'mail_von' => '', 'ki_schluessel' => SCHLUESSEL ) );
	pruefe( 'Zweiter Anlauf gelingt und meldet an', array( $a['status'], $a['ziel'] ), array( 303, '/verwaltung' ) );
	pruefe( 'Es gibt weiter nur ein Konto', $sql( 'SELECT name, email, rolle FROM `#konten`' ), array( array( 'name' => 'Lea <b>Leitung</b>', 'email' => 'lea@example.test', 'rolle' => 'leitung' ) ) );
	$config = include "$web/config.php";
	pruefe( 'config.php hält alle Werte genau', array( $config['mail'], $config['ki_schluessel'], $config['adresse'], strlen( $config['geheim'] ), $config['db']['praefix'] ), array( array( 'host' => 'localhost', 'port' => $mailport, 'user' => POSTFACH, 'pass' => MAILPASSWORT, 'von' => POSTFACH ), SCHLUESSEL, $basis, 64, $praefix ) );
	pruefe( 'Nur der Besitzer darf config.php lesen', substr( sprintf( '%o', fileperms( "$web/config.php" ) ), -3 ), '600' );
	pruefe( 'Die Codedatei ist weg', is_file( "$web/kern/INSTALLATIONSCODE.php" ), false );
	pruefe( 'Zweite Installation ist gesperrt', array( $fremd->hole( '/installieren' )['status'], $lea->formular( '/installieren', $formular, '/konto' )['status'], is_file( "$web/kern/INSTALLATIONSCODE.php" ) ), array( 404, 404, false ) );
	$a = $lea->hole( '/verwaltung' );
	pruefe( 'Übersicht nach der Installation', array( $a['status'], $hat( $a, 'noch nicht getestet', 'Gesperrt', 'Noch leer', '0 von 500 Aufrufen', 'PHP' ), str_contains( $a['text'], '<b>Leitung' ) ), array( 200, array(), false ) );

	// Die KI-Adresse gibt es nur für Tests. Sie muss jedes Speichern überstehen.
	file_put_contents( "$web/config.php", '<?php return ' . var_export( array( 'ki_url' => "http://127.0.0.1:$ki_port/v1/messages" ) + $config, true ) . ';' );

	// ---------- Testmail und KI ----------

	$a = $lea->formular( '/verwaltung/testmail', array(), '/verwaltung' );
	pruefe( 'Testmail', array( $a['status'], $hat( $lea->hole( '/verwaltung' ), 'Die Testmail ist unterwegs an lea@example.test', 'eine Testmail angenommen' ) ), array( 303, array() ) );
	$mail = mails( $ordner )[0] ?? array();
	pruefe( 'Mail kommt verschlüsselt, angemeldet, mit Absender im Umschlag', array( $mail['tls'], $mail['auth'], $mail['von'], $mail['an'] ), array( true, true, 'MAIL FROM:<' . POSTFACH . '>', array( 'RCPT TO:<lea@example.test>' ) ) );
	pruefe( 'Mail hat Text und HTML in den Farben der Academy', array( str_contains( $mail['text'], 'Der Mailversand funktioniert' ), str_contains( $mail['html'], '#9A5524' ), (bool) preg_match( '/<img|src=/', $mail['html'] ), str_contains( $mail['kopf'], 'PHPMailer' ) ), array( true, true, false, false ) );

	$lea->formular( '/verwaltung/ki-testen', array(), '/verwaltung' );
	pruefe( 'KI testen', $hat( $lea->hole( '/verwaltung' ), 'Die KI antwortet nach', '1 von 500 Aufrufen, verteilt auf eine Person' ), array() );
	file_put_contents( $fall, '401' );
	$lea->formular( '/verwaltung/ki-testen', array(), '/verwaltung' );
	pruefe( 'KI mit falschem Schlüssel', $hat( $lea->hole( '/verwaltung' ), 'Letzter Ausfall am', '401' ), array() );
	file_put_contents( $fall, 'gut' );

	// ---------- Einladen ----------

	$a = $lea->formular( '/verwaltung/menschen', array( 'name' => 'Rita Redaktion', 'email' => 'Rita@example.test', 'rolle' => 'redaktion', 'liste' => '' ) );
	pruefe( 'Einladung', array( $a['status'], $hat( $a, 'Die Einladung ist verschickt.', 'Eingeladen am' ) ), array( 200, array() ) );
	$mail = mails( $ordner )[1];
	$link = einladungslink( $mail );
	pruefe( 'Einladung nennt den Namen und den vollen Link', array( str_contains( $mail['text'], 'Hallo Rita Redaktion,' ), str_contains( $mail['html'], $basis . $link ), '' !== $link ), array( true, true, true ) );
	$rita = new Besuch( $basis );
	pruefe( 'Ohne Passwort keine Anmeldung', $rita->anmelden( 'rita@example.test', '' )['status'] >= 400, true );
	preg_match( '/k=(.+)$/', $link, $m );
	$a = $rita->formular( '/passwort-setzen', array( 'k' => $m[1], 'passwort' => PASSWORT, 'passwort2' => PASSWORT ), $link );
	pruefe( 'Passwort setzen über den Link', $a['status'], 303 );
	$rita = new Besuch( $basis );
	pruefe( 'Eingeladene Person meldet sich an', $rita->anmelden( 'rita@example.test' )['status'], 303 );
	pruefe( 'Der Link gilt nur einmal', str_contains( ( new Besuch( $basis ) )->hole( $link )['text'], 'gilt nicht mehr' ), true );

	$verbindungen = strlen( file_get_contents( "$ordner/verbindungen" ) );
	$a            = $lea->formular( '/verwaltung/menschen', array( 'name' => '', 'email' => '', 'rolle' => 'lernende', 'liste' => "Anna Ä. <script>, anna@example.test\nMuster, Max, max@example.test\nohne komma\nRita, rita@example.test\nAbgelehnt, abgelehnt@example.test\r\nEva; eva@example.test" ) );
	pruefe( 'Liste: Ergebnis pro Zeile', array( $a['status'], $hat( $a, 'Die Zeile hat nicht die Form', 'Für diese Mailadresse gibt es schon ein Konto.', 'Der Mailserver hat die Empfängeradresse abgelehnt.' ), str_contains( $a['text'], '<script>' ) ), array( 200, array(), false ) );
	preg_match( '/<textarea id="f-liste"[^>]*>(.*?)<\/textarea>/s', $a['text'], $m );
	pruefe( 'Liste: Nur Zeilen ohne Konto bleiben im Feld', $m[1], "ohne komma\nRita, rita@example.test" );
	pruefe( 'Liste: Alle Mails über eine Verbindung', strlen( file_get_contents( "$ordner/verbindungen" ) ) - $verbindungen, 1 );
	pruefe( 'Liste: eingeladen steht nur bei verschickten Mails', $sql( "SELECT name, eingeladen IS NOT NULL AS mail FROM `#konten` WHERE rolle = 'lernende' ORDER BY id" ), array( array( 'name' => 'Anna Ä. <script>', 'mail' => 1 ), array( 'name' => 'Muster, Max', 'mail' => 1 ), array( 'name' => 'Abgelehnt', 'mail' => 0 ), array( 'name' => 'Eva', 'mail' => 1 ) ) );
	$a = $lea->formular( '/verwaltung/menschen', array( 'rolle' => 'leitung', 'liste' => 'Ina, ina@example.test' ) );
	pruefe( 'Keine Leitung über die Liste', array( $hat( $a, 'Die Leitung lädst du nur einzeln ein.' ), $sql( "SELECT id FROM `#konten` WHERE email = 'ina@example.test'" ) ), array( array(), array() ) );
	$a = $lea->formular( '/verwaltung/menschen', array( 'rolle' => 'chefin', 'name' => 'Ina', 'email' => "ina@example.test\r\nBcc: x@example.test" ) );
	pruefe( 'Falsche Rolle und eingeschleuste Zeilen', array( $a['status'], $sql( "SELECT id FROM `#konten` WHERE name = 'Ina'" ) ), array( 200, array() ) );

	$id = fn( string $wer ) => (int) $sql( 'SELECT id FROM `#konten` WHERE email = ?', array( "$wer@example.test" ) )[0]['id'];
	$tu = function ( Besuch $wer, string $was, int $nr, array $mehr = array() ) {
		$wer->formular( '/verwaltung/mensch', array( 'was' => $was, 'id' => $nr ) + $mehr, '/konto' );
		return html_entity_decode( $wer->hole( "/verwaltung/mensch?id=$nr" )['text'], ENT_QUOTES );
	};

	$alt = einladungslink( mails( $ordner )[2] );
	pruefe( 'Einladung erneut senden', str_contains( $tu( $lea, 'einladen', $id( 'anna' ) ), 'noch einmal verschickt' ), true );
	$neu = mails( $ordner );
	$neu = einladungslink( end( $neu ) );
	pruefe( 'Danach gilt nur der neue Link', array( str_contains( ( new Besuch( $basis ) )->hole( $alt )['text'], 'gilt nicht mehr' ), str_contains( ( new Besuch( $basis ) )->hole( $neu )['text'], 'gilt nicht mehr' ) ), array( true, false ) );
	pruefe( 'Keine zweite Einladung nach dem ersten Passwort', str_contains( $tu( $lea, 'einladen', $id( 'rita' ) ), 'keine Einladung offen' ), true );

	$a = $lea->hole( '/verwaltung/menschen?suche=EVA' );
	pruefe( 'Suche', array( $hat( $a, 'Gefunden (1)', 'eva@example.test' ), str_contains( $a['text'], 'rita@example.test' ) ), array( array(), false ) );
	pruefe( 'Suche nimmt % wörtlich', $hat( $lea->hole( '/verwaltung/menschen?suche=%25' ), 'Gefunden (0)' ), array() );
	pruefe( 'Suche übersteht seltsame Werte', array( $lea->hole( '/verwaltung/menschen?suche[]=x&seite[]=2' )['status'], $lea->hole( '/verwaltung/menschen?seite=99999' )['status'] ), array( 200, 200 ) );
	for ( $i = 1; $i <= 55; $i++ ) {
		$sql( "INSERT INTO `#konten` (name, email, rolle, erstellt) VALUES (?, ?, 'lernende', NOW())", array( sprintf( 'Zz %02d', $i ), "zz$i@example.test" ) );
	}
	pruefe( 'Blättern', array( $hat( $lea->hole( '/verwaltung/menschen' ), 'Seite 1 von 2', 'seite=2' ), $hat( $lea->hole( '/verwaltung/menschen?seite=2' ), 'Zz 55', 'Seite 2 von 2' ) ), array( array(), array() ) );

	// ---------- Mehr als 50 und Mailserver weg ----------

	$zeilen = implode( "\n", array_map( fn( $i ) => "Viele $i, viele$i@example.test", range( 1, 52 ) ) );
	$a      = $lea->formular( '/verwaltung/menschen', array( 'rolle' => 'lernende', 'liste' => $zeilen ) );
	preg_match( '/<textarea id="f-liste"[^>]*>(.*?)<\/textarea>/s', $a['text'], $m );
	pruefe( '52 Zeilen: 50 erledigt, 2 bleiben stehen', array( substr_count( $a['text'], 'Die Einladung ist verschickt.' ), $m[1] ), array( 50, "Viele 51, viele51@example.test\nViele 52, viele52@example.test" ) );

	$daten = fn( array $anders = array() ) => $anders + array( 'mail_host' => 'localhost', 'mail_port' => $mailport, 'mail_user' => POSTFACH, 'mail_pass' => '', 'mail_von' => POSTFACH, 'ki_schluessel' => '' );
	$stelle = fn( array $anders = array() ) => $lea->formular( '/verwaltung/zugangsdaten', $daten( $anders ), '/verwaltung/einstellungen' );
	$a      = $stelle( array( 'mail_host' => 'anderer.example' ) );
	pruefe( 'Anderer Mailserver nur mit neuem Passwort', array( $a['status'], $hat( $a, 'Trag das Passwort des Postfachs ein' ), ( include "$web/config.php" )['mail']['host'] ), array( 400, array(), 'localhost' ) );
	pruefe( 'Falsches Mailpasswort speichern', $stelle( array( 'mail_pass' => 'falsches-Mailpasswort' ) )['status'], 303 );
	$verbindungen = strlen( file_get_contents( "$ordner/verbindungen" ) );
	$a            = $lea->formular( '/verwaltung/menschen', array( 'rolle' => 'lernende', 'liste' => "Q1, q1@example.test\nQ2, q2@example.test\nQ3, q3@example.test" ) );
	pruefe( 'Falsches Mailpasswort: Konten entstehen, weitere Mails werden nicht versucht', array( $hat( $a, 'Benutzername oder Passwort abgelehnt', 'Die Mail wurde nicht versucht' ), count( $sql( "SELECT id FROM `#konten` WHERE email LIKE 'q_@example.test' AND eingeladen IS NULL" ) ), strlen( file_get_contents( "$ordner/verbindungen" ) ) - $verbindungen ), array( array(), 3, 1 ) );
	$a = $lea->hole( '/verwaltung' );
	pruefe( 'Übersicht nennt den Fehler ohne Zugangsdaten', array( $hat( $a, 'Letzter Fehler am' ), str_contains( $a['text'], 'falsches-Mailpasswort' ), str_contains( $a['text'], POSTFACH ) ), array( array(), false, false ) );
	pruefe( 'Redaktion sieht keine technischen Einzelheiten', array( $hat( $rita->hole( '/verwaltung' ), 'Der letzte Versand ist fehlgeschlagen.' ), str_contains( $rita->hole( '/verwaltung' )['text'], '401' ) ), array( array(), false ) );
	$stelle( array( 'mail_pass' => MAILPASSWORT ) );
	$jetzt = include "$web/config.php";
	pruefe( 'Leere Felder behalten Schlüssel und alles andere', array( $jetzt['mail']['pass'], $jetzt['ki_schluessel'], $jetzt['ki_url'] ?? '', $jetzt['geheim'] ), array( MAILPASSWORT, SCHLUESSEL, "http://127.0.0.1:$ki_port/v1/messages", $config['geheim'] ) );
	$stelle();
	pruefe( 'Leeres Mailpasswort behält das gespeicherte', ( include "$web/config.php" )['mail']['pass'], MAILPASSWORT );
	$a = $lea->hole( '/verwaltung/einstellungen' );
	pruefe( 'Einstellungen zeigen keine Geheimnisse', array( $hat( $a, 'Ein Passwort ist gespeichert', 'Ein Schlüssel ist gespeichert' ), str_contains( html_entity_decode( $a['text'], ENT_QUOTES ), MAILPASSWORT ), str_contains( $a['text'], SCHLUESSEL ), str_contains( $a['text'], $config['geheim'] ) ), array( array(), false, false, false ) );
	$stelle( array( 'ki_loeschen' => 1 ) );
	pruefe( 'KI-Schlüssel löschen', array( ( include "$web/config.php" )['ki_schluessel'], $hat( $lea->hole( '/verwaltung' ), 'Kein Schlüssel eingetragen' ) ), array( '', array() ) );

	if ( $rechte ) {
		chmod( $web, 0555 );
		$vorher = file_get_contents( "$web/config.php" );
		$a      = $stelle( array( 'mail_pass' => 'neues-geheimes-Passwort' ) );
		chmod( $web, 0755 );
		pruefe( 'Ordner nicht beschreibbar: Hilfe ohne Geheimnis, alte Datei bleibt', array( $a['status'], $hat( $a, 'von Hand' ), str_contains( $a['text'], 'neues-geheimes-Passwort' ), file_get_contents( "$web/config.php" ) === $vorher ), array( 400, array(), false, true ) );
	}

	// ---------- Einstellungen und Rechtstexte ----------

	$gut = array( 'gesperrt' => 1, 'ki_modell' => 'claude-test-1', 'limit_person' => '12', 'limit_gesamt' => '340' );
	pruefe( 'Einstellungen speichern', $lea->formular( '/verwaltung/einstellungen', $gut )['status'], 303 );
	$a = $lea->formular( '/verwaltung/einstellungen', array( 'gesperrt' => 0, 'registrierung' => 1, 'limit_gesamt' => 'viel', 'limit_person' => '99' ) + $gut );
	$o = array_column( $sql( 'SELECT name, wert FROM `#optionen`' ), 'wert', 'name' );
	pruefe( 'Ein Fehler speichert gar nichts, die Eingabe bleibt stehen', array( $a['status'], $hat( $a, 'Es wurde nichts gespeichert', 'value="99"' ), $o['gesperrt'], $o['registrierung'], $o['limit_person'], $o['limit_gesamt'], $o['ki_modell'] ), array( 400, array(), 'true', 'false', '12', '340', '"claude-test-1"' ) );
	pruefe( 'Gesperrt: Fremde landen bei der Anmeldung', ( new Besuch( $basis ) )->hole( '/' )['status'], 302 );
	$lea->formular( '/verwaltung/einstellungen', array( 'gesperrt' => 0 ) + $gut );
	pruefe( 'Offen: Fremde sehen die Startseite', ( new Besuch( $basis ) )->hole( '/' )['status'], 200 );
	$lea->formular( '/verwaltung/einstellungen', $gut );

	$a = $lea->hole( '/verwaltung/rechtstexte?vorlage=impressum' );
	pruefe( 'Vorlage ist markiert und noch nicht gespeichert', array( $hat( $a, 'noch nicht gespeichert', '[Straße, Hausnummer' ), isset( $o['impressum'] ) ), array( array(), false ) );
	$lea->formular( '/verwaltung/rechtstexte', array( 'name' => 'impressum', 'text' => "Medieninhaber\n[Name]" ) );
	pruefe( 'Mit Klammern zählt der Text nicht als fertig', array( $hat( $lea->hole( '/verwaltung/rechtstexte' ), 'noch nicht fertig', 'Mit Lücken' ), $hat( $lea->hole( '/verwaltung' ), 'Es stehen noch eckige Klammern darin.' ) ), array( array(), array() ) );
	$lea->formular( '/verwaltung/rechtstexte', array( 'name' => 'impressum', 'text' => "Beispiel <script>\n\nWien" ) );
	$a = ( new Besuch( $basis ) )->hole( '/impressum' );
	pruefe( 'Fertiger Text ist öffentlich und maskiert', array( $a['status'], str_contains( $a['text'], 'Beispiel &lt;script&gt;' ), $hat( $lea->hole( '/verwaltung/rechtstexte' ), 'Ausgefüllt' ) ), array( 200, true, array() ) );
	pruefe( 'Andere Einstellungen gehen nicht über die Rechtstexte', $lea->formular( '/verwaltung/rechtstexte', array( 'name' => 'gesperrt', 'text' => '' ) )['status'], 400 );

	// ---------- Rechte ----------

	$sql( 'UPDATE `#konten` SET passwort = (SELECT p FROM (SELECT passwort AS p FROM `#konten` WHERE id = ?) x) WHERE id = ?', array( $id( 'rita' ), $id( 'eva' ) ) );
	$eva = new Besuch( $basis );
	$eva->anmelden( 'eva@example.test' );
	$rita->hole( '/konto' );
	$gast = new Besuch( $basis );
	$gast->hole( '/anmelden' );
	$anna = $id( 'anna' );
	foreach ( array( '/verwaltung', '/verwaltung/menschen', "/verwaltung/mensch?id=$anna", '/verwaltung/einstellungen', '/verwaltung/rechtstexte' ) as $weg ) {
		pruefe( "GET $weg", array( $gast->hole( $weg )['status'], $eva->hole( $weg )['status'], $rita->hole( $weg )['status'], $lea->hole( $weg )['status'] ), array( 302, 403, '/verwaltung' === $weg ? 200 : 403, 200 ) );
	}
	$vorher = array( $sql( 'SELECT id, name, rolle, aktiv, eingeladen FROM `#konten` ORDER BY id' ), $sql( 'SELECT * FROM `#optionen` ORDER BY name' ), file_get_contents( "$web/config.php" ), count( mails( $ordner ) ) );
	$eva->hole( '/konto' );
	$rita->hole( '/konto' );
	$gast->hole( '/anmelden' );
	foreach ( array(
		'/verwaltung/testmail'      => array(),
		'/verwaltung/ki-testen'     => array(),
		'/verwaltung/menschen'      => array( 'name' => 'Neu', 'email' => 'neu@example.test', 'rolle' => 'leitung' ),
		'/verwaltung/mensch'        => array( 'id' => $anna, 'was' => 'loeschen', 'sicher' => 1 ),
		'/verwaltung/einstellungen' => array( 'gesperrt' => 0 ) + $gut,
		'/verwaltung/zugangsdaten'  => $daten( array( 'mail_host' => '' ) ),
		'/verwaltung/rechtstexte'   => array( 'name' => 'impressum', 'text' => 'x' ),
	) as $weg => $post ) {
		pruefe( "POST $weg nur für die Leitung", array( in_array( $gast->hole( $weg, array( 'token' => $gast->token ) + $post )['status'], array( 302, 303, 401, 403 ), true ), $eva->hole( $weg, array( 'token' => $eva->token ) + $post )['status'], $rita->hole( $weg, array( 'token' => $rita->token ) + $post )['status'], $lea->hole( $weg, $post )['status'] ), array( true, 403, 403, 403 ) );
	}
	pruefe( 'Danach ist alles unverändert', array( $sql( 'SELECT id, name, rolle, aktiv, eingeladen FROM `#konten` ORDER BY id' ), $sql( 'SELECT * FROM `#optionen` ORDER BY name' ), file_get_contents( "$web/config.php" ), count( mails( $ordner ) ) ), $vorher );

	// ---------- Menschen ändern ----------

	$nr = $id( 'eva' );
	pruefe( 'Rolle ändern meldet ab', array( str_contains( $tu( $lea, 'rolle', $nr, array( 'rolle' => 'redaktion' ) ), 'Die Rolle ist geändert.' ), $eva->hole( '/konto' )['status'] ), array( true, 302 ) );
	pruefe( 'Unbekannte Rolle', array( str_contains( $tu( $lea, 'rolle', $nr, array( 'rolle' => 'chefin' ) ), 'meldung fehler' ), $sql( 'SELECT rolle FROM `#konten` WHERE id = ?', array( $nr ) )[0]['rolle'] ), array( true, 'redaktion' ) );
	pruefe( 'Sperren', array( str_contains( $tu( $lea, 'sperren', $nr ), 'Das Konto ist gesperrt.' ), 303 === $eva->anmelden( 'eva@example.test' )['status'] ), array( true, false ) );
	pruefe( 'Entsperren', array( str_contains( $tu( $lea, 'entsperren', $nr ), 'wieder frei' ), $eva->anmelden( 'eva@example.test' )['status'] ), array( true, 303 ) );
	pruefe( 'Löschen nur mit Häkchen', array( str_contains( $tu( $lea, 'loeschen', $nr ), 'Setz zuerst das Häkchen.' ), count( $sql( 'SELECT id FROM `#konten` WHERE id = ?', array( $nr ) ) ) ), array( true, 1 ) );
	$sql( "INSERT INTO `#staende` (konto_id, stand, geaendert) VALUES (?, ?, NOW())", array( $nr, '{"txt":{"a":"Geheimer Schülertext"}}' ) );
	$seiten = '';
	foreach ( array( '/verwaltung', '/verwaltung/menschen?suche=eva', "/verwaltung/mensch?id=$nr" ) as $weg ) {
		$seiten .= $lea->hole( $weg )['text'] . $rita->hole( $weg )['text'];
	}
	pruefe( 'Verwaltung zeigt keine Texte von Lernenden', str_contains( $seiten, 'Geheimer' ), false );
	$tu( $lea, 'loeschen', $nr, array( 'sicher' => 1 ) );
	pruefe( 'Löschen entfernt Konto und Lernstand', array( $sql( 'SELECT id FROM `#konten` WHERE id = ?', array( $nr ) ), $sql( 'SELECT konto_id FROM `#staende` WHERE konto_id = ?', array( $nr ) ), $lea->hole( "/verwaltung/mensch?id=$nr" )['status'] ), array( array(), array(), 404 ) );

	$ich = $id( 'lea' );
	foreach ( array( 'sperren' => array(), 'rolle' => array( 'rolle' => 'lernende' ), 'loeschen' => array( 'sicher' => 1 ) ) as $was => $mehr ) {
		pruefe( "Letzte Leitung: $was am eigenen Konto geht nicht", str_contains( $tu( $lea, $was, $ich, $mehr ), 'Dein eigenes Konto kannst du hier nicht ändern.' ), true );
	}
	// Zwei Leitungen, davon eine ohne Passwort: Sie zählt nicht als Ersatz.
	$tu( $lea, 'rolle', $id( 'anna' ), array( 'rolle' => 'leitung' ) );
	$tu( $lea, 'rolle', $id( 'rita' ), array( 'rolle' => 'leitung' ) );
	$rita->anmelden( 'rita@example.test' );
	$tu( $rita, 'rolle', $ich, array( 'rolle' => 'lernende' ) );
	$lea->anmelden( 'lea@example.test' );
	pruefe( 'Eine zweite Leitung darf die erste ablösen', $lea->hole( '/verwaltung' )['status'], 403 );
	$a = $rita->formular( '/konto', array( 'was' => 'loeschen', 'passwort' => PASSWORT ), '/konto' );
	pruefe( 'Die letzte Leitung mit Passwort bleibt', $sql( "SELECT rolle, aktiv FROM `#konten` WHERE email = 'rita@example.test'" ), array( array( 'rolle' => 'leitung', 'aktiv' => 1 ) ) );

	$protokoll = file_get_contents( $log );
	pruefe( 'Keine Warnungen im Protokoll', array_values( preg_grep( '/PHP (Warning|Notice|Deprecated|Fatal|Parse)|Academy: /', explode( "\n", $protokoll ) ) ), array() );
	pruefe( 'Protokoll ohne Geheimnisse', (bool) preg_match( '/Mailpasswort|probe-Passwort|sk-ant-test|Hallo Rita/', $protokoll ), false );
} catch ( Throwable $f ) {
	pruefe( "Abbruch: $f", false );
}

printf( "%d bestanden, %d fehlgeschlagen\n", $GLOBALS['test']['gut'], $GLOBALS['test']['schlecht'] );
exit( $GLOBALS['test']['schlecht'] ? 1 : 0 );

<?php
/**
 * Tests für Mail, Einladung und Einrichtung.
 *
 * Aufruf auf einer Testseite: wp eval-file tests/mail.php
 * Startet einen kleinen Mailserver auf 127.0.0.1. Es verlässt keine Mail den Rechner.
 * Testkonten werden wieder gelöscht, angelegte Seiten der Academy bleiben.
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Aufruf: wp eval-file tests/mail.php\n" );
	exit( 2 );
}
foreach ( array( 'ACADEMY_SMTP_HOST', 'ACADEMY_SMTP_PORT', 'ACADEMY_SMTP_USER', 'ACADEMY_SMTP_PASS', 'ACADEMY_MAIL_VON' ) as $k ) {
	if ( defined( $k ) ) {
		fwrite( STDERR, "$k ist in wp-config.php gesetzt. Dieser Test läuft nur auf einer Testseite ohne echte Maildaten.\n" );
		exit( 2 );
	}
}

$fehler = 0;
$zahl   = 0;
$pruefe = function ( string $was, $ok, $ist = '' ) use ( &$fehler, &$zahl ) {
	++$zahl;
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'ok     ' : 'FEHLER ' ) . $was . ( ! $ok && '' !== $ist ? ' | ist: ' . ( is_string( $ist ) ? $ist : wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ) ) : '' ) . "\n";
};

// ---------- Mailserver ----------
$ordner = sys_get_temp_dir() . '/academy-mail-' . bin2hex( random_bytes( 4 ) );
mkdir( $ordner );
$pk  = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
$cnf = "$ordner/openssl.cnf";
file_put_contents( $cnf, "[req]\ndistinguished_name=dn\n[dn]\n[v3]\nsubjectAltName=DNS:localhost\nbasicConstraints=CA:TRUE\n" );
$opt = array(
	'config'          => $cnf,
	'x509_extensions' => 'v3',
	'digest_alg'      => 'sha256',
);
$csr = openssl_csr_new( array( 'commonName' => 'localhost' ), $pk, $opt );
$crt = openssl_csr_sign( $csr, null, $pk, 2, $opt );
openssl_x509_export( $crt, $crt_pem );
openssl_pkey_export( $pk, $pk_pem, null, $opt );
file_put_contents( "$ordner/ca.pem", $crt_pem );
file_put_contents( "$ordner/server.pem", $crt_pem . $pk_pem );

file_put_contents(
	"$ordner/server.php",
	<<<'SERVER'
<?php
[, $ordner, $benutzer, $passwort] = $argv;
$s = stream_socket_server('tcp://127.0.0.1:0', $no, $str, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
	stream_context_create(['ssl' => ['local_cert' => "$ordner/server.pem"]]));
file_put_contents("$ordner/port", substr(strrchr(stream_socket_get_name($s, false), ':'), 1));
$nr = 0;
while ($c = @stream_socket_accept($s, 120)) {
	stream_set_timeout($c, 10);
	$tls = $auth = false; $von = ''; $an = [];
	$sag = fn($t) => fwrite($c, "$t\r\n");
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
SERVER
);

$benutzer = 'postfach@academy.test';
$passwort = 'geheim & "Probe" ' . bin2hex( random_bytes( 6 ) );
$prozess  = proc_open( array( PHP_BINARY, "$ordner/server.php", $ordner, $benutzer, $passwort ), array( 1 => array( 'file', '/dev/null', 'w' ), 2 => array( 'file', "$ordner/server.log", 'w' ) ), $rohre );
for ( $i = 0; $i < 100 && ! is_file( "$ordner/port" ); $i++ ) {
	usleep( 50000 );
	clearstatcache();
}
$konten  = array();
$rollen  = array();
register_shutdown_function(
	function () use ( $prozess, $ordner, &$konten, &$rollen ) {
		proc_terminate( $prozess );
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $konten as $id ) {
			wp_delete_user( $id );
		}
		array_map( 'remove_role', $rollen );
		array_map( 'unlink', glob( "$ordner/*" ) );
		rmdir( $ordner );
	}
);
if ( ! is_file( "$ordner/port" ) ) {
	echo "FEHLER Der Testserver startet nicht.\n";
	exit( 1 );
}

$post = function () use ( $ordner ): array {
	$alle = array();
	foreach ( glob( "$ordner/mail-*.json" ) as $datei ) {
		$m           = json_decode( file_get_contents( $datei ), true );
		$roh         = base64_decode( $m['roh'] );
		list( $kopf, $rumpf ) = explode( "\r\n\r\n", $roh, 2 );
		$kopf        = preg_replace( '/\r\n[ \t]+/', ' ', $kopf );
		$teile       = array();
		if ( preg_match( '/boundary="?([^"\s;]+)/', $kopf, $t ) ) {
			foreach ( explode( '--' . $t[1], $rumpf ) as $teil ) {
				$teil = explode( "\r\n\r\n", ltrim( $teil ), 2 );
				if ( 2 === count( $teil ) && preg_match( '~Content-Type:\s*(text/\w+)~i', $teil[0], $art ) ) {
					$inhalt = $teil[1];
					if ( stripos( $teil[0], 'quoted-printable' ) ) {
						$inhalt = quoted_printable_decode( $inhalt );
					} elseif ( stripos( $teil[0], 'base64' ) ) {
						$inhalt = base64_decode( $inhalt );
					}
					$teile[ $art[1] ] = $inhalt;
				}
			}
		}
		$alle[] = $m + compact( 'kopf', 'rumpf', 'teile' );
		unlink( $datei );
	}
	return $alle;
};
$betreff_von = fn( array $m ) => preg_match( '/^Subject: (.*)$/m', $m['kopf'], $t ) ? iconv_mime_decode( trim( $t[1] ), 0, 'UTF-8' ) : '';

// ---------- Ohne SMTP ----------
$pruefe( 'Ohne Konstanten ist SMTP aus', ! academy_mail_smtp_aktiv() && '' === academy_mail_von() );

define( 'ACADEMY_SMTP_HOST', 'localhost' );
define( 'ACADEMY_SMTP_PORT', file_get_contents( "$ordner/port" ) );
define( 'ACADEMY_SMTP_USER', $benutzer );
define( 'ACADEMY_SMTP_PASS', $passwort );
define( 'ACADEMY_MAIL_VON', $benutzer );

$umbau = null; // Damit lassen sich Störungen nachstellen.
add_action(
	'phpmailer_init',
	function ( $m ) use ( $ordner, &$umbau ) {
		$m->SMTPOptions = array( 'ssl' => array( 'cafile' => "$ordner/ca.pem" ) );
		if ( $umbau ) {
			$umbau( $m );
		}
	},
	99
);
foreach ( academy_einladung_rollen() as $r => $titel ) {
	if ( ! get_role( $r ) ) {
		add_role( $r, $titel, array( 'read' => true ) );
		$rollen[] = $r;
	}
}

// ---------- Versand ----------
$ok = academy_mail( 'lena@example.test', "Hallo\r\nBcc: fremd@example.test", 'Über <b>Fett</b>', array( 'Erste <script>x</script> Zeile', 'Zweite Zeile' ), 'Öffnen', 'https://example.test/?a=1&b=2' );
$m  = $post()[0] ?? null;
$pruefe( 'Mail kommt an', $ok && $m );
$pruefe( 'Verschlüsselt und angemeldet', $m['tls'] && $m['auth'] );
$pruefe( 'Umschlag und Absender stimmen', str_contains( $m['von'], "<$benutzer>" ) && preg_match( '/^From: .*<?' . preg_quote( $benutzer, '/' ) . '/m', $m['kopf'] ), $m['kopf'] );
$pruefe( 'Absendername ist der Seitenname', preg_match( '/^From: (.*)$/m', $m['kopf'], $t ) && str_contains( iconv_mime_decode( trim( $t[1] ), 0, 'UTF-8' ), academy_mail_seitenname() ), $m['kopf'] );
$pruefe( 'Keine eingeschleuste Kopfzeile', ! preg_match( '/^Bcc:/mi', $m['kopf'] ) && 1 === count( $m['an'] ), $m['kopf'] );
$pruefe( 'HTML und Text sind da', isset( $m['teile']['text/html'], $m['teile']['text/plain'] ), array_keys( $m['teile'] ) );
$pruefe( 'HTML ist maskiert', str_contains( $m['teile']['text/html'], '&lt;script&gt;' ) && ! str_contains( $m['teile']['text/html'], '<script' ) );
$pruefe( 'Textfassung hat den Link', str_contains( $m['teile']['text/plain'], 'https://example.test/?a=1&b=2' ), $m['teile']['text/plain'] );
$pruefe( 'Keine externen Bilder', ! preg_match( '/<img|url\(/i', $m['teile']['text/html'] ) );
$pruefe( 'Kein javascript-Link', ! str_contains( academy_mail_html( 'x', array( 'y' ), 'z', 'javascript:alert(1)' ), 'javascript' ) );
$pruefe( 'Zwei Empfänger werden abgelehnt', ! academy_mail( 'a@example.test,b@example.test', 'x', 'x', array( 'x' ) ) && ! $post() );

wp_mail( 'lena@example.test', 'Fremdes Plugin', "Nur <b>Text</b>\nZeile 2" );
$m = $post()[0];
$pruefe( 'Fremde Textmails bleiben Text', str_contains( $m['kopf'], 'text/plain' ) && str_contains( $m['rumpf'], 'Nur <b>Text</b>' ), $m['kopf'] );

// ---------- Fehler ----------
$start = microtime( true );
$umbau = function ( $x ) {
	$x->Password = 'falsch';
};
$ok    = academy_mail( 'lena@example.test', 'x', 'Geheimer Inhalt', array( 'Geheimer Inhalt' ) );
$f     = academy_mail_letzter_fehler();
$pruefe( 'Falsches Passwort wird erkannt', ! $ok && 'anmeldung' === $f['art'], $f );
$dump = wp_json_encode( $f, JSON_UNESCAPED_UNICODE );
$pruefe( 'Fehler enthält keine Daten', ! str_contains( $dump, 'Geheimer' ) && ! str_contains( $dump, $benutzer ) && ! str_contains( $dump, 'lena@' ) && ! str_contains( $dump, 'falsch"' ), $f );

$umbau = function ( $x ) {
	$x->Port = 1;
};
$ok    = academy_mail( 'lena@example.test', 'x', 'x', array( 'x' ) );
$pruefe( 'Unerreichbarer Server wird erkannt', ! $ok && 'verbindung' === academy_mail_letzter_fehler()['art'], academy_mail_letzter_fehler() );

$umbau = function ( $x ) {
	$x->SMTPOptions = array();
};
$ok    = academy_mail( 'lena@example.test', 'x', 'x', array( 'x' ) );
$pruefe( 'Unbekanntes Zertifikat wird abgelehnt', ! $ok && 'verbindung' === academy_mail_letzter_fehler()['art'] && ! $post(), academy_mail_letzter_fehler() );

$umbau = null;
$ok    = academy_mail( 'abgelehnt@example.test', 'x', 'x', array( 'x' ) );
$f     = academy_mail_letzter_fehler();
$pruefe( 'Abgelehnter Empfänger wird erkannt', ! $ok && 'empfaenger' === $f['art'] && ! str_contains( $f['meldung'], '@' ), $f );
$pruefe( 'Erfolg löscht den Fehler', academy_mail( 'lena@example.test', 'x', 'x', array( 'x' ) ) && null === academy_mail_letzter_fehler() );
$post();

// ---------- Einladung ----------
$marke = strtolower( wp_generate_password( 6, false ) );
$e     = academy_einladen_person( "Jörg Süß $marke", "joerg-$marke@example.test", 'academy_lernende' );
$user  = get_user_by( 'email', "joerg-$marke@example.test" );
$konten[] = $user->ID;
$m     = $post()[0];
$pruefe( 'Einladung legt Konto an', $e['konto'] && $e['mail'] && array( 'academy_lernende' ) === $user->roles, $e );
$pruefe( 'Umlaute im Benutzernamen', "joerg-suess-$marke" === $user->user_login, $user->user_login );
$pruefe( 'Betreff', str_contains( $betreff_von( $m ), 'Deine Einladung zu' ), $betreff_von( $m ) );
preg_match( '~https?://\S+action=rp~', $m['teile']['text/plain'], $t );
parse_str( (string) wp_parse_url( $t[0] ?? '', PHP_URL_QUERY ), $q );
$pruefe( 'Link gilt', check_password_reset_key( $q['key'] ?? '', $q['login'] ?? '' ) instanceof WP_User );

$altern = function ( WP_User $u, int $sekunden ) {
	list( $zeit, $hash ) = explode( ':', get_userdata( $u->ID )->user_activation_key, 2 );
	wp_update_user( array( 'ID' => $u->ID, 'user_activation_key' => ( $zeit - $sekunden ) . ':' . $hash ) );
};
$altern( $user, 7 * DAY_IN_SECONDS - 60 );
$pruefe( 'Link gilt kurz vor 7 Tagen', check_password_reset_key( $q['key'], $q['login'] ) instanceof WP_User );
$altern( $user, 120 );
$pruefe( 'Link ist nach 7 Tagen abgelaufen', 'expired_key' === ( is_wp_error( $x = check_password_reset_key( $q['key'], $q['login'] ) ) ? $x->get_error_code() : '' ) );

$normal = get_password_reset_key( get_userdata( $user->ID ) );
$altern( $user, DAY_IN_SECONDS + 60 );
$pruefe( 'Normaler Link läuft weiter nach 1 Tag ab', is_wp_error( check_password_reset_key( $normal, $user->user_login ) ) );

$ok = academy_einladung_senden( get_userdata( $user->ID ) );
preg_match( '~key=(\w+)~', $post()[0]['teile']['text/plain'], $t );
$pruefe( 'Erneut senden ersetzt den Link', $ok && is_wp_error( check_password_reset_key( $q['key'], $q['login'] ) ) && check_password_reset_key( $t[1], $q['login'] ) instanceof WP_User );
reset_password( get_userdata( $user->ID ), wp_generate_password() );
$pruefe( 'Nach dem Festlegen ist die Einladung erledigt', ! academy_einladung_offen( get_userdata( $user->ID ) ) );
$post();

$e = academy_einladen_person( 'Zweite', "JOERG-$marke@example.test", 'academy_lernende' );
$pruefe( 'Doppelte Adresse wird abgelehnt', ! $e['konto'], $e );
$e = academy_einladen_person( 'Böse', "admin-$marke@example.test", 'administrator' );
$pruefe( 'Administration ist nicht wählbar', ! $e['konto'] && ! email_exists( "admin-$marke@example.test" ), $e );
$e = academy_einladen_person( "Eva\r\nBcc: x@example.test", "eva-$marke@example.test\r\nBcc: x@example.test", 'academy_lernende' );
$pruefe( 'Zeilenumbruch in der Adresse wird abgelehnt', ! $e['konto'], $e );

file_put_contents( "$ordner/verbindungen", '' );
$b = academy_einladen_viele( "Anna A $marke, anna-$marke@example.test\r\nkaputt\nMuster, Max $marke; max-$marke@example.test\nOhne, keine-adresse", 'academy_redaktion' );
foreach ( array( 'anna', 'max' ) as $n ) {
	$konten[] = (int) email_exists( "$n-$marke@example.test" );
}
$pruefe( 'Liste: Ergebnis je Zeile', array( true, false, true, false ) === array_column( $b['ergebnisse'], 'mail' ), $b );
$pruefe( 'Liste: fehlerhafte Zeilen bleiben im Feld', "kaputt\nOhne, keine-adresse" === $b['rest'], $b['rest'] );
$pruefe( 'Liste: Name mit Komma', "Muster, Max $marke" === get_userdata( end( $konten ) )->display_name );
$pruefe( 'Liste: eine Verbindung für alle Mails', 2 === count( $post() ) && '.' === file_get_contents( "$ordner/verbindungen" ), file_get_contents( "$ordner/verbindungen" ) );

$viele = academy_einladen_viele( implode( "\n", array_fill( 0, 53, 'kaputt' ) ), 'academy_lernende' );
$pruefe( 'Liste: höchstens 50 Zeilen', 50 === count( $viele['ergebnisse'] ) && 3 === $viele['zuviel'] );

$versuche = 0;
$umbau    = function ( $x ) use ( &$versuche ) {
	++$versuche;
	$x->Port = 1;
};
$b        = academy_einladen_viele( "Eins, eins-$marke@example.test\nZwei, zwei-$marke@example.test", 'academy_lernende' );
$umbau    = null;
foreach ( array( 'eins', 'zwei' ) as $n ) {
	$konten[] = (int) email_exists( "$n-$marke@example.test" );
}
$pruefe( 'Serverausfall: Konten bleiben, Versuche hören auf', array( true, true ) === array_column( $b['ergebnisse'], 'konto' ) && ! array_filter( array_column( $b['ergebnisse'], 'mail' ) ) && 1 === $versuche, $b );
$pruefe( 'Serverausfall: Einladung bleibt offen', academy_einladung_offen( get_userdata( end( $konten ) ) ) );

// ---------- Mails von WordPress ----------
retrieve_password( "joerg-suess-$marke" );
$m = $post()[0];
$pruefe( 'Passwort-Mail ist gestaltet', isset( $m['teile']['text/html'] ) && str_contains( $betreff_von( $m ), 'Neues Passwort' ), $m['kopf'] );
preg_match( '~key=(\w+)~', $m['teile']['text/plain'], $t );
$pruefe( 'Passwort-Mail hat einen gültigen Link', check_password_reset_key( $t[1] ?? '', "joerg-suess-$marke" ) instanceof WP_User );

$name = get_option( 'blogname' );
update_option( 'blogname', '100 % Probe &amp; Co' );
wp_new_user_notification( $user->ID, null, 'user' );
update_option( 'blogname', $name );
$m = $post()[0];
$pruefe( 'Neues-Konto-Mail ist gestaltet', isset( $m['teile']['text/html'] ) && 'Dein Zugang zu 100 % Probe & Co' === $betreff_von( $m ), $betreff_von( $m ) );

// ---------- Seiten ----------
academy_seiten_anlegen();
$mitte = wp_count_posts( 'page' );
academy_seiten_anlegen();
wp_cache_flush();
$pruefe( 'Zweimal anlegen ändert nichts', (array) $mitte === (array) wp_count_posts( 'page' ) );
$pruefe( 'Seiten sind da', academy_seite_finden() && academy_seite_mit_slug( 'impressum' ) && academy_seite_mit_slug( 'datenschutz' ) );
$pruefe( 'Checkliste ist vollständig', count( academy_einrichtung_punkte() ) >= 10 );
$pruefe( 'Checkliste zeigt keine Geheimnisse', ! str_contains( wp_json_encode( academy_einrichtung_punkte(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $passwort ) );

echo "\n$zahl Prüfungen, $fehler Fehler\n";
exit( $fehler ? 1 : 0 );

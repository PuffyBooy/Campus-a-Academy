<?php
/**
 * Hilfen, Einstellungen, Adressen und Ablauf einer Anfrage.
 *
 * Diese Datei legt nur Funktionen an und lädt die Module. Erst academy_start() in index.php beantwortet
 * eine Anfrage. Tests können sie deshalb laden: define( 'ACADEMY', 'test' ); require 'kern/start.php';
 */

defined( 'ACADEMY' ) || exit;

define( 'ACADEMY_PFAD', dirname( __DIR__ ) . '/' );
const ACADEMY_MAXFRAGEN = 8;

/** Fehler mit einem Text, der so auf der Seite stehen darf. */
class AcademyFehler extends RuntimeException {}

date_default_timezone_set( 'Europe/Vienna' );
mb_internal_encoding( 'UTF-8' );

// ---------- config.php ----------

/** Alle Werte aus config.php oder null, wenn es sie noch nicht gibt. Die Installation kann eigene Werte vorgeben. */
function academy_config_laden( ?array $neu = null ): ?array {
	static $config = false;
	if ( null !== $neu ) {
		$config = $neu;
	} elseif ( false === $config ) {
		$datei  = ACADEMY_PFAD . 'config.php';
		$config = is_file( $datei ) ? require $datei : null;
		if ( null !== $config && ! is_array( $config ) ) {
			throw new RuntimeException( 'config.php gibt kein Array zurück' );
		}
	}
	return $config;
}

/** academy_config( 'mail.host', 'localhost' ) */
function academy_config( string $name, $vorgabe = null ) {
	$wert = academy_config_laden();
	foreach ( explode( '.', $name ) as $teil ) {
		if ( ! is_array( $wert ) || ! isset( $wert[ $teil ] ) ) {
			return $vorgabe;
		}
		$wert = $wert[ $teil ];
	}
	return $wert;
}

// ---------- Einstellungen in der Datenbank ----------

function academy_vorgaben(): array {
	return array(
		'gesperrt'      => true,
		'registrierung' => false,
		'ki_modell'     => 'claude-sonnet-5-6',
		'limit_person'  => 30,
		'limit_gesamt'  => 500,
		'impressum'     => '',
		'datenschutz'   => '',
		// Merker des Servers, keine Einstellungen:
		'schema'        => 0,
		'aufgeraeumt'   => '',
		'ki_fehler'     => null, // array( 'zeit' => Sekunden, 'grund' => Text )
	);
}

/** Zwischenspeicher für eine Anfrage. true liest neu ein. */
function &academy_optionen( bool $neu = false ): array {
	static $werte = null;
	if ( null === $werte || $neu ) {
		$werte = array();
		if ( academy_config_laden() ) {
			foreach ( academy_db()->query( 'SELECT name, wert FROM ' . academy_t( 'optionen' ) ) as $z ) {
				$werte[ $z['name'] ] = json_decode( $z['wert'], true );
			}
		}
	}
	return $werte;
}

function academy_option( string $name ) {
	return academy_optionen()[ $name ] ?? academy_vorgaben()[ $name ] ?? null;
}

/** Speichert eine Einstellung. Unbrauchbare Werte lösen einen AcademyFehler mit Text für die Seite aus. */
function academy_option_setzen( string $name, $wert ): void {
	if ( ! array_key_exists( $name, academy_vorgaben() ) ) {
		throw new InvalidArgumentException( "Unbekannte Einstellung $name" );
	}
	switch ( $name ) {
		case 'gesperrt':
		case 'registrierung':
			$wert = filter_var( $wert, FILTER_VALIDATE_BOOLEAN );
			break;
		case 'ki_modell':
			$wert = is_string( $wert ) ? trim( $wert ) : '';
			if ( ! preg_match( '/^claude-[a-z0-9][a-z0-9.\-]{1,60}$/D', $wert ) ) {
				throw new AcademyFehler( 'Dieses KI-Modell sieht nicht richtig aus. Der Name beginnt mit claude-.' );
			}
			break;
		case 'limit_person':
		case 'limit_gesamt':
			$hoechstens = 'limit_person' === $name ? 1000 : 100000;
			$wert       = filter_var( $wert, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0, 'max_range' => $hoechstens ) ) );
			if ( false === $wert ) {
				throw new AcademyFehler( "Das Tageslimit muss eine ganze Zahl zwischen 0 und $hoechstens sein." );
			}
			break;
		case 'impressum':
		case 'datenschutz':
			$wert = academy_text( str_replace( array( "\r\n", "\r" ), "\n", is_string( $wert ) ? $wert : '' ) );
			if ( mb_strlen( $wert ) > 50000 ) {
				throw new AcademyFehler( 'Dieser Text ist zu lang.' );
			}
			break;
	}
	academy_db()->prepare( 'INSERT INTO ' . academy_t( 'optionen' ) . ' (name, wert) VALUES (?, ?) ON DUPLICATE KEY UPDATE wert = VALUES(wert)' )
		->execute( array( $name, json_encode( $wert, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE ) ) );
	$werte          = &academy_optionen();
	$werte[ $name ] = $wert;
}

// ---------- Texte ----------

/** Für jede Ausgabe in HTML, auch in Attributen mit Anführungszeichen. */
function e( $text ): string {
	return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

/** Entfernt nur, was in keinem Text etwas verloren hat: kaputtes UTF-8 und Steuerzeichen. */
function academy_text( string $text ): string {
	return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', mb_scrub( $text, 'UTF-8' ) );
}

/** Ein Textfeld aus einem Formular, ohne Leerraum am Rand. Alles andere als Text wird leer. */
function academy_feld( string $name ): string {
	$wert = $_POST[ $name ] ?? '';
	return is_string( $wert ) ? (string) preg_replace( '/^\s+|\s+$/u', '', academy_text( $wert ) ) : '';
}

/** Klartext mit Leerzeilen wird zu HTML-Absätzen. */
function academy_absaetze( string $text ): string {
	$html = '';
	foreach ( preg_split( '/\n\s*\n/', trim( str_replace( "\r", '', $text ) ), -1, PREG_SPLIT_NO_EMPTY ) as $absatz ) {
		$html .= '<p>' . nl2br( e( trim( $absatz ) ), false ) . '</p>';
	}
	return $html;
}

/** Zeit für die Datenbank. Alle DATETIME-Spalten stehen in der Zeit von Wien. */
function academy_jetzt(): string {
	return date( 'Y-m-d H:i:s' );
}

// ---------- Rollen und Aufgaben ----------

/** Alle Rollen des Interview-Trainers samt Geheimnissen. Nur am Server verwenden. */
function academy_rollen(): array {
	static $rollen = null;
	return $rollen ??= require ACADEMY_PFAD . 'daten/rollen.php';
}

function academy_rolle( string $id ): ?array {
	return array_column( academy_rollen(), null, 'id' )[ $id ] ?? null;
}

/** Nur die Felder, die Lernende vor dem Gespräch sehen dürfen. */
function academy_rollen_oeffentlich(): array {
	$felder = array_flip( array( 'id', 'name', 'amt', 'art', 'stufe', 'ini', 'lage', 'akte', 'ziel', 'start' ) );
	return array_map( fn( $r ) => array_intersect_key( $r, $felder ), academy_rollen() );
}

function academy_aufgaben(): array {
	static $aufgaben = null;
	return $aufgaben ??= require ACADEMY_PFAD . 'daten/aufgaben.php';
}

function academy_aufgabe( string $id ): ?array {
	return array_column( academy_aufgaben(), null, 'id' )[ $id ] ?? null;
}

// ---------- Adressen ----------

/** Ordner der Website in der Adresse, ohne Schrägstrich am Ende. Leer, wenn sie in der Wurzel liegt. */
function academy_basis(): string {
	$adresse = academy_config( 'adresse' );
	return null !== $adresse
		? rtrim( (string) parse_url( $adresse, PHP_URL_PATH ), '/' )
		: rtrim( str_replace( '\\', '/', dirname( $_SERVER['SCRIPT_NAME'] ?? '/' ) ), '/' );
}

/**
 * Adresse zum Verlinken, etwa academy_url( '/konto' ) oder academy_url( '/app/academy.css' ).
 * Für Mails $voll = true: Dann steht die Domain aus config.php davor, nie die aus der Anfrage.
 */
function academy_url( string $pfad = '/', bool $voll = false ): string {
	if ( $voll ) {
		$adresse = academy_config( 'adresse' );
		if ( ! $adresse ) {
			throw new RuntimeException( 'In config.php fehlt adresse' );
		}
		return rtrim( $adresse, '/' ) . '/' . ltrim( $pfad, '/' );
	}
	return academy_basis() . '/' . ltrim( $pfad, '/' );
}

/** Pfad der Anfrage innerhalb der Website, zum Beispiel /konto. */
function academy_pfad(): string {
	$pfad = rawurldecode( explode( '?', $_SERVER['REQUEST_URI'] ?? '/', 2 )[0] );
	foreach ( array( academy_basis(), rtrim( str_replace( '\\', '/', dirname( $_SERVER['SCRIPT_NAME'] ?? '/' ) ), '/' ) ) as $basis ) {
		if ( '' !== $basis && ( $pfad === $basis || str_starts_with( $pfad, $basis . '/' ) ) ) {
			$pfad = substr( $pfad, strlen( $basis ) );
			break;
		}
	}
	return '/' . ltrim( $pfad, '/' );
}

/** Prüft ein Ziel innerhalb der Website. Fremde Adressen werden zur Startseite. */
function academy_ziel( $pfad ): string {
	return is_string( $pfad ) && preg_match( '#^/(?![/\\\\])[^\\\\\x00-\x20\x7F]*$#D', $pfad ) ? $pfad : '/';
}

/** Leitet innerhalb der Website weiter und beendet die Anfrage. */
function academy_weiter( string $pfad, int $status = 303 ): never {
	header( 'Location: ' . academy_url( academy_ziel( $pfad ) ), true, $status );
	exit;
}

/** Ob die Anfrage selbst über HTTPS kam. Hinter einem Proxy steht das nur in einer Kopfzeile. */
function academy_https(): bool {
	return in_array( strtolower( (string) ( $_SERVER['HTTPS'] ?? '' ) ), array( 'on', '1' ), true )
		|| '443' === (string) ( $_SERVER['SERVER_PORT'] ?? '' )
		|| str_starts_with( strtolower( (string) ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' ) ), 'https' );
}

// ---------- Antworten ----------

/** Einmaliger Wert für <script nonce="…">. */
function academy_nonce(): string {
	static $nonce = null;
	return $nonce ??= base64_encode( random_bytes( 18 ) );
}

function academy_json( $daten, int $status = 200 ): never {
	http_response_code( $status );
	header( 'Content-Type: application/json; charset=utf-8' );
	echo json_encode( $daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR );
	exit;
}

function academy_fehler_json( string $code, int $status, string $text ): never {
	academy_json( array( 'fehler' => array( 'code' => $code, 'text' => $text ) ), $status );
}

/** Zeigt eine Fehlerseite und beendet die Anfrage. Adressen unter /api/ bekommen JSON. */
function academy_fehlerseite( int $status, string $text = '' ): never {
	$titel = array(
		403 => 'Hier kommst du nicht weiter',
		404 => 'Diese Seite gibt es nicht',
		405 => 'Das geht hier nicht',
		429 => 'Zu viele Versuche',
	)[ $status ] ?? 'Das hat nicht geklappt';
	$text  = '' !== $text ? $text : ( array(
		403 => 'Dein Konto darf diese Seite nicht öffnen.',
		404 => 'Vielleicht ist der Link alt oder die Adresse hat einen Tippfehler.',
		429 => 'Warte ein paar Minuten und versuch es dann noch einmal.',
	)[ $status ] ?? 'Geh zurück und versuch es noch einmal.' );
	if ( str_starts_with( academy_pfad(), '/api/' ) ) {
		academy_fehler_json( 403 === $status ? 'anmeldung' : 'eingabe', $status, $text );
	}
	academy_seite( $titel, '<div class="formular k pad"><h1>' . e( $titel ) . '</h1><p>' . e( $text ) . '</p><p><a class="b" href="' . e( academy_url( '/' ) ) . '">Zur Startseite</a></p></div>', array( 'status' => $status ) );
	exit;
}

/** Erledigt etwas, nachdem die Antwort beim Browser ist. So verrät die Dauer nicht, ob eine Mail hinausging. */
function academy_danach( ?callable $was = null ): array {
	static $liste = array();
	if ( $was ) {
		$liste[] = $was;
	}
	return $liste;
}

/** Panne: so wenig wie möglich verwenden, denn auch Datenbank oder Module können fehlen. */
function academy_panne( Throwable $f ): void {
	// Meldungen der Datenbank enthalten manchmal Werte aus der Anfrage, etwa eine Mailadresse.
	$text = $f instanceof PDOException ? 'Datenbankfehler ' . $f->getCode() . ' ' . ( $f->errorInfo[1] ?? '' ) : $f->getMessage();
	error_log( 'Academy: ' . get_class( $f ) . ' ' . $text . ' in ' . $f->getFile() . ':' . $f->getLine() );
	if ( 'cli' === PHP_SAPI ) {
		fwrite( STDERR, "$f\n" );
		exit( 1 );
	}
	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}
	if ( headers_sent() ) {
		return;
	}
	http_response_code( 500 );
	header_remove( 'Location' );
	if ( str_starts_with( academy_pfad(), '/api/' ) ) {
		header( 'Content-Type: application/json; charset=utf-8' );
		echo '{"fehler":{"code":"netz","text":"Am Server ist etwas schiefgegangen. Versuch es in ein paar Minuten noch einmal."}}';
		return;
	}
	header( 'Content-Type: text/html; charset=utf-8' );
	$hinweis = defined( 'ACADEMY_FEHLT' ) ? '<p>Die Installation ist unvollständig. Es fehlt die Datei kern/' . e( ACADEMY_FEHLT ) . '.php. Lade den Ordner noch einmal ganz hoch.</p>' : '';
	echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="robots" content="noindex"><title>Panne</title>'
		. '<body style="font:18px/1.5 sans-serif;max-width:34em;margin:15vh auto;padding:0 20px"><h1>Hier ist etwas schiefgegangen</h1>'
		. '<p>Die Seite ist gerade nicht erreichbar. Versuch es in ein paar Minuten noch einmal.</p>' . $hinweis . '</body></html>';
}

// ---------- Adressen und Rechte ----------

/** Sammelt alle Adressen. Ohne $was liefert die Funktion die Liste. */
function academy_route( string $art = '', string $pfad = '', ?callable $was = null, ?string $recht = null ): array {
	static $routen = array();
	if ( $was ) {
		$routen[ $pfad ][ $art ] = array( $was, $recht );
	}
	return $routen;
}

/** Schickt Fremde zur Anmeldung und danach dorthin zurück, wo sie hinwollten. */
function academy_zur_anmeldung(): never {
	if ( str_starts_with( academy_pfad(), '/api/' ) ) {
		academy_fehler_json( 'anmeldung', 401, 'Deine Anmeldung ist abgelaufen. Lade die Seite neu und melde dich an.' );
	}
	$ziel = '';
	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] && '/' !== academy_pfad() ) {
		$ziel = '?ziel=' . rawurlencode( academy_pfad() . ( '' !== ( $_SERVER['QUERY_STRING'] ?? '' ) ? '?' . $_SERVER['QUERY_STRING'] : '' ) );
	}
	academy_weiter( '/anmelden' . $ziel, 302 );
}

/** Beantwortet die Anfrage. */
function academy_start(): void {
	ini_set( 'display_errors', '0' );
	ini_set( 'log_errors', '1' );
	ignore_user_abort( true );
	ob_start();
	set_exception_handler( 'academy_panne' );
	register_shutdown_function( 'academy_schluss' );

	if ( defined( 'ACADEMY_FEHLT' ) ) {
		throw new RuntimeException( 'Es fehlt die Datei kern/' . ACADEMY_FEHLT . '.php' );
	}
	$pfad = academy_pfad();
	$art  = $_SERVER['REQUEST_METHOD'] ?? 'GET';
	$art  = 'HEAD' === $art ? 'GET' : $art;
	academy_https_erzwingen();

	$fertig = null !== academy_config_laden();
	if ( $fertig ) {
		academy_schema_pruefen();
	}
	academy_kopfzeilen( $pfad );
	if ( ! $fertig && '/installieren' !== $pfad && ! str_starts_with( $pfad, '/installieren/' ) ) {
		academy_weiter( '/installieren', 302 );
	}

	$routen = academy_route();
	if ( ! isset( $routen[ $pfad ] ) ) {
		$kurz = '/index.php' === $pfad ? '/' : ( rtrim( $pfad, '/' ) ?: '/' );
		if ( 'GET' === $art && $kurz !== $pfad && isset( $routen[ $kurz ] ) ) {
			academy_weiter( $kurz, 301 );
		}
		if ( academy_option( 'gesperrt' ) && ! academy_ich() ) {
			academy_zur_anmeldung();
		}
		academy_fehlerseite( 404 );
	}
	if ( ! isset( $routen[ $pfad ][ $art ] ) ) {
		header( 'Allow: ' . implode( ', ', array_keys( $routen[ $pfad ] ) ) );
		academy_fehlerseite( 405 );
	}
	list( $was, $recht ) = $routen[ $pfad ][ $art ];

	if ( null === $recht ? academy_option( 'gesperrt' ) && ! academy_ich() : 'offen' !== $recht && ! academy_ich() ) {
		academy_zur_anmeldung();
	}
	if ( 'POST' === $art && ! academy_token_stimmt() ) {
		if ( str_starts_with( $pfad, '/api/' ) ) {
			academy_fehler_json( 'anmeldung', 401, 'Deine Anmeldung hat sich geändert. Lade die Seite neu.' );
		}
		academy_fehlerseite( 403, 'Das Formular ist abgelaufen. Geh zurück, lade die Seite neu und schick es noch einmal ab.' );
	}
	if ( null !== $recht && 'offen' !== $recht && ! academy_darf( $recht ) ) {
		academy_fehlerseite( 403 );
	}
	if ( $fertig && academy_option( 'aufgeraeumt' ) !== date( 'Y-m-d' ) ) {
		academy_danach( 'academy_aufraeumen' );
	}
	$was();
}

/** Läuft immer zuletzt, auch nach exit. */
function academy_schluss(): void {
	$fehler = error_get_last();
	if ( $fehler && ( $fehler['type'] & ( E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR ) ) ) {
		academy_panne( new RuntimeException( 'Abbruch durch PHP' ) );
		return;
	}
	$liste = academy_danach();
	if ( ! $liste ) {
		return;
	}
	// Ohne fastcgi_finish_request() weiß der Browser nur über die Länge, dass die Antwort fertig ist.
	while ( ob_get_level() > 1 && @ob_end_flush() ) {
		continue;
	}
	if ( ! function_exists( 'fastcgi_finish_request' ) && 1 === ob_get_level() && ! headers_sent() && ! ini_get( 'zlib.output_compression' ) ) {
		header( 'Content-Length: ' . ob_get_length() );
		header( 'Connection: close' );
	}
	while ( ob_get_level() > 0 && @ob_end_flush() ) {
		continue;
	}
	flush();
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		fastcgi_finish_request();
	}
	foreach ( $liste as $was ) {
		try {
			$was();
		} catch ( Throwable $f ) {
			error_log( 'Academy: ' . get_class( $f ) . ' nach der Antwort in ' . $f->getFile() . ':' . $f->getLine() );
		}
	}
}

/** Steht in config.php eine Adresse mit https, gilt sie für alle. */
function academy_https_erzwingen(): void {
	if ( ! str_starts_with( (string) academy_config( 'adresse', '' ), 'https://' ) ) {
		return;
	}
	$merken = static fn( int $bis ) => setcookie( 'academy_https', '1', array( 'expires' => $bis, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax' ) );
	$schon  = isset( $_COOKIE['academy_https'] );
	if ( academy_https() ) {
		if ( $schon ) {
			$merken( 1 ); // PHP erkennt HTTPS, der Vermerk für stumme Proxys ist nicht nötig.
		}
		return;
	}
	// Manche Proxys nehmen HTTPS an und sagen es PHP nicht. Kommt der Browser mit dem Vermerk wieder, ist das so ein Fall.
	// Er erneuert sich mit jeder Anfrage, denn eine Umleitung mitten im Speichern würde die Daten verlieren.
	$merken( time() + 7 * 86400 );
	if ( $schon ) {
		return;
	}
	$ziel  = academy_ziel( academy_pfad() );
	$frage = (string) ( $_SERVER['QUERY_STRING'] ?? '' );
	header( 'Location: ' . academy_url( $ziel, true ) . ( '' !== $frage ? '?' . $frage : '' ), true, 'POST' === $_SERVER['REQUEST_METHOD'] ? 303 : 302 );
	header( 'Cache-Control: no-store' );
	exit;
}

function academy_kopfzeilen( string $pfad ): void {
	$nonce = academy_nonce();
	header_remove( 'X-Powered-By' );
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'Cache-Control: private, no-store' );
	header(
		"Content-Security-Policy: default-src 'none'; script-src 'self' 'nonce-$nonce'; "
		// Eigene Stile nur aus Dateien, style-Attribute sind erlaubt.
		. "style-src 'self' 'unsafe-inline'; style-src-elem 'self'; img-src 'self' data:; font-src 'self'; media-src 'self'; connect-src 'self'; "
		. "frame-src https://www.youtube-nocookie.com; form-action 'self'; base-uri 'none'; frame-ancestors 'none'"
	);
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Frame-Options: DENY' );
	// YouTube spielt Videos nur, wenn es die Domain der Seite erfährt.
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'Permissions-Policy: camera=(), geolocation=(), payment=(), microphone=(self)' );
	header( 'Cross-Origin-Opener-Policy: same-origin' );
	if ( academy_https() ) {
		header( 'Strict-Transport-Security: max-age=2592000' );
	}
	if ( academy_option( 'gesperrt' ) || ! in_array( $pfad, array( '/', '/impressum', '/datenschutz' ), true ) ) {
		header( 'X-Robots-Tag: noindex, nofollow' );
	}
}

// ---------- Module ----------

foreach ( array( 'db', 'schema', 'sitzung', 'zugang', 'stand', 'ki', 'trainer', 'abgabe', 'datenschutz', 'rahmen', 'app', 'mail', 'verwaltung', 'installieren' ) as $academy_teil ) {
	if ( is_file( __DIR__ . "/$academy_teil.php" ) ) {
		require_once __DIR__ . "/$academy_teil.php";
	} elseif ( ! getenv( 'ACADEMY_ENTWICKLUNG' ) && ! defined( 'ACADEMY_FEHLT' ) ) {
		// Solange noch an Modulen gebaut wird: Umgebungsvariable ACADEMY_ENTWICKLUNG=1 setzen.
		define( 'ACADEMY_FEHLT', $academy_teil );
	}
}
unset( $academy_teil );

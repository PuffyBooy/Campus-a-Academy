<?php
/** Werkzeug für tests/server.php: Server starten, Browser spielen, vergleichen. */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$GLOBALS['test'] = array( 'gut' => 0, 'schlecht' => 0, 'prozesse' => array() );

function pruefe( string $name, $ist, $soll = true ): void {
	$ok = $ist === $soll;
	++$GLOBALS['test'][ $ok ? 'gut' : 'schlecht' ];
	if ( $ok && ! getenv( 'ACADEMY_TEST_ALLES' ) ) {
		return;
	}
	echo ( $ok ? 'ok      ' : 'FEHLER  ' ) . $name . "\n";
	if ( ! $ok ) {
		$zeig = fn( $w ) => mb_substr( (string) json_encode( $w, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE ), 0, 600 );
		echo '        soll ' . $zeig( $soll ) . "\n        ist  " . $zeig( $ist ) . "\n";
	}
}

function kopiere( string $von, string $nach ): void {
	mkdir( $nach, 0700, true );
	foreach ( scandir( $von ) as $n ) {
		if ( '.' !== $n && '..' !== $n ) {
			is_dir( "$von/$n" ) ? kopiere( "$von/$n", "$nach/$n" ) : copy( "$von/$n", "$nach/$n" );
		}
	}
}

function loesche( string $ordner ): void {
	foreach ( is_dir( $ordner ) ? scandir( $ordner ) : array() as $n ) {
		if ( '.' !== $n && '..' !== $n ) {
			is_dir( "$ordner/$n" ) && ! is_link( "$ordner/$n" ) ? loesche( "$ordner/$n" ) : unlink( "$ordner/$n" );
		}
	}
	@rmdir( $ordner );
}

function freier_port(): int {
	$s    = stream_socket_server( 'tcp://127.0.0.1:0' );
	$port = (int) substr( strrchr( stream_socket_get_name( $s, false ), ':' ), 1 );
	fclose( $s );
	return $port;
}

/** Startet php -S. Ohne $skript liefert der Server jede Datei aus, als gäbe es keine .htaccess. */
function starte( int $port, string $wurzel, string $skript, array $umgebung, string $log ): void {
	$rohr = array();
	$cmd  = array_merge( array( PHP_BINARY, '-d', 'display_errors=1', '-S', "127.0.0.1:$port", '-t', $wurzel ), '' === $skript ? array() : array( $skript ) );
	$p    = proc_open( $cmd, array( array( 'file', '/dev/null', 'r' ), array( 'file', $log, 'a' ), array( 'file', $log, 'a' ) ), $rohr, $wurzel, $umgebung + array( 'PHP_CLI_SERVER_WORKERS' => '12', 'no_proxy' => '127.0.0.1' ) + getenv() );
	$GLOBALS['test']['prozesse'][] = $p;
	for ( $i = 0; $i < 100; $i++ ) {
		$s = @fsockopen( '127.0.0.1', $port );
		if ( $s ) {
			fclose( $s );
			return;
		}
		usleep( 50000 );
	}
	throw new RuntimeException( "Server auf Port $port startet nicht" );
}

/** Eine Person im Browser: eigene Cookies, keine automatischen Weiterleitungen. */
class Besuch {
	public array $kekse = array();
	public string $token = '';

	public function __construct( private string $basis, private array $kopf = array() ) {}

	public function griff( string $weg, $daten = null, array $kopf = array() ) {
		$c = curl_init( $this->basis . $weg );
		curl_setopt_array( $c, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 90, CURLOPT_COOKIE => implode( '; ', array_map( fn( $k, $v ) => "$k=$v", array_keys( $this->kekse ), $this->kekse ) ) ) );
		if ( null !== $daten ) {
			curl_setopt( $c, CURLOPT_POSTFIELDS, is_string( $daten ) ? $daten : http_build_query( $daten ) );
		}
		curl_setopt( $c, CURLOPT_HTTPHEADER, array_merge( $this->kopf, $kopf ) );
		return $c;
	}

	public function lies( $c, string $roh ): array {
		$n = curl_getinfo( $c, CURLINFO_HEADER_SIZE );
		$k = substr( $roh, 0, $n );
		$t = substr( $roh, $n );
		preg_match_all( '/^set-cookie: ([^=]+)=([^;\r\n]*)/mi', $k, $m );
		foreach ( $m[1] as $i => $name ) {
			if ( '' === $m[2][ $i ] || 'deleted' === $m[2][ $i ] ) {
				unset( $this->kekse[ $name ] );
			} else {
				$this->kekse[ $name ] = $m[2][ $i ];
			}
		}
		if ( preg_match( '/name="token" value="([0-9a-f]{64})"/', $t, $o ) ) {
			$this->token = $o[1];
		}
		return array( 'status' => curl_getinfo( $c, CURLINFO_RESPONSE_CODE ), 'ziel' => preg_match( '/^location: (.*?)\r?$/mi', $k, $o ) ? $o[1] : '', 'kopf' => $k, 'text' => $t, 'json' => json_decode( $t, true ) );
	}

	public function hole( string $weg, $daten = null, array $kopf = array() ): array {
		$c = $this->griff( $weg, $daten, $kopf );
		return $this->lies( $c, (string) curl_exec( $c ) );
	}

	/** Öffnet die Seite wie ein Mensch und schickt dann ihr Formular ab. */
	public function formular( string $weg, array $daten, string $seite = '' ): array {
		$this->hole( '' !== $seite ? $seite : $weg );
		return $this->hole( $weg, array( 'token' => $this->token ) + $daten );
	}

	public function anmelden( string $email, string $passwort = PASSWORT, string $ziel = '' ): array {
		$a = $this->formular( '/anmelden', array( 'email' => $email, 'passwort' => $passwort ) + ( '' === $ziel ? array() : array( 'ziel' => $ziel ) ) );
		if ( 303 === $a['status'] ) {
			$this->hole( '/konto' );
		}
		return $a;
	}

	public function apikopf(): array {
		return array( 'content-type: application/json', 'x-academy-token: ' . $this->token );
	}

	public function api( string $weg, array $daten ): array {
		return $this->hole( '/api' . $weg, json_encode( $daten ), $this->apikopf() );
	}
}

/** Schickt alle Anfragen zugleich ab. Liefert die Antworten in derselben Reihenfolge. */
function zugleich( array $paare ): array {
	$multi = curl_multi_init();
	foreach ( $paare as list( , $c ) ) {
		curl_multi_add_handle( $multi, $c );
	}
	do {
		curl_multi_exec( $multi, $laeuft );
		curl_multi_select( $multi, 0.2 );
	} while ( $laeuft );
	return array_map( fn( $p ) => $p[0]->lies( $p[1], (string) curl_multi_getcontent( $p[1] ) ), $paare );
}

<?php
/** Lernstand speichern und laden. Texte bleiben, wie sie sind. Die App maskiert sie bei der Ausgabe. */

defined( 'ACADEMY' ) || exit;

const ACADEMY_STAND_MAX = 200 * 1024;

academy_route( 'POST', '/api/stand', 'academy_api_stand', 'lernen' );

/** Daten aus einer Anfrage der App. */
function academy_api_daten(): array {
	$roh   = (string) file_get_contents( 'php://input', false, null, 0, 2 * 1024 * 1024 );
	$daten = json_decode( $roh, true, 32 );
	if ( JSON_ERROR_UTF16 === json_last_error() ) {
		// Schneidet ein Textfeld mitten durch ein Emoji, schickt der Browser eine halbe Angabe wie \ud83c.
		$daten = json_decode(
			(string) preg_replace_callback(
				'/\\\\(?:u[dD][89abAB][0-9a-fA-F]{2}\\\\u[dD][c-fC-F][0-9a-fA-F]{2}|(u[dD][89a-fA-F][0-9a-fA-F]{2})|.)/s',
				fn( $m ) => isset( $m[1] ) ? '\ufffd' : $m[0],
				$roh
			),
			true,
			32
		);
	}
	if ( ! is_array( $daten ) ) {
		academy_fehler_json( 'eingabe', 400, 'Die Anfrage kann nicht gelesen werden.' );
	}
	return $daten;
}

function academy_api_stand(): void {
	$stand = academy_api_daten()['stand'] ?? null;
	if ( strlen( json_encode( $stand, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) > ACADEMY_STAND_MAX ) {
		academy_fehler_json( 'eingabe', 400, 'Dein Lernstand ist zu groß zum Speichern. Kürze einen deiner Texte.' );
	}
	$neu = academy_stand_pruefen( $stand );
	if ( null === $neu || ! academy_stand_speichern( (int) academy_ich()['id'], $neu ) ) {
		academy_fehler_json( 'eingabe', 400, 'Dein Lernstand hat eine unbekannte Form.' );
	}
	academy_json( array( 'ok' => true ) );
}

/**
 * Lernstand für die App oder null, wenn noch nichts gespeichert ist.
 * ok, txt und sch.x sind Objekte, sonst würde aus {"0":1} in JSON eine Liste.
 */
function academy_stand( int $konto_id ): ?array {
	$q = academy_db()->prepare( 'SELECT stand FROM ' . academy_t( 'staende' ) . ' WHERE konto_id = ?' );
	$q->execute( array( $konto_id ) );
	$stand = json_decode( (string) $q->fetchColumn(), true );
	if ( ! is_array( $stand ) || ! $stand ) {
		return null;
	}
	$stand            += academy_stand_leer();
	$stand['ok']       = (object) $stand['ok'];
	$stand['txt']      = (object) $stand['txt'];
	$stand['sch']['x'] = (object) $stand['sch']['x'];
	return $stand;
}

function academy_stand_leer(): array {
	return array(
		'ok'   => array(),
		'txt'  => array(),
		'sch'  => array( 'id' => 'meldung', 'x' => array() ),
		'fall' => array( 'u' => '', 'ti' => '', 'x' => '', 'b' => '', 'q' => '' ),
		'tr'      => null,
		'schicht' => null,
	);
}

/** Prüft eine Zuordnung kurzer Schlüssel zu Werten. */
function academy_stand_zuordnung( $wert, callable $je ): ?array {
	if ( ! is_array( $wert ) || count( $wert ) > 300 ) {
		return null;
	}
	$sauber = array();
	foreach ( $wert as $k => $v ) {
		$v = $je( $v );
		if ( null === $v || ! preg_match( '/^[A-Za-z0-9_-]{1,40}$/D', (string) $k ) ) {
			return null;
		}
		$sauber[ $k ] = $v;
	}
	return $sauber;
}

/** Säubert den Trainer, dessen Inhalt der App gehört: nur einfache Werte, begrenzte Tiefe. */
function academy_stand_frei( $wert, int $tiefe = 0 ) {
	if ( is_string( $wert ) ) {
		return academy_text( $wert );
	}
	if ( ! is_array( $wert ) ) {
		return is_scalar( $wert ) ? $wert : null;
	}
	if ( $tiefe > 5 ) {
		return null;
	}
	$sauber = array();
	foreach ( $wert as $k => $v ) {
		if ( is_int( $k ) || preg_match( '/^[A-Za-z0-9_-]{1,40}$/D', $k ) ) {
			$sauber[ $k ] = academy_stand_frei( $v, $tiefe + 1 );
		}
	}
	return $sauber;
}

/** Prüft die Form aus dem Vertrag. Fehlende Teile fehlen auch im Ergebnis. null bedeutet: ungültig. */
function academy_stand_pruefen( $stand ): ?array {
	if ( ! is_array( $stand ) || ! $stand || array_diff_key( $stand, academy_stand_leer() ) ) {
		return null;
	}
	$text   = fn( $v ) => is_string( $v ) ? academy_text( $v ) : null;
	$sauber = array();

	if ( array_key_exists( 'ok', $stand ) ) {
		$ok = academy_stand_zuordnung( $stand['ok'], fn( $v ) => null === $v || is_scalar( $v ) ? (int) (bool) $v : null );
		if ( null === $ok ) {
			return null;
		}
		$sauber['ok'] = array_filter( $ok );
	}
	if ( array_key_exists( 'txt', $stand ) ) {
		$sauber['txt'] = academy_stand_zuordnung( $stand['txt'], $text );
		if ( null === $sauber['txt'] ) {
			return null;
		}
	}
	if ( array_key_exists( 'sch', $stand ) ) {
		$x  = is_array( $stand['sch'] ) ? academy_stand_zuordnung( $stand['sch']['x'] ?? array(), $text ) : null;
		$id = $stand['sch']['id'] ?? null;
		if ( null === $x || ! is_string( $id ) || ! academy_aufgabe( $id ) || array_diff_key( $x, array_flip( array_column( academy_aufgaben(), 'id' ) ) ) ) {
			return null;
		}
		$sauber['sch'] = array( 'id' => $id, 'x' => $x );
	}
	if ( isset( $stand['fall'] ) ) {
		$fall = academy_stand_zuordnung( $stand['fall'], $text );
		$leer = academy_stand_leer()['fall'];
		if ( null === $fall || array_diff_key( $fall, $leer ) ) {
			return null;
		}
		$sauber['fall'] = $fall + $leer;
	}
	if ( array_key_exists( 'tr', $stand ) ) {
		$tr = $stand['tr'];
		if ( null !== $tr ) {
			if ( ! is_array( $tr ) || ! is_string( $tr['id'] ?? null ) || ! academy_rolle( $tr['id'] ) ) {
				return null;
			}
			$tr = academy_stand_frei( $tr );
		}
		$sauber['tr'] = $tr;
	}
	if ( array_key_exists( 'schicht', $stand ) ) {
		$s = $stand['schicht'];
		if ( null !== $s && ( ! is_array( $s ) || academy_auftrag()['id'] !== ( $s['id'] ?? null ) ) ) {
			return null;
		}
		$sauber['schicht'] = null === $s ? null : academy_stand_frei( $s );
	}
	return $sauber;
}

/** Speichert und vereint dabei ok und die einzelnen Texte mit dem, was schon da ist. $neu kommt aus academy_stand_pruefen(). */
function academy_stand_speichern( int $konto_id, array $neu ): bool {
	return academy_transaktion(
		function ( PDO $db ) use ( $konto_id, $neu ) {
			$t = academy_t( 'staende' );
			// Die Zeile muss da sein, damit FOR UPDATE auch zwei erste Speicherungen hintereinander reiht.
			$db->prepare( "INSERT INTO $t (konto_id, stand, geaendert) VALUES (?, '{}', ?) ON DUPLICATE KEY UPDATE konto_id = VALUES(konto_id)" )->execute( array( $konto_id, academy_jetzt() ) );
			$q = $db->prepare( "SELECT stand FROM $t WHERE konto_id = ? FOR UPDATE" );
			$q->execute( array( $konto_id ) );
			$alt        = json_decode( (string) $q->fetchColumn(), true ) ?: array();
			$ganz       = $neu + $alt + academy_stand_leer();
			$ganz['ok'] = ( $neu['ok'] ?? array() ) + ( $alt['ok'] ?? array() );
			// Texte einzeln vereinen: Ein zweites offenes Gerät schickt nur, was sich dort geändert hat.
			$ganz['txt']      = ( $neu['txt'] ?? array() ) + ( $alt['txt'] ?? array() );
			$ganz['sch']['x'] = ( $neu['sch']['x'] ?? array() ) + ( $alt['sch']['x'] ?? array() );
			ksort( $ganz['ok'] );
			$json = json_encode( $ganz, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION );
			// Sonst wächst der Eintrag mit immer neuen Schlüsseln ohne Ende.
			if ( count( $ganz['ok'] ) > 300 || count( $ganz['txt'] ) > 300 || strlen( $json ) > ACADEMY_STAND_MAX + 2000 ) {
				return false;
			}
			$db->prepare( "UPDATE $t SET stand = ?, geaendert = ? WHERE konto_id = ?" )->execute( array( $json, academy_jetzt(), $konto_id ) );
			return true;
		}
	);
}

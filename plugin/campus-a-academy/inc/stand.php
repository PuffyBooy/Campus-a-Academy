<?php
/** Lernstand speichern und laden. Texte bleiben, wie sie sind. Die App maskiert sie bei der Ausgabe. */

defined( 'ABSPATH' ) || exit;

const ACADEMY_STAND_MAX = 200 * KB_IN_BYTES;

/**
 * Lernstand für die App oder null, wenn noch nichts gespeichert ist.
 * ok, txt und sch.x sind Objekte, sonst würde aus {"0":1} in JSON eine Liste.
 */
function academy_stand( int $user_id ): ?array {
	$stand = $user_id ? get_user_meta( $user_id, 'academy_stand', true ) : null;
	if ( ! is_array( $stand ) || ! $stand ) {
		return null;
	}
	$stand += academy_stand_leer();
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
		'fall' => array( 'u' => '', 'ti' => '', 'x' => '' ),
		'tr'   => null,
	);
}

/** Entfernt nur, was in keinem Text etwas verloren hat: kaputtes UTF-8 und Steuerzeichen. */
function academy_text( string $text ): string {
	return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', mb_scrub( $text, 'UTF-8' ) );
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
	return $sauber;
}

/** Speichert und vereint dabei ok mit dem, was schon da ist. $neu kommt aus academy_stand_pruefen(). */
function academy_stand_speichern( int $user_id, array $neu ): bool {
	for ( $versuch = 0; $versuch < 8; $versuch++ ) {
		wp_cache_delete( $user_id, 'user_meta' );
		$alt = get_user_meta( $user_id, 'academy_stand', true );
		if ( ! is_array( $alt ) || ! $alt ) {
			if ( add_user_meta( $user_id, 'academy_stand', wp_slash( $neu + academy_stand_leer() ), true ) ) {
				return true;
			}
			// Ein leerer oder kaputter Eintrag blockiert das Anlegen.
			if ( metadata_exists( 'user', $user_id, 'academy_stand' ) ) {
				$alt = get_user_meta( $user_id, 'academy_stand', true );
				if ( ! is_array( $alt ) || ! $alt ) {
					delete_user_meta( $user_id, 'academy_stand' );
				}
			}
			continue;
		}
		$ganz       = $neu + $alt + academy_stand_leer();
		$ganz['ok'] = ( $neu['ok'] ?? array() ) + ( is_array( $alt['ok'] ?? null ) ? $alt['ok'] : array() );
		// Sonst wächst der Eintrag mit immer neuen Schlüsseln ohne Ende.
		if ( count( $ganz['ok'] ) > 300 ) {
			return false;
		}
		ksort( $ganz['ok'] );
		ksort( $ganz );
		if ( maybe_serialize( $ganz ) === maybe_serialize( $alt ) ) {
			return true;
		}
		// Schreibt nur, wenn inzwischen kein anderer Tab gespeichert hat. Sonst neu lesen und vereinen.
		if ( update_user_meta( $user_id, 'academy_stand', wp_slash( $ganz ), $alt ) ) {
			return true;
		}
		usleep( wp_rand( 5000, 40000 ) );
	}
	return false;
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'academy/v1',
			'/stand',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'academy_rest_erlaubt',
				'callback'            => function ( WP_REST_Request $anfrage ) {
					$stand = $anfrage->get_param( 'stand' );
					if ( strlen( (string) wp_json_encode( $stand, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) > ACADEMY_STAND_MAX ) {
						return academy_eingabe( 'Dein Lernstand ist zu groß zum Speichern. Kürze einen deiner Texte.' );
					}
					$neu = academy_stand_pruefen( $stand );
					if ( null === $neu ) {
						return academy_eingabe( 'Dein Lernstand hat eine unbekannte Form.' );
					}
					if ( ! academy_stand_speichern( get_current_user_id(), $neu ) ) {
						return new WP_Error( 'academy_speichern', 'Dein Lernstand konnte nicht gespeichert werden.', array( 'status' => 500 ) );
					}
					return array( 'ok' => true );
				},
			)
		);
	}
);

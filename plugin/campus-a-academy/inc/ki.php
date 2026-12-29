<?php
/** KI-Aufruf und Tageslimit. Schlüssel und Texte der Lernenden werden nie protokolliert. */

defined( 'ABSPATH' ) || exit;

const ACADEMY_TABELLE_VERSION = '1';

function academy_ki_an(): bool {
	return defined( 'ACADEMY_KI_SCHLUESSEL' ) && is_string( ACADEMY_KI_SCHLUESSEL ) && '' !== trim( ACADEMY_KI_SCHLUESSEL );
}

function academy_tabelle(): string {
	global $wpdb;
	return $wpdb->prefix . 'academy_ki';
}

/** Zählt nur Aufrufe pro Tag und Person. user_id 0 ist die Summe aller. */
function academy_tabelle_anlegen(): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$tabelle = academy_tabelle();
	// dbDelta verlangt genau diese Schreibweise, auch die zwei Leerzeichen nach PRIMARY KEY.
	dbDelta(
		"CREATE TABLE $tabelle (
  tag date NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  anzahl int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (tag,user_id),
  KEY user_id (user_id)
) {$wpdb->get_charset_collate()};"
	);
	update_option( 'academy_tabelle', ACADEMY_TABELLE_VERSION, true );
}

// Fängt Updates auf, bei denen das Plugin nicht neu aktiviert wird.
add_action(
	'admin_init',
	function () {
		if ( ACADEMY_TABELLE_VERSION !== get_option( 'academy_tabelle' ) ) {
			academy_tabelle_anlegen();
		}
	}
);

// WordPress räumt einmal am Tag auf, der alte Zähler geht mit.
add_action(
	'wp_scheduled_delete',
	function () {
		global $wpdb;
		$tabelle = academy_tabelle();
		$wpdb->query( $wpdb->prepare( "DELETE FROM $tabelle WHERE tag < %s", wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}
);

/** Zählt eine Zeile hoch, solange das Limit nicht erreicht ist. Prüfen und Zählen sind eine Anweisung. */
function academy_ki_hochzaehlen( string $tag, int $user_id, int $limit ): ?bool {
	global $wpdb;
	$tabelle = academy_tabelle();
	$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $tabelle (tag, user_id, anzahl) VALUES (%s, %d, 0)", $tag, $user_id ) ); // phpcs:ignore WordPress.DB
	$treffer = $wpdb->query( $wpdb->prepare( "UPDATE $tabelle SET anzahl = anzahl + 1 WHERE tag = %s AND user_id = %d AND anzahl < %d", $tag, $user_id, $limit ) ); // phpcs:ignore WordPress.DB
	return false === $treffer ? null : $treffer > 0;
}

/** Bucht einen Aufruf vor dem Senden. Liefert den Tag als Beleg für academy_ki_zurueckgeben(). */
function academy_ki_buchen( int $user_id ) {
	$tag = wp_date( 'Y-m-d' );
	$ich = academy_ki_hochzaehlen( $tag, $user_id, academy_option( 'limit_person' ) );
	if ( null === $ich ) {
		return academy_ki_fehler( 'Der Zähler in der Datenbank funktioniert nicht' );
	}
	if ( ! $ich ) {
		return new WP_Error( 'academy_limit', 'Du hast dein Tageslimit für die KI erreicht. Morgen geht es weiter.', array( 'status' => 429 ) );
	}
	$alle = academy_ki_hochzaehlen( $tag, 0, academy_option( 'limit_gesamt' ) );
	if ( ! $alle ) {
		academy_ki_abziehen( $tag, $user_id );
		return null === $alle
			? academy_ki_fehler( 'Der Zähler in der Datenbank funktioniert nicht' )
			: new WP_Error( 'academy_limit', 'Die Academy hat ihr Tageslimit für die KI erreicht. Morgen geht es weiter.', array( 'status' => 429 ) );
	}
	return $tag;
}

function academy_ki_abziehen( string $tag, int $user_id ): void {
	global $wpdb;
	$tabelle = academy_tabelle();
	$wpdb->query( $wpdb->prepare( "UPDATE $tabelle SET anzahl = anzahl - 1 WHERE tag = %s AND user_id = %d AND anzahl > 0", $tag, $user_id ) ); // phpcs:ignore WordPress.DB
}

function academy_ki_zurueckgeben( string $tag, int $user_id ): void {
	academy_ki_abziehen( $tag, $user_id );
	academy_ki_abziehen( $tag, 0 );
}

/** Verbrauch von heute: gesamt und Zahl der Personen. */
function academy_ki_verbrauch(): array {
	global $wpdb;
	$tabelle = academy_tabelle();
	$zeile   = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(CASE WHEN user_id = 0 THEN anzahl ELSE 0 END) AS gesamt, SUM(CASE WHEN user_id > 0 AND anzahl > 0 THEN 1 ELSE 0 END) AS personen FROM $tabelle WHERE tag = %s", wp_date( 'Y-m-d' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
	return array(
		'gesamt'   => (int) ( $zeile['gesamt'] ?? 0 ),
		'personen' => (int) ( $zeile['personen'] ?? 0 ),
	);
}

/** Technischer Grund des letzten Fehlers in diesem Seitenaufruf. Nur für die Administration. */
function academy_ki_grund( ?string $neu = null ): string {
	static $grund = '';
	if ( null !== $neu ) {
		$grund = $neu;
	}
	return $grund;
}

/**
 * Fehler für Lernende ohne technische Einzelheiten.
 * $grund wird gespeichert und in den Einstellungen gezeigt, $mehr sieht nur, wer „KI testen“ drückt.
 */
function academy_ki_fehler( string $grund, string $mehr = '' ): WP_Error {
	academy_ki_grund( $grund . ( '' === $mehr ? '' : ': ' . $mehr ) );
	set_transient( 'academy_ki_fehler', array( 'zeit' => time(), 'grund' => $grund ), WEEK_IN_SECONDS );
	return new WP_Error( 'academy_ki_aus', 'Die KI ist gerade nicht erreichbar.', array( 'status' => 503 ) );
}

/**
 * Ruft die KI auf und zählt den Aufruf für die angemeldete Person.
 *
 * @param array      $messages   Muss mit einem Eintrag der Rolle user beginnen.
 * @param array|null $schema     JSON-Schema. Mit Schema kommt ein Array zurück, sonst Text.
 * @param int        $max_tokens Das Nachdenken der KI zählt mit, also großzügig wählen.
 * @return string|array|WP_Error Fehlercodes: academy_ki_aus, academy_limit.
 */
function academy_ki( string $system, array $messages, ?array $schema = null, int $max_tokens = 4000 ) {
	if ( ! academy_ki_an() ) {
		academy_ki_grund( 'Es ist kein KI-Schlüssel eingetragen' );
		return new WP_Error( 'academy_ki_aus', 'Die KI ist nicht eingerichtet.', array( 'status' => 503 ) );
	}
	if ( 'user' !== ( $messages[0]['role'] ?? '' ) ) {
		return academy_ki_fehler( 'Das Gespräch beginnt falsch' );
	}

	$koerper = array(
		'model'         => academy_option( 'ki_modell' ),
		'max_tokens'    => $max_tokens,
		'system'        => $system,
		'messages'      => $messages,
		'output_config' => array( 'effort' => null === $schema ? 'low' : 'medium' ),
		'fallbacks'     => 'default',
	);
	if ( null !== $schema ) {
		$koerper['output_config']['format'] = array( 'type' => 'json_schema', 'schema' => $schema );
	}
	$json = wp_json_encode( $koerper );
	if ( ! $json ) {
		return academy_ki_fehler( 'Die Anfrage enthält ungültige Zeichen' );
	}

	$user_id = get_current_user_id();
	$tag     = academy_ki_buchen( $user_id );
	if ( is_wp_error( $tag ) ) {
		return $tag;
	}

	$antwort = academy_ki_senden( $json );

	if ( is_wp_error( $antwort ) ) {
		// Kam gar keine Verbindung zustande, hat der Aufruf nichts gekostet. Bei einer Zeitüberschreitung schon.
		if ( preg_match( '/cURL error (5|6|7|35|60)\b/', $antwort->get_error_message() ) ) {
			academy_ki_zurueckgeben( $tag, $user_id );
			return academy_ki_fehler( 'Keine Verbindung zur KI' );
		}
		return academy_ki_fehler( 'Die KI hat nicht rechtzeitig geantwortet' );
	}

	$status = (int) wp_remote_retrieve_response_code( $antwort );
	$daten  = json_decode( wp_remote_retrieve_body( $antwort ), true );
	if ( 200 !== $status ) {
		academy_ki_zurueckgeben( $tag, $user_id );
		$typ     = is_array( $daten ) ? ( $daten['error']['type'] ?? '' ) : '';
		$meldung = is_array( $daten ) ? ( $daten['error']['message'] ?? '' ) : '';
		return academy_ki_fehler(
			trim( "Status $status " . ( is_string( $typ ) ? sanitize_key( $typ ) : '' ) ),
			is_string( $meldung ) ? mb_substr( str_replace( ACADEMY_KI_SCHLUESSEL, '…', $meldung ), 0, 300 ) : ''
		);
	}
	if ( ! is_array( $daten ) || ! is_array( $daten['content'] ?? null ) ) {
		return academy_ki_fehler( 'Die Antwort war unlesbar' );
	}

	$ende = $daten['stop_reason'] ?? '';
	if ( 'end_turn' !== $ende ) {
		// Lehnt die KI vor dem ersten Wort ab, kostet das nichts.
		if ( 'refusal' === $ende && ! $daten['content'] && empty( $daten['usage']['output_tokens'] ) ) {
			academy_ki_zurueckgeben( $tag, $user_id );
		}
		return academy_ki_fehler( 'Abgebrochen mit ' . ( is_string( $ende ) && '' !== $ende ? sanitize_key( $ende ) : 'unbekanntem Grund' ) );
	}

	$texte = array();
	foreach ( $daten['content'] as $block ) {
		if ( is_array( $block ) && 'text' === ( $block['type'] ?? '' ) && is_string( $block['text'] ?? null ) ) {
			$texte[] = $block['text'];
		}
	}
	if ( null === $schema ) {
		$text = trim( implode( '', $texte ) );
		return '' === $text ? academy_ki_fehler( 'Die Antwort war leer' ) : $text;
	}
	$ergebnis = json_decode( (string) end( $texte ), true );
	return is_array( $ergebnis ) ? $ergebnis : academy_ki_fehler( 'Die Antwort war kein gültiges JSON' );
}

/** Sendet die Anfrage. Höchstens ein zweiter Versuch, und beide zusammen bleiben in der Zeit. */
function academy_ki_senden( string $json ) {
	$url  = defined( 'ACADEMY_KI_URL' ) ? ACADEMY_KI_URL : 'https://api.anthropic.com/v1/messages';
	$ende = microtime( true ) + 45;
	for ( $versuch = 1; ; $versuch++ ) {
		$antwort = wp_remote_post(
			$url,
			array(
				'timeout'             => max( 1, $ende - microtime( true ) ),
				'redirection'         => 0, // Der Schlüssel darf keiner Weiterleitung folgen.
				'limit_response_size' => MB_IN_BYTES,
				'headers'             => array(
					'x-api-key'         => trim( ACADEMY_KI_SCHLUESSEL ),
					'anthropic-version' => '2026-10-21',
					'anthropic-beta'    => 'server-side-fallback-2026-07-01',
					'content-type'      => 'application/json',
				),
				'body'                => $json,
			)
		);
		$status  = is_wp_error( $antwort ) ? 0 : (int) wp_remote_retrieve_response_code( $antwort );
		$nochmal = 429 === $status || $status >= 500;
		if ( ! $nochmal || $versuch > 1 ) {
			return $antwort;
		}
		$pause = max( 1.0, (float) wp_remote_retrieve_header( $antwort, 'retry-after' ) );
		// Lange warten kann hier niemand, und für den zweiten Versuch müssen noch einige Sekunden bleiben.
		if ( $pause > 5 || $ende - microtime( true ) - $pause < 10 ) {
			return $antwort;
		}
		usleep( (int) ( $pause * 1000000 ) );
	}
}

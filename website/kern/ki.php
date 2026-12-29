<?php
/** KI-Aufruf und Tageslimit. Schlüssel und Texte der Lernenden werden nie protokolliert. */

defined( 'ACADEMY' ) || exit;

/** Fehler mit einem Code aus dem Vertrag zwischen App und Server. */
class AcademyApiFehler extends AcademyFehler {
	public function __construct( public string $art, public int $status, string $text ) {
		parent::__construct( $text );
	}
}

function academy_ki_an(): bool {
	return '' !== academy_ki_schluessel();
}

function academy_ki_schluessel(): string {
	return trim( (string) academy_config( 'ki_schluessel', '' ) );
}

// ---------- Tageslimit ----------

/** Zählt eine Zeile hoch, solange das Limit nicht erreicht ist. Prüfen und Zählen sind eine Anweisung. */
function academy_ki_hochzaehlen( string $tag, int $konto_id, int $limit ): bool {
	$t = academy_t( 'ki_zaehler' );
	academy_db()->prepare( "INSERT INTO $t (tag, konto_id, anzahl) VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE anzahl = anzahl" )->execute( array( $tag, $konto_id ) );
	$q = academy_db()->prepare( "UPDATE $t SET anzahl = anzahl + 1 WHERE tag = ? AND konto_id = ? AND anzahl < ?" );
	$q->execute( array( $tag, $konto_id, $limit ) );
	return 1 === $q->rowCount();
}

/** Bucht einen Aufruf vor dem Senden. Liefert den Tag als Beleg für academy_ki_zurueckgeben(). */
function academy_ki_buchen( int $konto_id ): string {
	$tag = date( 'Y-m-d' );
	if ( ! academy_ki_hochzaehlen( $tag, $konto_id, academy_option( 'limit_person' ) ) ) {
		throw new AcademyApiFehler( 'limit', 429, 'Du hast dein Tageslimit für die KI erreicht. Morgen geht es weiter.' );
	}
	if ( ! academy_ki_hochzaehlen( $tag, 0, academy_option( 'limit_gesamt' ) ) ) {
		academy_ki_abziehen( $tag, $konto_id );
		throw new AcademyApiFehler( 'limit', 429, 'Die Academy hat ihr Tageslimit für die KI erreicht. Morgen geht es weiter.' );
	}
	return $tag;
}

function academy_ki_abziehen( string $tag, int $konto_id ): void {
	academy_db()->prepare( 'UPDATE ' . academy_t( 'ki_zaehler' ) . ' SET anzahl = anzahl - 1 WHERE tag = ? AND konto_id = ? AND anzahl > 0' )->execute( array( $tag, $konto_id ) );
}

function academy_ki_zurueckgeben( string $tag, int $konto_id ): void {
	academy_ki_abziehen( $tag, $konto_id );
	academy_ki_abziehen( $tag, 0 );
}

/** Verbrauch von heute: array( 'gesamt' => Aufrufe, 'personen' => Zahl der Personen ). */
function academy_ki_verbrauch(): array {
	$q = academy_db()->prepare( 'SELECT COALESCE(SUM(IF(konto_id = 0, anzahl, 0)), 0) AS gesamt, COALESCE(SUM(konto_id > 0 AND anzahl > 0), 0) AS personen FROM ' . academy_t( 'ki_zaehler' ) . ' WHERE tag = ?' );
	$q->execute( array( date( 'Y-m-d' ) ) );
	return array_map( 'intval', $q->fetch() );
}

// ---------- Aufruf ----------

/** Technischer Grund des letzten Fehlers in dieser Anfrage. Nur für die Leitung. */
function academy_ki_grund( ?string $neu = null ): string {
	static $grund = '';
	if ( null !== $neu ) {
		$grund = $neu;
	}
	return $grund;
}

/**
 * Fehler für Lernende ohne technische Einzelheiten.
 * $grund steht danach in academy_option( 'ki_fehler' ), $mehr sieht nur, wer die KI testet.
 */
function academy_ki_fehler( string $grund, string $mehr = '' ): AcademyApiFehler {
	academy_ki_grund( $grund . ( '' === $mehr ? '' : ': ' . $mehr ) );
	academy_option_setzen( 'ki_fehler', array( 'zeit' => time(), 'grund' => $grund ) );
	return new AcademyApiFehler( 'ki_aus', 503, 'Die KI ist gerade nicht erreichbar.' );
}

/** Schickt eine kurze Anfrage an die KI. Für den Knopf „KI testen“. Liefert array( 'ok' => bool, 'text' => Klartext ). */
function academy_ki_testen(): array {
	$start = microtime( true );
	try {
		$antwort = academy_ki( 'Du prüfst eine Verbindung. Antworte nur mit dem Wort Bereit.', array( array( 'role' => 'user', 'content' => 'Bist du bereit?' ) ), null, 2000 );
	} catch ( AcademyApiFehler $f ) {
		return array( 'ok' => false, 'text' => trim( $f->getMessage() . ' ' . ( 'limit' === $f->art ? '' : 'Grund: ' . academy_ki_grund() ) ) );
	}
	return array( 'ok' => true, 'text' => sprintf( 'Die KI antwortet nach %s Sekunden: „%s“', number_format( microtime( true ) - $start, 1, ',', '.' ), mb_substr( $antwort, 0, 100 ) ) );
}

/**
 * Ruft die KI auf und zählt den Aufruf für die angemeldete Person.
 *
 * @param array      $messages   Muss mit einem Eintrag der Rolle user beginnen.
 * @param array|null $schema     JSON-Schema. Mit Schema kommt ein Array zurück, sonst Text.
 * @param int        $max_tokens Das Nachdenken der KI zählt mit, also großzügig wählen.
 * @throws AcademyApiFehler Mit art ki_aus oder limit.
 */
function academy_ki( string $system, array $messages, ?array $schema = null, int $max_tokens = 4000 ): string|array {
	if ( ! academy_ki_an() ) {
		academy_ki_grund( 'Es ist kein KI-Schlüssel eingetragen' );
		throw new AcademyApiFehler( 'ki_aus', 503, 'Die KI ist nicht eingerichtet.' );
	}
	if ( 'user' !== ( $messages[0]['role'] ?? '' ) ) {
		throw academy_ki_fehler( 'Das Gespräch beginnt falsch' );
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
	$json = json_encode( $koerper, JSON_INVALID_UTF8_SUBSTITUTE );
	if ( ! $json ) {
		throw academy_ki_fehler( 'Die Anfrage enthält ungültige Zeichen' );
	}

	$konto_id = (int) ( academy_ich()['id'] ?? 0 );
	if ( ! $konto_id ) {
		throw new AcademyApiFehler( 'anmeldung', 401, 'Die KI gibt es nur mit Anmeldung.' );
	}
	$tag     = academy_ki_buchen( $konto_id );
	$antwort = academy_ki_senden( $json );
	$status  = $antwort['status'];

	if ( 0 === $status ) {
		// Kam gar keine Verbindung zustande, hat der Aufruf nichts gekostet. Bei einer Zeitüberschreitung schon.
		if ( ! $antwort['gesendet'] ) {
			academy_ki_zurueckgeben( $tag, $konto_id );
			throw academy_ki_fehler( 'Keine Verbindung zur KI', $antwort['text'] );
		}
		throw academy_ki_fehler( 'Die KI hat nicht rechtzeitig geantwortet' );
	}
	$daten = json_decode( $antwort['text'], true );
	if ( 200 !== $status ) {
		academy_ki_zurueckgeben( $tag, $konto_id );
		$typ     = is_array( $daten ) ? ( $daten['error']['type'] ?? '' ) : '';
		$meldung = is_array( $daten ) ? ( $daten['error']['message'] ?? '' ) : '';
		throw academy_ki_fehler(
			trim( "Status $status " . ( is_string( $typ ) ? preg_replace( '/[^a-z0-9_]/', '', $typ ) : '' ) ),
			is_string( $meldung ) ? mb_substr( str_replace( academy_ki_schluessel(), '…', academy_text( $meldung ) ), 0, 300 ) : ''
		);
	}
	if ( ! is_array( $daten ) || ! is_array( $daten['content'] ?? null ) ) {
		throw academy_ki_fehler( 'Die Antwort war unlesbar' );
	}

	$ende = $daten['stop_reason'] ?? '';
	if ( 'end_turn' !== $ende ) {
		// Lehnt die KI vor dem ersten Wort ab, kostet das nichts.
		if ( 'refusal' === $ende && ! $daten['content'] && empty( $daten['usage']['output_tokens'] ) ) {
			academy_ki_zurueckgeben( $tag, $konto_id );
		}
		throw academy_ki_fehler( 'Abgebrochen mit ' . ( is_string( $ende ) && '' !== $ende ? preg_replace( '/[^a-z0-9_]/', '', $ende ) : 'unbekanntem Grund' ) );
	}

	$texte = array();
	foreach ( $daten['content'] as $block ) {
		if ( is_array( $block ) && 'text' === ( $block['type'] ?? '' ) && is_string( $block['text'] ?? null ) ) {
			$texte[] = $block['text'];
		}
	}
	if ( null === $schema ) {
		$text = trim( implode( '', $texte ) );
		return '' === $text ? throw academy_ki_fehler( 'Die Antwort war leer' ) : $text;
	}
	$ergebnis = json_decode( (string) end( $texte ), true );
	return is_array( $ergebnis ) ? $ergebnis : throw academy_ki_fehler( 'Die Antwort war kein gültiges JSON' );
}

/**
 * Sendet die Anfrage. Höchstens ein zweiter Versuch, und beide zusammen bleiben in der Zeit.
 * Ohne Antwort ist status 0, dann steht in gesendet, ob die Anfrage bei der KI angekommen sein kann.
 */
function academy_ki_senden( string $json ): array {
	if ( ! function_exists( 'curl_init' ) ) {
		return array( 'status' => 0, 'text' => 'Am Webspace fehlt die PHP-Erweiterung curl', 'gesendet' => false );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 90 );
	}
	// Auf günstigem Webspace sind nur wenige Verbindungen zugleich erlaubt, und die KI braucht einige Sekunden.
	academy_db_zu();
	$url  = (string) academy_config( 'ki_url', 'https://api.anthropic.com/v1/messages' );
	$ende = microtime( true ) + 45;
	for ( $versuch = 1; ; $versuch++ ) {
		$text  = '';
		$warte = 0.0;
		$c     = curl_init( $url );
		curl_setopt_array(
			$c,
			array(
				CURLOPT_POST              => true,
				CURLOPT_POSTFIELDS        => $json,
				CURLOPT_HTTPHEADER        => array(
					'content-type: application/json',
					'x-api-key: ' . academy_ki_schluessel(),
					'anthropic-version: 2026-10-21',
					'anthropic-beta: server-side-fallback-2026-07-01',
					'expect:',
				),
				// Der Schlüssel darf keiner Weiterleitung folgen und nie ohne geprüftes Zertifikat hinaus.
				CURLOPT_FOLLOWLOCATION    => false,
				CURLOPT_PROTOCOLS         => academy_config( 'ki_url' ) ? CURLPROTO_HTTPS | CURLPROTO_HTTP : CURLPROTO_HTTPS,
				CURLOPT_SSL_VERIFYPEER    => true,
				CURLOPT_SSL_VERIFYHOST    => 2,
				CURLOPT_NOSIGNAL          => true,
				CURLOPT_CONNECTTIMEOUT    => 10,
				CURLOPT_TIMEOUT_MS        => (int) max( 1000, ( $ende - microtime( true ) ) * 1000 ),
				CURLOPT_HEADERFUNCTION    => function ( $c, $zeile ) use ( &$warte ) {
					if ( preg_match( '/^retry-after:\s*([0-9.]+)/i', $zeile, $m ) ) {
						$warte = (float) $m[1];
					}
					return strlen( $zeile );
				},
				CURLOPT_WRITEFUNCTION     => function ( $c, $stueck ) use ( &$text ) {
					$text .= $stueck;
					return strlen( $text ) > 1024 * 1024 ? 0 : strlen( $stueck );
				},
			)
		);
		$ok     = curl_exec( $c );
		$status = $ok ? (int) curl_getinfo( $c, CURLINFO_RESPONSE_CODE ) : 0;
		if ( ! $ok ) {
			// Ist nie etwas vom Körper hinausgegangen, war die KI nicht erreichbar.
			return array( 'status' => 0, 'text' => curl_error( $c ), 'gesendet' => curl_getinfo( $c, CURLINFO_SIZE_UPLOAD_T ) > 0 );
		}
		$antwort = array( 'status' => $status, 'text' => $text, 'gesendet' => true );
		if ( ( 429 !== $status && $status < 500 ) || $versuch > 1 ) {
			return $antwort;
		}
		$pause = max( 1.0, $warte );
		// Lange warten kann hier niemand, und für den zweiten Versuch müssen noch einige Sekunden bleiben.
		if ( $pause > 5 || $ende - microtime( true ) - $pause < 10 ) {
			return $antwort;
		}
		usleep( (int) ( $pause * 1000000 ) );
	}
}

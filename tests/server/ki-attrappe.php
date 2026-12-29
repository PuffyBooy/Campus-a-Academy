<?php
/**
 * Spielt für die Tests die Schnittstelle von Anthropic. Läuft nur mit php -S.
 * In der Datei aus ATTRAPPE_FALL steht, wie sie antworten soll. Jede Anfrage landet in ATTRAPPE_LOG.
 */
if ( 'cli-server' !== PHP_SAPI ) {
	exit;
}
$fall = trim( (string) file_get_contents( getenv( 'ATTRAPPE_FALL' ) ) );
$body = json_decode( file_get_contents( 'php://input' ), true );
file_put_contents( getenv( 'ATTRAPPE_LOG' ), json_encode( array( 'kopf' => array_change_key_case( getallheaders() ), 'body' => $body ) ) . "\n", FILE_APPEND | LOCK_EX );
$nr = count( file( getenv( 'ATTRAPPE_LOG' ) ) );

function sende( int $status, $daten, array $kopf = array() ) {
	http_response_code( $status );
	header( 'content-type: application/json' );
	array_map( 'header', $kopf );
	echo is_string( $daten ) ? $daten : json_encode( $daten );
	exit;
}
function nachricht( array $content, string $ende = 'end_turn', int $tokens = 20 ) {
	sende( 200, array( 'type' => 'message', 'role' => 'assistant', 'content' => $content, 'stop_reason' => $ende, 'usage' => array( 'input_tokens' => 10, 'output_tokens' => $tokens ) ) );
}
function panne( int $status, string $typ, array $kopf = array() ) {
	sende( $status, array( 'type' => 'error', 'error' => array( 'type' => $typ, 'message' => 'Meldung der Attrappe' ) ), $kopf );
}

if ( str_starts_with( $fall, 'langsam:' ) ) {
	usleep( (int) substr( $fall, 8 ) * 1000 );
	$fall = 'gut';
}
switch ( $fall ) {
	case 'refusal':
		nachricht( array(), 'refusal', 0 );
	case 'refusal-spaet':
		nachricht( array( array( 'type' => 'text', 'text' => 'Halber Satz' ) ), 'refusal', 9 );
	case 'max_tokens':
		nachricht( array( array( 'type' => 'text', 'text' => 'Abgeschnit' ) ), 'max_tokens' );
	case 'schema':
		nachricht( array(), 'schema_enforcement_failed' );
	case '529':
		panne( 529, 'overloaded_error' );
	case '529-einmal':
		if ( 1 === $nr ) {
			panne( 529, 'overloaded_error', array( 'retry-after: 1' ) );
		}
		break;
	case '429-lang':
		panne( 429, 'rate_limit_error', array( 'retry-after: 60' ) );
	case '401':
		panne( 401, 'authentication_error' );
	case 'kaputt':
		sende( 200, '{"content":[{"type":"te' );
	case 'kein-json':
		nachricht( array( array( 'type' => 'text', 'text' => 'Das ist kein JSON.' ) ) );
	case 'umleitung':
		sende( 307, '{}', array( 'location: /anderswo' ) );
}
$denken = array( 'type' => 'thinking', 'thinking' => '', 'signature' => 'x' );
if ( empty( $body['output_config']['format'] ) ) {
	nachricht( array( $denken, array( 'type' => 'text', 'text' => 'Antwort aus der ' ), array( 'type' => 'text', 'text' => 'Attrappe <b>&' ) ) );
}
if ( isset( $body['output_config']['format']['schema']['properties']['lob'] ) ) {
	$json = array(
		'lob'      => 'Dein Einstieg ist konkret.',
		'hinweise' => array(
			array( 'stelle' => '„Die  Gemeinde sperrt“', 'hinweis' => 'Wann genau?' ),
			array( 'stelle' => 'steht nicht im Text', 'hinweis' => 'Erfunden.' ),
		),
		'frage'    => 'Wer entscheidet?',
	);
} else {
	$k    = array( 'punkte' => 9, 'warum' => 'Weil.' );
	$json = array(
		'fazit'     => 'Gut gefragt. Bleib dran.',
		'kriterien' => array( 'offene_fragen' => $k, 'nachhaken' => array( 'punkte' => -3, 'warum' => 'Weil.' ), 'fakten' => $k, 'respekt' => $k ),
		'beste'     => array( 'nummer' => 1, 'warum' => 'Offen.' ),
		'schwach'   => array( 'nummer' => 77, 'besser' => 'x', 'warum' => 'x' ),
	);
}
nachricht( array( $denken, array( 'type' => 'text', 'text' => json_encode( $json ) ) ) );

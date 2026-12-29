<?php
/**
 * Tests der Serverseite: wp eval-file tests/server.php
 *
 * Braucht ein WordPress mit aktivem Plugin, am besten ein eigenes nur für Tests. Legt Konten academytest_* an
 * und räumt sie wieder weg. Startet auf 127.0.0.1 kurz einen Webserver und eine Attrappe der KI.
 * Die echte KI wird nie angerufen.
 */

defined( 'ABSPATH' ) || exit( 1 );

global $wpdb;
$GLOBALS['academy_test'] = array( 'gut' => 0, 'schlecht' => 0, 'prozesse' => array(), 'ordner' => '' );

function pruefe( string $name, $ist, $soll = true ): void {
	$ok = $ist === $soll;
	++$GLOBALS['academy_test'][ $ok ? 'gut' : 'schlecht' ];
	echo ( $ok ? 'ok      ' : 'FEHLER  ' ) . $name . "\n";
	if ( ! $ok ) {
		echo '        soll ' . wp_json_encode( $soll, JSON_UNESCAPED_UNICODE ) . "\n        ist  " . mb_substr( (string) wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), 0, 600 ) . "\n";
	}
}

function code( $wert ) {
	return is_wp_error( $wert ) ? $wert->get_error_code() : 'kein Fehler';
}

/** Ruft eine Adresse der Academy ohne HTTP auf. */
function rufe( string $weg, array $daten ): array {
	$anfrage = new WP_REST_Request( 'POST', '/academy/v1' . $weg );
	$anfrage->set_header( 'content-type', 'application/json' );
	$anfrage->set_body( wp_json_encode( $daten ) );
	$antwort = rest_do_request( $anfrage );
	return array( $antwort->get_status(), json_decode( wp_json_encode( $antwort->get_data() ), true ) );
}

function konto( string $name, string $rolle ): int {
	$alt = get_user_by( 'login', 'academytest_' . $name );
	if ( $alt ) {
		wp_delete_user( $alt->ID );
	}
	$id = wp_insert_user( array( 'user_login' => 'academytest_' . $name, 'user_pass' => 'probe-Passwort-1', 'user_email' => "academytest_$name@example.test", 'role' => $rolle ) );
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	return $id;
}

function zaehler( int $user_id ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT anzahl FROM ' . academy_tabelle() . ' WHERE tag = %s AND user_id = %d', wp_date( 'Y-m-d' ), $user_id ) ); // phpcs:ignore WordPress.DB
}

function zaehler_leeren(): void {
	global $wpdb;
	$wpdb->delete( academy_tabelle(), array( 'tag' => wp_date( 'Y-m-d' ) ) );
}

function einstellen( array $werte ): void {
	update_option( ACADEMY_OPTION, $werte );
}

require_once ABSPATH . 'wp-admin/includes/user.php';
require_once ABSPATH . 'wp-admin/includes/template.php';

$academy_vorher = array(
	'optionen' => array_map( 'get_option', array( ACADEMY_OPTION => ACADEMY_OPTION, 'users_can_register' => 'users_can_register', 'default_role' => 'default_role' ) ),
	'zaehler'  => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . academy_tabelle() . ' WHERE tag = %s', wp_date( 'Y-m-d' ) ), ARRAY_A ),
);

try {
	academy_rollen_anlegen();
	academy_tabelle_anlegen();
	zaehler_leeren();
	delete_option( ACADEMY_OPTION );
	$anna = konto( 'anna', 'academy_lernende' );
	$bert = konto( 'bert', 'academy_lernende' );
	$rita = konto( 'rita', 'academy_redaktion' );
	$fred = konto( 'fred', 'subscriber' );

	require __DIR__ . '/server/einheit.php';
	if ( function_exists( 'proc_open' ) && function_exists( 'curl_multi_init' ) ) {
		require __DIR__ . '/server/http.php';
	} else {
		echo "HINWEIS Ohne proc_open und curl laufen die HTTP-Tests nicht.\n";
	}
} catch ( Throwable $e ) {
	pruefe( 'Abbruch: ' . $e->getMessage() . ' in ' . basename( $e->getFile() ) . ':' . $e->getLine(), false );
} finally {
	foreach ( $GLOBALS['academy_test']['prozesse'] as $p ) {
		proc_terminate( $p );
		proc_close( $p );
	}
	foreach ( glob( $GLOBALS['academy_test']['ordner'] . '/*' ) ?: array() as $datei ) {
		if ( '' !== $GLOBALS['academy_test']['ordner'] ) {
			unlink( $datei );
		}
	}
	foreach ( get_users( array( 'search' => 'academytest_*', 'search_columns' => array( 'user_login' ), 'fields' => 'ID' ) ) as $id ) {
		wp_delete_user( (int) $id );
	}
	foreach ( get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_academy_test' ) ) as $p ) {
		wp_delete_post( $p->ID, true );
	}
	zaehler_leeren();
	foreach ( $academy_vorher['zaehler'] as $z ) {
		$wpdb->insert( academy_tabelle(), $z );
	}
	delete_option( ACADEMY_OPTION );
	if ( $academy_vorher['optionen'][ ACADEMY_OPTION ] ) {
		update_option( ACADEMY_OPTION, $academy_vorher['optionen'][ ACADEMY_OPTION ] );
	}
	delete_transient( 'academy_ki_fehler' );
	update_option( 'users_can_register', $academy_vorher['optionen']['users_can_register'] );
	update_option( 'default_role', $academy_vorher['optionen']['default_role'] );
}

printf( "\n%d bestanden, %d fehlgeschlagen\n", $GLOBALS['academy_test']['gut'], $GLOBALS['academy_test']['schlecht'] );
exit( $GLOBALS['academy_test']['schlecht'] ? 1 : 0 );

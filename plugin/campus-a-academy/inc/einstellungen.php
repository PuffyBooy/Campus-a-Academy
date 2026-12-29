<?php
/** Einstellungsseite und academy_option(). */

defined( 'ABSPATH' ) || exit;

const ACADEMY_OPTION = 'academy_einstellungen';

function academy_vorgaben(): array {
	return array(
		'gesperrt'      => true,
		'ki_modell'     => 'claude-sonnet-5-6',
		'limit_person'  => 30,
		'limit_gesamt'  => 500,
		'registrierung' => false,
	);
}

/** Liest eine Einstellung. Ist sie nie gespeichert worden, gilt die Vorgabe. */
function academy_option( string $name ) {
	// WordPress bleibt die einzige Quelle, sonst widersprechen sich zwei Schalter.
	if ( 'registrierung' === $name ) {
		return (bool) get_option( 'users_can_register' );
	}
	$vorgaben = academy_vorgaben();
	if ( ! array_key_exists( $name, $vorgaben ) ) {
		return null;
	}
	$werte = get_option( ACADEMY_OPTION );
	$werte = is_array( $werte ) ? $werte : array();
	return academy_option_saeubern( $name, $werte[ $name ] ?? $vorgaben[ $name ] ) ?? $vorgaben[ $name ];
}

/** Bringt einen Wert in die richtige Form. null bedeutet: unbrauchbar. */
function academy_option_saeubern( string $name, $wert ) {
	switch ( $name ) {
		case 'gesperrt':
		case 'registrierung':
			return is_scalar( $wert ) ? rest_sanitize_boolean( $wert ) : null;
		case 'ki_modell':
			$wert = is_string( $wert ) ? trim( $wert ) : '';
			return preg_match( '/^claude-[a-z0-9][a-z0-9.\-]{1,60}$/D', $wert ) ? $wert : null;
		case 'limit_person':
		case 'limit_gesamt':
			$hoechstens = 'limit_person' === $name ? 1000 : 100000;
			return is_numeric( $wert ) && $wert >= 0 && $wert <= $hoechstens ? (int) $wert : null;
	}
	return null;
}

/** Ergänzt fehlende und ersetzt unbrauchbare Werte durch die bisherigen. */
function academy_einstellungen_saeubern( $eingabe ): array {
	$eingabe = is_array( $eingabe ) ? $eingabe : array();
	$meldung = array(
		'ki_modell'    => 'Dieses KI-Modell sieht nicht richtig aus. Der Name beginnt mit claude-. Das bisherige Modell bleibt.',
		'limit_person' => 'Das Limit pro Person muss zwischen 0 und 1000 liegen. Der bisherige Wert bleibt.',
		'limit_gesamt' => 'Das Limit für alle muss zwischen 0 und 100000 liegen. Der bisherige Wert bleibt.',
	);
	$sauber  = array();
	foreach ( array_keys( academy_vorgaben() ) as $name ) {
		$wert = array_key_exists( $name, $eingabe ) ? academy_option_saeubern( $name, $eingabe[ $name ] ) : null;
		if ( null === $wert ) {
			if ( isset( $eingabe[ $name ], $meldung[ $name ] ) && function_exists( 'add_settings_error' ) ) {
				add_settings_error( ACADEMY_OPTION, 'academy_' . $name, $meldung[ $name ] );
			}
			$wert = academy_option( $name );
		}
		$sauber[ $name ] = $wert;
	}
	return $sauber;
}

// Läuft vor jedem Speichern, auch wenn sich an der eigenen Option nichts ändert.
add_filter(
	'pre_update_option_' . ACADEMY_OPTION,
	function ( $neu ) {
		$neu = academy_einstellungen_saeubern( $neu );
		update_option( 'users_can_register', $neu['registrierung'] ? 1 : 0 );
		if ( $neu['registrierung'] ) {
			update_option( 'default_role', 'academy_lernende' );
		}
		unset( $neu['registrierung'] );
		return $neu;
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'academy',
			ACADEMY_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => 'academy_einstellungen_saeubern',
				'show_in_rest'      => false,
			)
		);

		add_settings_section( 'academy_zugang', 'Zugang', '__return_null', 'academy' );
		add_settings_section( 'academy_ki', 'KI', 'academy_ki_abschnitt', 'academy' );

		add_settings_field( 'gesperrt', 'Sperre', 'academy_feld_schalter', 'academy', 'academy_zugang', array( 'name' => 'gesperrt', 'text' => 'Nur angemeldete Menschen sehen die Seite. Impressum und Datenschutz bleiben offen.' ) );
		add_settings_field( 'registrierung', 'Registrierung', 'academy_feld_schalter', 'academy', 'academy_zugang', array( 'name' => 'registrierung', 'text' => 'Alle dürfen sich selbst ein Konto als Lernende anlegen. Ist das aus, kommen neue Konten nur über Einladungen.' ) );
		add_settings_field( 'ki_modell', 'Modell', 'academy_feld_eingabe', 'academy', 'academy_ki', array( 'name' => 'ki_modell', 'label_for' => 'academy-ki_modell', 'typ' => 'text', 'text' => 'Vorgabe: claude-sonnet-5-6. Teste nach einer Änderung mit „KI testen“.' ) );
		add_settings_field( 'limit_person', 'KI-Aufrufe pro Person und Tag', 'academy_feld_eingabe', 'academy', 'academy_ki', array( 'name' => 'limit_person', 'label_for' => 'academy-limit_person', 'typ' => 'number', 'max' => 1000, 'text' => 'Ein ganzes Interview braucht bis zu ' . ( ACADEMY_MAXFRAGEN + 1 ) . ' Aufrufe.' ) );
		add_settings_field( 'limit_gesamt', 'KI-Aufrufe für alle pro Tag', 'academy_feld_eingabe', 'academy', 'academy_ki', array( 'name' => 'limit_gesamt', 'label_for' => 'academy-limit_gesamt', 'typ' => 'number', 'max' => 100000, 'text' => 'Schützt vor hohen Kosten.' ) );
	}
);

function academy_feld_schalter( array $f ): void {
	$name = ACADEMY_OPTION . '[' . $f['name'] . ']';
	printf(
		'<input type="hidden" name="%1$s" value="0"><label><input type="checkbox" name="%1$s" value="1" %2$s> %3$s</label>',
		esc_attr( $name ),
		checked( academy_option( $f['name'] ), true, false ),
		esc_html( $f['text'] )
	);
}

function academy_feld_eingabe( array $f ): void {
	$zahl = 'number' === $f['typ'];
	printf(
		'<input type="%1$s" id="academy-%2$s" name="%3$s" value="%4$s" class="%5$s" %6$s aria-describedby="academy-%2$s-hilfe"><p class="description" id="academy-%2$s-hilfe">%7$s</p>',
		esc_attr( $f['typ'] ),
		esc_attr( $f['name'] ),
		esc_attr( ACADEMY_OPTION . '[' . $f['name'] . ']' ),
		esc_attr( academy_option( $f['name'] ) ),
		$zahl ? 'small-text' : 'regular-text code',
		$zahl ? 'min="0" step="1" max="' . esc_attr( $f['max'] ) . '"' : 'autocomplete="off" spellcheck="false"',
		esc_html( $f['text'] )
	);
}

function academy_ki_abschnitt(): void {
	if ( academy_ki_an() ) {
		echo '<p>Der KI-Schlüssel ist in wp-config.php eingetragen.</p>';
	} else {
		echo '<p>Es ist kein KI-Schlüssel eingetragen. Der Interview-Trainer antwortet mit festen Texten, die KI-Rückmeldung im Schreibtrainer ist aus. Der Schlüssel gehört in die Datei wp-config.php: <code>define( \'ACADEMY_KI_SCHLUESSEL\', \'…\' );</code></p>';
	}
	$v = academy_ki_verbrauch();
	printf(
		'<p>Heute: %1$s von %2$s KI-Aufrufen, verteilt auf %3$s.</p>',
		esc_html( number_format_i18n( $v['gesamt'] ) ),
		esc_html( number_format_i18n( academy_option( 'limit_gesamt' ) ) ),
		esc_html( 1 === $v['personen'] ? '1 Person' : number_format_i18n( $v['personen'] ) . ' Personen' )
	);
	$fehler = get_transient( 'academy_ki_fehler' );
	if ( is_array( $fehler ) ) {
		printf(
			'<p>Letzter Ausfall der KI: %1$s (%2$s).</p>',
			esc_html( wp_date( 'j. n. Y, H:i', (int) $fehler['zeit'] ) ),
			esc_html( $fehler['grund'] )
		);
	}
}

add_action(
	'admin_menu',
	function () {
		add_menu_page( 'Academy', 'Academy', 'manage_options', 'academy', 'academy_einstellungen_seite', 'dashicons-welcome-learn-more', 30 );
		// Sonst heißt der erste Unterpunkt wie das Menü selbst.
		add_submenu_page( 'academy', 'Einstellungen der Academy', 'Einstellungen', 'manage_options', 'academy', 'academy_einstellungen_seite' );
	},
	9
);

function academy_einstellungen_seite(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap"><h1>Einstellungen der Academy</h1>';
	settings_errors();

	$merker = 'academy_ki_test_' . get_current_user_id();
	$test   = get_transient( $merker );
	if ( is_array( $test ) ) {
		delete_transient( $merker );
		printf(
			'<div class="notice notice-%1$s"><p>%2$s</p></div>',
			$test['ok'] ? 'success' : 'error',
			esc_html( $test['text'] )
		);
	}

	echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
	settings_fields( 'academy' );
	do_settings_sections( 'academy' );
	submit_button( 'Speichern' );
	echo '</form><h2>KI testen</h2><p>Schickt eine kurze Anfrage an die KI. Sie zählt zu deinem Tageslimit.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="academy_ki_test">';
	wp_nonce_field( 'academy_ki_test' );
	submit_button( 'KI testen', 'secondary', 'submit', false, academy_ki_an() ? array() : array( 'disabled' => 'disabled' ) );
	echo '</form></div>';
}

add_action(
	'admin_post_academy_ki_test',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Dafür fehlt dir die Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'academy_ki_test' );

		$start   = microtime( true );
		$antwort = academy_ki( 'Du prüfst eine Verbindung. Antworte nur mit dem Wort Bereit.', array( array( 'role' => 'user', 'content' => 'Bist du bereit?' ) ), null, 2000 );
		if ( is_wp_error( $antwort ) ) {
			$grund = academy_ki_grund();
			$text  = $antwort->get_error_message() . ( $grund ? ' Grund: ' . $grund : '' );
		} else {
			$text = sprintf( 'Die KI antwortet nach %1$s Sekunden: „%2$s“', number_format_i18n( microtime( true ) - $start, 1 ), mb_substr( $antwort, 0, 100 ) );
		}
		set_transient( 'academy_ki_test_' . get_current_user_id(), array( 'ok' => ! is_wp_error( $antwort ), 'text' => $text ), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=academy' ) );
		exit;
	}
);

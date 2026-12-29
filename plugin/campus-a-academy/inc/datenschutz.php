<?php
/** Export und Löschung persönlicher Daten, Textvorschlag für die Datenschutzseite. */

defined( 'ABSPATH' ) || exit;

add_filter(
	'wp_privacy_personal_data_exporters',
	function ( $liste ) {
		$liste['academy'] = array( 'exporter_friendly_name' => 'Academy', 'callback' => 'academy_daten_export' );
		return $liste;
	}
);

add_filter(
	'wp_privacy_personal_data_erasers',
	function ( $liste ) {
		$liste['academy'] = array( 'eraser_friendly_name' => 'Academy', 'callback' => 'academy_daten_loeschen' );
		return $liste;
	}
);

function academy_daten_export( string $email, int $seite = 1 ): array {
	global $wpdb;
	$user  = get_user_by( 'email', $email );
	$daten = array();
	if ( $user ) {
		$stand = academy_stand( $user->ID );
		if ( $stand ) {
			$felder = array();
			$namen  = array( 'ok' => 'Erledigte Lektionen', 'txt' => 'Texte in den Lektionen', 'sch' => 'Schreibtrainer', 'fall' => 'Faktencheck', 'tr' => 'Interview-Trainer' );
			foreach ( $namen as $teil => $name ) {
				if ( ! empty( $stand[ $teil ] ) && '{}' !== wp_json_encode( $stand[ $teil ] ) ) {
					// WordPress lässt im Bericht HTML zu, deshalb hier maskieren.
					$felder[] = array( 'name' => $name, 'value' => nl2br( esc_html( academy_lesbar( $stand[ $teil ] ) ) ) );
				}
			}
			$daten[] = array(
				'group_id'    => 'academy-stand',
				'group_label' => 'Academy: Lernstand',
				'item_id'     => 'academy-stand-' . $user->ID,
				'data'        => $felder,
			);
		}
		$tabelle = academy_tabelle();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT tag, anzahl FROM $tabelle WHERE user_id = %d AND anzahl > 0 ORDER BY tag", $user->ID ), ARRAY_A ) as $z ) { // phpcs:ignore WordPress.DB
			$daten[] = array(
				'group_id'    => 'academy-ki',
				'group_label' => 'Academy: KI-Aufrufe pro Tag',
				'item_id'     => 'academy-ki-' . $z['tag'],
				'data'        => array(
					array( 'name' => 'Tag', 'value' => $z['tag'] ),
					array( 'name' => 'Aufrufe', 'value' => $z['anzahl'] ),
				),
			);
		}
	}
	return array( 'data' => $daten, 'done' => true );
}

function academy_lesbar( $wert ): string {
	return (string) wp_json_encode( $wert, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
}

function academy_daten_loeschen( string $email, int $seite = 1 ): array {
	$user      = get_user_by( 'email', $email );
	$geloescht = 0;
	$fehler    = array();
	if ( $user ) {
		$geloescht = (int) delete_user_meta( $user->ID, 'academy_stand' );
		$zeilen    = academy_ki_zaehler_loeschen( $user->ID );
		if ( null === $zeilen || metadata_exists( 'user', $user->ID, 'academy_stand' ) ) {
			$fehler[] = 'Ein Teil der Academy-Daten konnte nicht gelöscht werden.';
		}
		$geloescht += (int) $zeilen;
	}
	return array(
		'items_removed'  => $geloescht > 0,
		'items_retained' => (bool) $fehler,
		'messages'       => $fehler,
		'done'           => true,
	);
}

/** Löscht den Zähler einer Person. Die Tagessumme aller enthält keine Namen und bleibt. */
function academy_ki_zaehler_loeschen( int $user_id ): ?int {
	global $wpdb;
	if ( $user_id < 1 ) {
		return 0;
	}
	$zahl = $wpdb->delete( academy_tabelle(), array( 'user_id' => $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
	return false === $zahl ? null : $zahl;
}

// Den Lernstand löscht WordPress mit dem Konto, den Zähler nicht.
add_action( 'deleted_user', 'academy_ki_zaehler_loeschen' );

add_action(
	'admin_init',
	function () {
		$text = '<p class="privacy-policy-tutorial">Vorschlag für die Academy. Lass ihn vor der Veröffentlichung prüfen und ergänze, wer verantwortlich ist und auf welcher Rechtsgrundlage die Daten verarbeitet werden.</p>'
			. '<h3>Lernstand</h3><p>Wenn du die Academy nutzt, speichern wir in deinem Konto, welche Lektionen du erledigt hast, deine Texte aus den Übungen und dein letztes Übungsinterview. So kannst du später weitermachen. Die Daten bleiben gespeichert, bis du sie löschen lässt oder dein Konto gelöscht wird.</p>'
			. '<h3>Künstliche Intelligenz</h3><p>Ist die KI eingeschaltet, gehen deine Fragen und das Gespräch aus dem Interview-Trainer an das Unternehmen Anthropic, Anbieter der KI Claude. Das gilt auch für Texte und Protokolle, für die du im Schreibtrainer eine Rückmeldung der KI anforderst. Dabei können Daten in den USA verarbeitet werden. Deinen Namen, deine Mailadresse und dein Konto senden wir nicht mit. Schreib deshalb keine privaten Angaben über dich oder andere in die Übungen. Wie lange Anthropic die Texte aufbewahrt, steht in den Bedingungen von Anthropic.</p>'
			. '<p>Ist die KI ausgeschaltet, gehen keine Texte an Anthropic. Der Interview-Trainer antwortet dann mit festen Texten.</p>'
			. '<p>Wir zählen, wie oft du die KI pro Tag nutzt, damit wir ein Tageslimit einhalten können. Diese Zahlen löschen wir nach etwa 30 Tagen.</p>';
		wp_add_privacy_policy_content( 'campus a academy', $text );
	}
);

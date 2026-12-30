<?php
/** Startseite mit der Lern-App. Der Vertrag mit academy.js steht in docs/ARCHITEKTUR.md. */
defined( 'ACADEMY' ) || exit;

academy_route( 'GET', '/', 'academy_app_seite' );

function academy_app_seite(): void {
	$ich   = academy_ich();
	$daten = array(
		'modus'     => 'server',
		'basis'     => academy_url( '/app/' ),
		'bilder'    => is_dir( ACADEMY_PFAD . 'app/img/privat' ),
		'maxfragen' => ACADEMY_MAXFRAGEN,
		'rollen'    => academy_rollen_oeffentlich(),
		'aufgaben'  => academy_aufgaben(),
		'auftrag'   => academy_auftrag_oeffentlich(),
		'abgabe'    => $ich ? academy_abgabe_fuer( (int) $ich['id'] ) : null,
		'stand'     => $ich ? academy_stand( $ich['id'] ) : null,
		'ki'        => $ich && academy_ki_an(),
		'api'       => academy_url( '/api/' ),
		'token'     => academy_token(),
		'nutzer'    => $ich ? array( 'id' => (int) $ich['id'], 'name' => $ich['name'] ) : null,
		'anmelden'  => $ich ? null : academy_url( '/anmelden' ),
	);
	// Die Kennzeichen verhindern, dass Text aus dem Lernstand das script-Element beendet.
	$json = json_encode( $daten, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR );
	academy_seite(
		'Academy',
		'<noscript><p>Die Academy braucht JavaScript.</p></noscript><script nonce="' . e( academy_nonce() ) . '">window.ACADEMY=' . $json . ';</script>',
		array(
			'breit'   => true,
			'skripte' => array( 'kurse.js', 'faelle.js', 'regeln.js', 'dienst-server.js', 'academy.js' ),
		)
	);
}

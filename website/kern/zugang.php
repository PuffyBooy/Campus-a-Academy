<?php
/** Seiten rund um das eigene Konto, Rechtstexte und robots.txt. */

defined( 'ACADEMY' ) || exit;

// Grenzen gegen Durchprobieren. Eine ganze Schulklasse teilt sich oft eine IP-Adresse, deshalb ist die Grenze dort höher.
const ACADEMY_FENSTER = 900;

academy_route( 'GET', '/anmelden', 'academy_anmelden_seite', 'offen' );
academy_route( 'POST', '/anmelden', 'academy_anmelden_absenden', 'offen' );
academy_route( 'POST', '/abmelden', 'academy_abmelden_absenden', 'offen' );
academy_route( 'GET', '/passwort-vergessen', 'academy_vergessen_seite', 'offen' );
academy_route( 'POST', '/passwort-vergessen', 'academy_vergessen_absenden', 'offen' );
academy_route( 'GET', '/passwort-setzen', 'academy_setzen_seite', 'offen' );
academy_route( 'POST', '/passwort-setzen', 'academy_setzen_absenden', 'offen' );
academy_route( 'GET', '/registrieren', 'academy_registrieren_seite', 'offen' );
academy_route( 'POST', '/registrieren', 'academy_registrieren_absenden', 'offen' );
academy_route( 'GET', '/konto', 'academy_konto_seite', 'lernen' );
academy_route( 'POST', '/konto', 'academy_konto_absenden', 'lernen' );
academy_route( 'GET', '/konto/daten', 'academy_konto_daten', 'lernen' );
academy_route( 'GET', '/impressum', fn() => academy_rechtstext( 'impressum', 'Impressum' ), 'offen' );
academy_route( 'GET', '/datenschutz', fn() => academy_rechtstext( 'datenschutz', 'Datenschutz' ), 'offen' );
academy_route( 'GET', '/robots.txt', 'academy_robots', 'offen' );

/** Eine Formularzeile. $mehr sind fertige, sichere Attribute. */
function academy_zeile_feld( string $name, string $titel, string $art, string $mehr = '', string $wert = '', string $hilfe = '' ): string {
	return '<div class="feld"><label for="f-' . $name . '">' . e( $titel ) . '</label>'
		. '<input type="' . $art . '" id="f-' . $name . '" name="' . $name . '"' . ( '' !== $wert ? ' value="' . e( $wert ) . '"' : '' ) . ( '' !== $hilfe ? ' aria-describedby="h-' . $name . '"' : '' ) . ' ' . $mehr . '>'
		. ( '' !== $hilfe ? '<p class="hilfe" id="h-' . $name . '">' . e( $hilfe ) . '</p>' : '' ) . '</div>';
}

function academy_formular( string $pfad, string $felder, string $knopf, string $klasse = 'b' ): string {
	return '<form method="post" action="' . e( academy_url( $pfad ) ) . '" class="st">' . academy_token_feld() . $felder . '<div class="reihe"><button class="' . $klasse . '">' . e( $knopf ) . '</button></div></form>';
}

/** Schmale Karte mit Überschrift, wie sie alle Seiten hier verwenden. */
function academy_karte( string $titel, string $inhalt, array $opt = array() ): void {
	academy_seite( $titel, '<div class="formular k pad st"><h1>' . e( $titel ) . '</h1>' . $inhalt . '</div>', $opt );
}

/** Ein Passwort kommt genau so an, wie es getippt wurde. */
function academy_passwort_feld( string $name = 'passwort' ): string {
	return is_string( $_POST[ $name ] ?? null ) ? $_POST[ $name ] : '';
}

// ---------- Anmelden und abmelden ----------

function academy_anmelden_seite( string $email = '', int $status = 200 ): void {
	$ziel = academy_ziel( $_POST['ziel'] ?? $_GET['ziel'] ?? '/' );
	if ( academy_ich() ) {
		academy_weiter( $ziel );
	}
	$felder = '<input type="hidden" name="ziel" value="' . e( $ziel ) . '">'
		. academy_zeile_feld( 'email', 'Mailadresse', 'email', 'required autocomplete="username" maxlength="190"', $email )
		. academy_zeile_feld( 'passwort', 'Passwort', 'password', 'required autocomplete="current-password"' );
	$links  = '<a href="' . e( academy_url( '/passwort-vergessen' ) ) . '">Passwort vergessen</a>';
	if ( academy_option( 'registrierung' ) ) {
		$links .= ' · <a href="' . e( academy_url( '/registrieren' ) ) . '">Konto anlegen</a>';
	}
	academy_karte( 'Anmelden', academy_formular( '/anmelden', $felder, 'Anmelden' ) . '<p class="klein">' . $links . '</p>', array( 'status' => $status ) );
}

function academy_anmelden_absenden(): void {
	$email = academy_email( academy_feld( 'email' ) );
	$ip    = academy_ip();
	// Das Konto zählt zuletzt und nur bei erlaubten Versuchen. Sonst könnte ein einzelner Anschluss fremde Konten aussperren.
	$frei  = academy_bremse( 'login-ip', $ip, 100, ACADEMY_FENSTER )
		&& academy_bremse( 'login-paar', "$email|$ip", 10, ACADEMY_FENSTER )
		&& academy_bremse( 'login-konto', $email, 40, ACADEMY_FENSTER );
	if ( ! $frei ) {
		academy_meldung( 'Das waren zu viele Versuche. Warte eine Viertelstunde oder setz dein Passwort neu.', 'fehler' );
		academy_anmelden_seite( $email, 429 );
		return;
	}
	$konto = academy_passwort_stimmt( $email, academy_passwort_feld() );
	if ( ! $konto ) {
		academy_meldung( 'Mailadresse oder Passwort stimmt nicht.', 'fehler' );
		academy_anmelden_seite( $email, 401 );
		return;
	}
	// Ab hier ist das Passwort richtig, die Auskunft geht also an den richtigen Menschen.
	if ( ! $konto['aktiv'] ) {
		academy_meldung( 'Dein Konto ist gesperrt. Wende dich an die Leitung der Academy.', 'fehler' );
		academy_anmelden_seite( $email, 403 );
		return;
	}
	academy_bremse_loesen( 'login-ip', $ip, false );
	academy_bremse_loesen( 'login-konto', $email );
	academy_bremse_loesen( 'login-paar', "$email|$ip" );
	academy_anmelden( (int) $konto['id'] );
	academy_weiter( academy_ziel( $_POST['ziel'] ?? '/' ) );
}

function academy_abmelden_absenden(): void {
	academy_abmelden();
	academy_meldung( 'Du bist abgemeldet.' );
	academy_weiter( academy_option( 'gesperrt' ) ? '/anmelden' : '/' );
}

// ---------- Passwort vergessen und setzen ----------

function academy_vergessen_seite(): void {
	academy_karte(
		'Passwort vergessen',
		'<p>Wir schicken dir einen Link, mit dem du ein neues Passwort setzt. Er gilt eine Stunde.</p>'
		. academy_formular( '/passwort-vergessen', academy_zeile_feld( 'email', 'Mailadresse', 'email', 'required autocomplete="username" maxlength="190"' ), 'Link anfordern' )
		. '<p class="klein"><a href="' . e( academy_url( '/anmelden' ) ) . '">Zurück zur Anmeldung</a></p>'
	);
}

function academy_vergessen_absenden(): void {
	$email = academy_email( academy_feld( 'email' ) );
	if ( ! academy_bremse( 'mail-ip', academy_ip(), 40, 3600 ) ) {
		academy_fehlerseite( 429 );
	}
	// Weder Text noch Dauer der Antwort verraten, ob es ein Konto gibt oder die Grenze erreicht ist.
	if ( academy_bremse( 'mail-konto', $email, 3, 3600 ) ) {
		academy_danach(
			function () use ( $email ) {
				$konto = academy_konto_mit_email( $email );
				if ( $konto && $konto['aktiv'] ) {
					academy_mail(
						$konto['email'],
						'Neues Passwort für die Academy',
						'Setz dein Passwort neu',
						array( 'Jemand hat für dein Konto ein neues Passwort angefordert. Der Link gilt eine Stunde.', 'Warst du das nicht, kannst du diese Mail löschen. Dein Passwort bleibt dann, wie es ist.' ),
						'Passwort setzen',
						academy_url( '/passwort-setzen?k=' . academy_schluessel_neu( (int) $konto['id'], 'passwort' ), true )
					);
				}
			}
		);
	}
	academy_meldung( 'Gibt es zu dieser Adresse ein Konto, ist gleich eine Mail unterwegs. Schau auch im Spamordner nach.' );
	academy_weiter( '/anmelden' );
}

function academy_setzen_seite(): void {
	// Die Adresse enthält den Schlüssel und darf an niemanden weitergegeben werden.
	header( 'Referrer-Policy: no-referrer' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	$k     = $_POST['k'] ?? $_GET['k'] ?? '';
	$konto = academy_schluessel_konto( $k );
	if ( ! $konto ) {
		academy_karte(
			'Dieser Link gilt nicht mehr',
			'<p>Er ist abgelaufen oder wurde schon verwendet. Fordere einfach einen neuen an.</p><p><a class="b" href="' . e( academy_url( '/passwort-vergessen' ) ) . '">Neuen Link anfordern</a></p>',
			array( 'status' => 410 )
		);
		return;
	}
	$felder = '<input type="hidden" name="k" value="' . e( $k ) . '">'
		. academy_zeile_feld( 'email', 'Mailadresse', 'email', 'readonly autocomplete="username"', $konto['email'] )
		. academy_zeile_feld( 'passwort', 'Neues Passwort', 'password', 'required minlength="10" autocomplete="new-password"', '', 'Mindestens 10 Zeichen. Ein kurzer Satz lässt sich gut merken.' )
		. academy_zeile_feld( 'passwort2', 'Noch einmal', 'password', 'required minlength="10" autocomplete="new-password"' );
	academy_karte( 'Passwort setzen', academy_formular( '/passwort-setzen', $felder, 'Speichern und anmelden' ) );
}

function academy_setzen_absenden(): void {
	$k     = is_string( $_POST['k'] ?? null ) ? $_POST['k'] : '';
	$konto = academy_schluessel_konto( $k );
	if ( ! $konto ) {
		academy_setzen_seite();
		return;
	}
	try {
		if ( academy_passwort_feld() !== academy_passwort_feld( 'passwort2' ) ) {
			throw new AcademyFehler( 'Die beiden Passwörter sind verschieden.' );
		}
		$ok = academy_schluessel_einloesen( $k, academy_passwort_feld() );
	} catch ( AcademyFehler $f ) {
		academy_meldung( $f->getMessage(), 'fehler' );
		$ok = false;
	}
	if ( ! $ok ) {
		academy_setzen_seite();
		return;
	}
	academy_bremse_loesen( 'login-konto', $konto['email'] );
	academy_bremse_loesen( 'login-paar', $konto['email'] . '|' . academy_ip() );
	academy_anmelden( (int) $konto['id'] );
	academy_meldung( 'Dein Passwort ist gespeichert. Du bist jetzt angemeldet.' );
	academy_weiter( '/' );
}

// ---------- Registrieren ----------

function academy_registrieren_seite( string $name = '', string $email = '' ): void {
	if ( ! academy_option( 'registrierung' ) ) {
		academy_fehlerseite( 404 );
	}
	if ( academy_ich() ) {
		academy_weiter( '/' );
	}
	academy_karte(
		'Konto anlegen',
		'<p>Du bekommst eine Mail mit einem Link. Damit bestätigst du deine Adresse und setzt dein Passwort.</p>'
		. academy_formular(
			'/registrieren',
			academy_zeile_feld( 'name', 'Name', 'text', 'required autocomplete="name" maxlength="100"', $name, 'Ein Vorname oder ein Spitzname reicht.' )
			. academy_zeile_feld( 'email', 'Mailadresse', 'email', 'required autocomplete="username" maxlength="190"', $email ),
			'Konto anlegen'
		)
		. '<p class="klein mut">Was mit deinen Daten passiert, steht unter <a href="' . e( academy_url( '/datenschutz' ) ) . '">Datenschutz</a>.</p>'
	);
}

function academy_registrieren_absenden(): void {
	if ( ! academy_option( 'registrierung' ) ) {
		academy_fehlerseite( 404 );
	}
	$name  = academy_feld( 'name' );
	$email = academy_feld( 'email' );
	try {
		$sauber = academy_konto_pruefen( array( 'name' => $name, 'email' => $email ) );
	} catch ( AcademyFehler $f ) {
		academy_meldung( $f->getMessage(), 'fehler' );
		academy_registrieren_seite( $name, $email );
		return;
	}
	if ( ! academy_bremse( 'mail-ip', academy_ip(), 40, 3600 ) ) {
		academy_fehlerseite( 429 );
	}
	if ( academy_bremse( 'mail-konto', $sauber['email'], 3, 3600 ) ) {
		academy_danach( fn() => academy_registrieren_abschliessen( $sauber['name'], $sauber['email'] ) );
	}
	academy_meldung( 'Schau in dein Postfach. Dort liegt gleich eine Mail mit dem nächsten Schritt, vielleicht im Spamordner.' );
	academy_weiter( '/anmelden' );
}

/** Der Name steht absichtlich nicht in der Mail, sonst könnte jemand damit fremden Menschen Werbung schicken. */
function academy_registrieren_abschliessen( string $name, string $email ): void {
	$konto = academy_konto_mit_email( $email );
	if ( $konto && $konto['angemeldet'] ) {
		if ( $konto['aktiv'] ) {
			academy_mail( $email, 'Du hast schon ein Konto', 'Du hast schon ein Konto', array( 'Jemand wollte mit deiner Mailadresse ein neues Konto in der Academy anlegen. Du hast aber schon eines.', 'Weißt du dein Passwort nicht mehr, setz auf der Anmeldeseite ein neues.' ), 'Zur Anmeldung', academy_url( '/anmelden', true ) );
		}
		return;
	}
	if ( $konto && ! $konto['aktiv'] ) {
		return;
	}
	// Ein eingeladenes Konto bleibt, wie es ist, und bekommt nur einen neuen Link.
	$id  = $konto ? (int) $konto['id'] : academy_konto_anlegen( $name, $email, 'lernende' );
	$art = $konto && ! academy_registrierung_offen( $id ) ? 'passwort' : 'registrierung';
	academy_mail(
		$email,
		'Bestätige dein Konto in der Academy',
		'Nur noch ein Schritt',
		array( 'Setz ein Passwort, dann kannst du loslegen. Der Link gilt ' . ( 'passwort' === $art ? 'eine Stunde.' : 'einen Tag.' ), 'Hast du kein Konto angelegt, kannst du diese Mail löschen.' ),
		'Passwort setzen',
		academy_url( '/passwort-setzen?k=' . academy_schluessel_neu( $id, $art ), true )
	);
}

function academy_registrierung_offen( int $konto_id ): bool {
	$q = academy_db()->prepare( 'SELECT 1 FROM ' . academy_t( 'schluessel' ) . " WHERE konto_id = ? AND art = 'registrierung'" );
	$q->execute( array( $konto_id ) );
	return (bool) $q->fetchColumn();
}

// ---------- Eigenes Konto ----------

function academy_konto_seite(): void {
	$ich  = academy_ich();
	$was  = fn( $w ) => '<input type="hidden" name="was" value="' . $w . '">';
	$html = '<h1>Dein Konto</h1><p class="mut">' . e( $ich['email'] ) . ' · ' . e( academy_kontorollen()[ $ich['rolle'] ]['name'] ) . '</p>'
		. '<div class="zwei"><section class="k pad st"><h2>Name</h2>'
		. academy_formular( '/konto', $was( 'name' ) . academy_zeile_feld( 'name', 'Name', 'text', 'required autocomplete="name" maxlength="100"', $ich['name'] ), 'Speichern' )
		. '</section><section class="k pad st"><h2>Passwort</h2>'
		. academy_formular(
			'/konto',
			$was( 'passwort' )
			. academy_zeile_feld( 'alt', 'Bisheriges Passwort', 'password', 'required autocomplete="current-password"' )
			. academy_zeile_feld( 'passwort', 'Neues Passwort', 'password', 'required minlength="10" autocomplete="new-password"', '', 'Mindestens 10 Zeichen. Auf anderen Geräten wirst du abgemeldet.' )
			. academy_zeile_feld( 'passwort2', 'Noch einmal', 'password', 'required minlength="10" autocomplete="new-password"' ),
			'Passwort ändern'
		)
		. '</section><section class="k pad st"><h2>Deine Daten</h2><p>Lade alles herunter, was die Academy über dich gespeichert hat: Konto, Lernstand, Texte und Zahl der KI-Aufrufe.</p><p><a class="b o" href="' . e( academy_url( '/konto/daten' ) ) . '" download>Daten herunterladen</a></p>'
		. '</section><section class="k pad st"><h2>Konto löschen</h2><p>Dein Konto, dein Lernstand und alle deine Texte verschwinden sofort und endgültig.</p>'
		. academy_formular( '/konto', $was( 'loeschen' ) . academy_zeile_feld( 'pruefung', 'Dein Passwort zur Bestätigung', 'password', 'required autocomplete="current-password"' ), 'Konto endgültig löschen', 'b o' )
		. '</section></div>'
		. academy_formular( '/abmelden', '', 'Abmelden', 'b o' );
	academy_seite( 'Dein Konto', '<div class="st">' . $html . '</div>', array( 'aktiv' => 'konto' ) );
}

function academy_konto_absenden(): void {
	$ich = academy_ich();
	$id  = (int) $ich['id'];
	try {
		switch ( $_POST['was'] ?? '' ) {
			case 'name':
				academy_konto_aendern( $id, array( 'name' => academy_feld( 'name' ) ) );
				academy_meldung( 'Dein Name ist gespeichert.' );
				break;
			case 'passwort':
				academy_eigenes_passwort( $ich, academy_passwort_feld( 'alt' ) );
				if ( academy_passwort_feld() !== academy_passwort_feld( 'passwort2' ) ) {
					throw new AcademyFehler( 'Die beiden neuen Passwörter sind verschieden.' );
				}
				academy_konto_aendern( $id, array( 'passwort' => academy_passwort_feld() ) );
				academy_anmelden( $id );
				academy_meldung( 'Dein Passwort ist geändert. Andere Geräte sind abgemeldet.' );
				break;
			case 'loeschen':
				academy_eigenes_passwort( $ich, academy_passwort_feld( 'pruefung' ) );
				academy_konto_loeschen( $id );
				academy_abmelden();
				academy_meldung( 'Dein Konto und alle deine Daten sind gelöscht.' );
				academy_weiter( '/anmelden' );
			default:
				academy_fehlerseite( 400 );
		}
	} catch ( AcademyFehler $f ) {
		academy_meldung( $f->getMessage(), 'fehler' );
	}
	academy_weiter( '/konto' );
}

/** Fragt vor heiklen Änderungen das Passwort ab, falls jemand an einem fremden offenen Gerät sitzt. */
function academy_eigenes_passwort( array $ich, string $passwort ): void {
	if ( ! academy_bremse( 'konto', (string) $ich['id'], 10, ACADEMY_FENSTER ) ) {
		throw new AcademyFehler( 'Das waren zu viele Versuche. Warte eine Viertelstunde.' );
	}
	if ( ! academy_passwort_stimmt( $ich['email'], $passwort ) ) {
		throw new AcademyFehler( 'Das bisherige Passwort stimmt nicht.' );
	}
	academy_bremse_loesen( 'konto', (string) $ich['id'] );
}

function academy_konto_daten(): void {
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="academy-meine-daten.json"' );
	echo json_encode( academy_daten_export( (int) academy_ich()['id'] ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
}

// ---------- Rechtstexte und robots.txt ----------

function academy_rechtstext( string $name, string $titel ): void {
	$text = trim( (string) academy_option( $name ) );
	academy_seite( $titel, '<div class="k pad st"><h1>' . e( $titel ) . '</h1>' . ( '' === $text ? '<p class="mut">Dieser Text ist noch nicht ausgefüllt.</p>' : academy_absaetze( $text ) ) . '</div>', array( 'aktiv' => $name ) );
}

function academy_robots(): void {
	header( 'Content-Type: text/plain; charset=utf-8' );
	// Ein Verbot für die ganze Seite würde verhindern, dass Suchmaschinen das noindex der gesperrten Seite lesen.
	echo "User-agent: *\n";
	foreach ( array( '/api/', '/konto', '/passwort-setzen', '/verwaltung' ) as $pfad ) {
		echo 'Disallow: ' . academy_url( $pfad ) . "\n";
	}
}

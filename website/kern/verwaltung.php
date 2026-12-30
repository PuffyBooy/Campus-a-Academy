<?php
/** Verwaltung: Übersicht, Menschen, Einstellungen, Rechtstexte. Lernstände kommen hier nirgends vor, eingereichte Meldungen zeigt abgabe.php. */

defined( 'ACADEMY' ) || exit;

const ACADEMY_EINLADEN_MAX     = 50;
const ACADEMY_MENSCHEN_JE_SEITE = 50;

academy_route( 'GET', '/verwaltung', 'academy_verwaltung_seite', 'verwalten' );
academy_route( 'POST', '/verwaltung/testmail', 'academy_testmail', 'leiten' );
academy_route( 'POST', '/verwaltung/ki-testen', 'academy_ki_test_absenden', 'leiten' );
academy_route( 'GET', '/verwaltung/menschen', 'academy_menschen_seite', 'leiten' );
academy_route( 'POST', '/verwaltung/menschen', 'academy_einladen_absenden', 'leiten' );
academy_route( 'GET', '/verwaltung/mensch', 'academy_mensch_seite', 'leiten' );
academy_route( 'POST', '/verwaltung/mensch', 'academy_mensch_absenden', 'leiten' );
academy_route( 'GET', '/verwaltung/einstellungen', 'academy_einstellungen_seite', 'leiten' );
academy_route( 'POST', '/verwaltung/einstellungen', 'academy_einstellungen_absenden', 'leiten' );
academy_route( 'POST', '/verwaltung/zugangsdaten', 'academy_zugangsdaten_absenden', 'leiten' );
academy_route( 'GET', '/verwaltung/rechtstexte', 'academy_rechtstexte_seite', 'leiten' );
academy_route( 'POST', '/verwaltung/rechtstexte', 'academy_rechtstexte_absenden', 'leiten' );

/** Seite mit den Reitern der Verwaltung. Die Redaktion sieht Übersicht, Abgaben und Redaktionssitzung. */
function academy_verwaltung_rahmen( string $titel, string $html, string $hier, int $status = 200, array $skripte = array() ): void {
	$punkte = array( '/verwaltung' => 'Übersicht', '/verwaltung/abgaben' => 'Abgaben', '/verwaltung/sitzung' => 'Redaktionssitzung' );
	if ( academy_darf( 'leiten' ) ) {
		$punkte += array( '/verwaltung/menschen' => 'Menschen', '/verwaltung/einstellungen' => 'Einstellungen', '/verwaltung/rechtstexte' => 'Rechtstexte' );
	}
	$reiter = '';
	foreach ( $punkte as $pfad => $name ) {
		$reiter .= '<a class="b' . ( $pfad === $hier ? '" aria-current="page' : ' o' ) . '" href="' . e( academy_url( $pfad ) ) . '">' . $name . '</a>';
	}
	$reiter = '<nav class="reihe" aria-label="Verwaltung">' . $reiter . '</nav>';
	academy_seite( $titel, '<div class="st"><h1>' . e( $titel ) . '</h1>' . $reiter . $html . '</div>', array( 'breit' => true, 'aktiv' => 'verwaltung', 'status' => $status, 'skripte' => $skripte ) );
}

function academy_datum( ?string $zeit ): string {
	return $zeit ? date( 'j.n.Y', (int) strtotime( $zeit ) ) : '';
}

/** Auswahlfeld. $werte sind Wert => Text. */
function academy_auswahl( string $name, string $titel, array $werte, string $jetzt, string $hilfe = '' ): string {
	$html = '';
	foreach ( $werte as $wert => $text ) {
		$html .= '<option value="' . e( $wert ) . '"' . ( $wert === $jetzt ? ' selected' : '' ) . '>' . e( $text ) . '</option>';
	}
	return '<div class="feld"><label for="f-' . $name . '">' . e( $titel ) . '</label><select id="f-' . $name . '" name="' . $name . '"' . ( '' !== $hilfe ? ' aria-describedby="h-' . $name . '"' : '' ) . '>' . $html . '</select>'
		. ( '' !== $hilfe ? '<p class="hilfe" id="h-' . $name . '">' . e( $hilfe ) . '</p>' : '' ) . '</div>';
}

function academy_haken( string $name, string $text, bool $an, string $mehr = '' ): string {
	return '<div class="feld"><label><input type="checkbox" name="' . $name . '" value="1"' . ( $an ? ' checked' : '' ) . ' ' . $mehr . '> ' . e( $text ) . '</label></div>';
}

// ---------- Übersicht ----------

/** Stand eines Rechtstextes: leer, luecken oder fertig. Solange eine eckige Klammer darin steht, ist er nicht fertig. */
function academy_rechtstext_stand( string $name ): string {
	$text = trim( (string) academy_option( $name ) );
	return '' === $text ? 'leer' : ( preg_match( '/[\[\]]/', $text ) ? 'luecken' : 'fertig' );
}

/**
 * Alle Punkte der Übersicht als array( Titel, erledigt (null = Hinweis), Stand, nächster Schritt ).
 */
function academy_verwaltung_punkte(): array {
	$punkte = array();

	$https    = str_starts_with( (string) academy_config( 'adresse' ), 'https://' );
	$punkte[] = array( 'HTTPS', $https, $https ? 'Die Academy läuft nur verschlüsselt.' : 'Die Adresse in config.php beginnt mit http.', $https ? '' : 'Schalte beim Hoster das SSL-Zertifikat ein und ändere danach in config.php bei adresse das http auf https.' );

	$punkte[] = academy_punkt_mail();

	$ki     = academy_ki_an();
	$fehler = academy_option( 'ki_fehler' );
	$stand  = $ki ? 'Eingerichtet mit ' . academy_option( 'ki_modell' ) . '.' : 'Kein Schlüssel eingetragen. Interviews laufen mit festen Texten, die Rückmeldung zu Texten ist aus.';
	if ( $ki && is_array( $fehler ) && academy_darf( 'leiten' ) ) {
		$stand .= ' Letzter Ausfall am ' . date( 'j.n.Y, H:i', (int) $fehler['zeit'] ) . ': ' . $fehler['grund'] . '.';
	}
	$punkte[]  = array( 'KI', $ki, $stand, $ki ? '' : 'Trag in den Einstellungen einen KI-Schlüssel ein.' );
	$verbrauch = academy_ki_verbrauch();
	$punkte[]  = array( 'KI heute', null, sprintf( '%d von %d Aufrufen, verteilt auf %s.', $verbrauch['gesamt'], academy_option( 'limit_gesamt' ), 1 === $verbrauch['personen'] ? 'eine Person' : $verbrauch['personen'] . ' Personen' ), '' );

	$zu       = academy_option( 'gesperrt' );
	$punkte[] = array( 'Zugang', null, $zu ? 'Gesperrt. Nur angemeldete Menschen sehen die Academy.' : 'Offen. Alle können die Academy sehen.', '' );

	foreach ( array( 'impressum' => 'Impressum', 'datenschutz' => 'Datenschutz' ) as $name => $titel ) {
		$punkte[] = array( $titel ) + array(
			'leer'    => array( 1 => false, 2 => 'Noch leer.', 3 => 'Fülle den Text unter Rechtstexte aus und lass ihn prüfen.' ),
			'luecken' => array( 1 => false, 2 => 'Es stehen noch eckige Klammern darin.', 3 => 'Ersetze jede Klammer durch deine Angaben.' ),
			'fertig'  => array( 1 => true, 2 => 'Ausgefüllt. Ob alles stimmt, muss ein Mensch prüfen.', 3 => '' ),
		)[ academy_rechtstext_stand( $name ) ];
	}

	$php      = version_compare( PHP_VERSION, '8.2', '>=' );
	$punkte[] = array( 'PHP', $php, 'Version ' . PHP_VERSION . '.', $php ? '' : 'Stell beim Hoster eine neuere Version ein, am besten die empfohlene.' );
	return $punkte;
}

function academy_punkt_mail(): array {
	$fehler = academy_mail_fehler();
	$test   = (int) academy_option( 'mail_test' );
	if ( $fehler ) {
		$genau = academy_darf( 'leiten' ) ? 'Letzter Fehler am ' . date( 'j.n.Y, H:i', (int) $fehler['zeit'] ) . ': ' . $fehler['meldung'] : 'Der letzte Versand ist fehlgeschlagen.';
		return array( 'Mailversand', false, $genau, academy_mail_fehler_text() );
	}
	if ( ! academy_mail_smtp() ) {
		return array( 'Mailversand', false, 'Kein Postfach eingetragen. Der Webserver verschickt selbst, das landet oft im Spam.', 'Trag in den Einstellungen ein Postfach ein.' );
	}
	if ( ! $test ) {
		return array( 'Mailversand', false, 'Das Postfach ist eingetragen, aber noch nicht getestet.', 'Klick auf „Testmail an mich senden“ und schau in dein Postfach.' );
	}
	return array( 'Mailversand', true, 'Der Mailserver hat am ' . date( 'j.n.Y, H:i', $test ) . ' eine Testmail angenommen.', '' );
}

function academy_verwaltung_seite(): void {
	$zeilen = '';
	$offen  = 0;
	foreach ( academy_verwaltung_punkte() as list( $titel, $ok, $stand, $schritt ) ) {
		$offen  += false === $ok ? 1 : 0;
		$marke   = null === $ok ? '' : '<span class="status ' . ( $ok ? 'gut">Erledigt' : 'offen">Offen' ) . '</span>';
		$zeilen .= '<tr><th scope="row">' . e( $titel ) . '</th><td>' . $marke . '</td><td>' . e( $stand ) . ( '' !== $schritt ? '<br><strong>' . e( $schritt ) . '</strong>' : '' ) . '</td></tr>';
	}
	$html = '<p>' . ( 0 === $offen ? 'Alles ist eingerichtet.' : ( 1 === $offen ? 'Ein Punkt ist noch offen.' : $offen . ' Punkte sind noch offen.' ) ) . '</p>'
		. '<div class="k pad"><div class="rollt"><table class="tabelle"><thead><tr><th scope="col">Punkt</th><th scope="col">Status</th><th scope="col">Stand</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div></div>';
	if ( academy_darf( 'leiten' ) ) {
		$html .= '<div class="reihe">' . academy_formular( '/verwaltung/testmail', '', 'Testmail an mich senden', 'b o' ) . ( academy_ki_an() ? academy_formular( '/verwaltung/ki-testen', '', 'KI testen', 'b o' ) : '' ) . '</div>'
			. '<p class="klein mut">Die Testmail geht an ' . e( academy_ich()['email'] ) . '. „KI testen“ zählt als ein KI-Aufruf.</p>';
	}
	academy_verwaltung_rahmen( 'Verwaltung', $html, '/verwaltung' );
}

function academy_testmail(): void {
	$an = academy_ich()['email'];
	$ok = academy_mail(
		$an,
		'Testmail der campus a academy',
		'Der Mailversand funktioniert',
		array( 'Diese Mail wurde in der Verwaltung ausgelöst.', 'Liegt sie im Spam, frag deinen Hoster nach den Einträgen SPF und DKIM für deine Domain.' ),
		'Zur Verwaltung',
		academy_url( '/verwaltung', true )
	);
	academy_merker_setzen( 'mail_test', $ok ? time() : null );
	if ( $ok ) {
		academy_meldung( "Die Testmail ist unterwegs an $an. Schau auch im Spam nach." );
	} else {
		academy_meldung( 'Die Testmail konnte nicht gesendet werden. ' . academy_mail_fehler_text(), 'fehler' );
	}
	academy_weiter( '/verwaltung' );
}

function academy_ki_test_absenden(): void {
	$test = academy_ki_testen();
	if ( $test['ok'] ) {
		academy_option_setzen( 'ki_fehler', null );
	}
	academy_meldung( $test['text'], $test['ok'] ? 'gut' : 'fehler' );
	academy_weiter( '/verwaltung' );
}

// ---------- Menschen ----------

/** Name => Text für Auswahlfelder. */
function academy_rollen_auswahl(): array {
	return array_map( fn( $r ) => $r['name'], academy_kontorollen() );
}

/** Ob das Konto noch auf ein erstes Passwort wartet. */
function academy_einladung_offen( int $id ): bool {
	$q = academy_db()->prepare( 'SELECT 1 FROM ' . academy_t( 'konten' ) . ' WHERE id = ? AND passwort IS NULL AND aktiv = 1' );
	$q->execute( array( $id ) );
	return (bool) $q->fetchColumn();
}

/** Schickt eine Einladung mit neuem Link. eingeladen steht nur, wenn der Mailserver sie angenommen hat. */
function academy_einladung_senden( array $konto ): bool {
	$k  = academy_schluessel_neu( (int) $konto['id'], 'einladung' );
	$ok = academy_mail(
		$konto['email'],
		'Deine Einladung zur campus a academy',
		'Willkommen in der Academy',
		array(
			'Hallo ' . $konto['name'] . ',',
			'du bist eingeladen. In der campus a academy lernst du journalistisches Arbeiten mit Kursen, Fällen und Übungsinterviews.',
			'Setz zuerst dein Passwort. Danach meldest du dich mit dieser Mailadresse an.',
			'Der Link gilt 7 Tage, bis ' . date( 'j.n.Y, H:i', time() + 7 * 86400 ) . ' Uhr. Danach kannst du auf der Anmeldeseite unter „Passwort vergessen“ einen neuen anfordern.',
			'Kennst du die Academy nicht? Dann lösch diese Mail einfach.',
		),
		'Passwort setzen',
		academy_url( '/passwort-setzen?k=' . $k, true )
	);
	if ( $ok ) {
		academy_konto_aendern( (int) $konto['id'], array( 'eingeladen' => academy_jetzt() ) );
	}
	return $ok;
}

/**
 * Legt ein Konto an und lädt ein.
 *
 * @return array{konto:bool,mail:bool,text:string}
 */
function academy_einladen( string $name, string $email, string $rolle, bool $senden = true ): array {
	try {
		$konto = academy_konto( academy_konto_anlegen( $name, $email, $rolle ) );
	} catch ( AcademyFehler $f ) {
		return array( 'konto' => false, 'mail' => false, 'text' => $f->getMessage() );
	}
	if ( ! $senden ) {
		return array( 'konto' => true, 'mail' => false, 'text' => 'Das Konto ist angelegt. Die Mail wurde nicht versucht, weil der Mailserver gerade nicht funktioniert. Sende die Einladung später erneut.' );
	}
	$ok = academy_einladung_senden( $konto );
	return array(
		'konto' => true,
		'mail'  => $ok,
		'text'  => $ok ? 'Die Einladung ist verschickt.' : 'Das Konto ist angelegt, aber die Mail konnte nicht gesendet werden. ' . academy_mail_fehler_text() . ' Sende die Einladung danach erneut.',
	);
}

/**
 * Lädt mehrere Menschen ein, eine Zeile „Name, Mailadresse“ pro Person.
 *
 * @return array{ergebnisse:array,rest:string,zuviel:int} rest sind Zeilen, die noch nicht erledigt sind.
 */
function academy_einladen_viele( string $text, string $rolle ): array {
	$zeilen     = array_values( array_filter( array_map( 'trim', preg_split( '/\R/u', $text ) ?: array() ), 'strlen' ) );
	$zuviel     = array_slice( $zeilen, ACADEMY_EINLADEN_MAX );
	$offen      = array();
	$ergebnisse = array();
	$senden     = true;
	if ( academy_mail_smtp() ) {
		academy_mail_verbindung( true );
	}
	foreach ( array_slice( $zeilen, 0, ACADEMY_EINLADEN_MAX ) as $zeile ) {
		// Getrennt wird am letzten Komma, damit auch „Muster, Max, max@…“ geht.
		$e = preg_match( '/^(.+)[,;\t]\s*([^,;\t]+)$/u', $zeile, $t )
			? academy_einladen( trim( $t[1], " \t,;\"" ), trim( $t[2], " \t\"<>" ), $rolle, $senden )
			: array( 'konto' => false, 'mail' => false, 'text' => 'Die Zeile hat nicht die Form „Name, Mailadresse“.' );

		$ergebnisse[] = $e + array( 'zeile' => $zeile );
		if ( ! $e['konto'] ) {
			$offen[] = $zeile;
		} elseif ( $senden && ! $e['mail'] ) {
			// Ist der Server nicht erreichbar, würde jede weitere Mail bis zum Zeitlimit warten.
			$senden = ! in_array( academy_mail_fehler()['art'] ?? '', array( 'verbindung', 'anmeldung' ), true );
		}
	}
	academy_mail_verbindung( false );
	return array( 'ergebnisse' => $ergebnisse, 'rest' => implode( "\n", array_merge( $offen, $zuviel ) ), 'zuviel' => count( $zuviel ) );
}

function academy_einladen_absenden(): void {
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 );
	}
	$name  = academy_feld( 'name' );
	$email = academy_feld( 'email' );
	$rolle = academy_feld( 'rolle' );
	$liste = academy_feld( 'liste' );
	$daten = array( 'ergebnisse' => array(), 'rest' => '', 'zuviel' => 0 );
	if ( '' !== $liste && 'leitung' === $rolle ) {
		$daten['rest'] = $liste;
		academy_meldung( 'Die Leitung lädst du nur einzeln ein. Wähle für die Liste eine andere Rolle.', 'fehler' );
	} elseif ( '' !== $liste ) {
		$daten = academy_einladen_viele( $liste, $rolle );
	}
	if ( '' !== $name || '' !== $email ) {
		$e = academy_einladen( $name, $email, $rolle );
		array_unshift( $daten['ergebnisse'], $e + array( 'zeile' => trim( "$name, $email", ', ' ) ) );
		if ( $e['konto'] ) {
			$name  = '';
			$email = '';
		}
	} elseif ( '' === $liste ) {
		academy_meldung( 'Trag einen Namen und eine Mailadresse ein.', 'fehler' );
	}
	academy_menschen_seite( $daten + compact( 'name', 'email', 'rolle' ) );
}

function academy_menschen_seite( array $daten = array() ): void {
	$html = '';
	if ( ! empty( $daten['ergebnisse'] ) ) {
		$zeilen = '';
		foreach ( $daten['ergebnisse'] as $e ) {
			$zeilen .= '<tr><td>' . e( $e['zeile'] ) . '</td><td><span class="status ' . ( $e['mail'] ? 'gut">Eingeladen' : 'offen">' . ( $e['konto'] ? 'Mail fehlt' : 'Nicht angelegt' ) ) . '</span></td><td>' . e( $e['text'] ) . '</td></tr>';
		}
		$html .= '<section class="k pad st" role="status"><h2>Ergebnis</h2><div class="rollt"><table class="tabelle"><tbody>' . $zeilen . '</tbody></table></div>'
			. ( $daten['zuviel'] ? '<p>Pro Durchgang gehen ' . ACADEMY_EINLADEN_MAX . ' Zeilen. Die übrigen ' . (int) $daten['zuviel'] . ' stehen noch im Feld. Klick noch einmal auf Einladen.</p>' : '' ) . '</section>';
	}

	$html .= '<details class="k pad"' . ( $daten ? ' open' : '' ) . '><summary>Menschen einladen</summary><div class="st"><p>Jede Person bekommt eine Mail mit einem Link und setzt ihr Passwort selbst. Der Link gilt 7 Tage.</p>'
		. academy_formular(
			'/verwaltung/menschen',
			academy_zeile_feld( 'name', 'Name', 'text', 'maxlength="100" autocomplete="off"', $daten['name'] ?? '' )
			. academy_zeile_feld( 'email', 'Mailadresse', 'email', 'maxlength="190" autocomplete="off"', $daten['email'] ?? '' )
			. academy_auswahl( 'rolle', 'Rolle', academy_rollen_auswahl(), $daten['rolle'] ?? 'lernende', 'Lernende nutzen die Academy. Die Redaktion liest und kommentiert zusätzlich die Abgaben. Die Leitung darf alles. Die Rolle gilt für den ganzen Durchgang.' )
			. '<div class="feld"><label for="f-liste">Mehrere auf einmal</label><textarea id="f-liste" name="liste" rows="6" spellcheck="false" aria-describedby="h-liste" placeholder="Vorname Nachname, name@beispiel.at">' . e( $daten['rest'] ?? '' ) . '</textarea>'
			. '<p class="hilfe" id="h-liste">Eine Person pro Zeile: Name, Komma, Mailadresse. Höchstens ' . ACADEMY_EINLADEN_MAX . ' Zeilen.</p></div>',
			'Einladen'
		) . '</div></details>';

	$suche = is_string( $_GET['suche'] ?? null ) ? mb_substr( trim( academy_text( $_GET['suche'] ) ), 0, 100 ) : '';
	$wo    = '';
	$werte = array();
	if ( '' !== $suche ) {
		$wie   = '%' . addcslashes( $suche, '%_\\' ) . '%';
		$wo    = ' WHERE name LIKE ? OR email LIKE ?';
		$werte = array( $wie, mb_strtolower( $wie ) );
	}
	$q = academy_db()->prepare( 'SELECT COUNT(*) FROM ' . academy_t( 'konten' ) . $wo );
	$q->execute( $werte );
	$zahl   = (int) $q->fetchColumn();
	$seiten = max( 1, (int) ceil( $zahl / ACADEMY_MENSCHEN_JE_SEITE ) );
	$seite  = min( $seiten, max( 1, (int) filter_var( $_GET['seite'] ?? 1, FILTER_VALIDATE_INT ) ) );
	$q      = academy_db()->prepare( 'SELECT ' . academy_konto_felder() . ', passwort IS NOT NULL AS hat_passwort FROM ' . academy_t( 'konten' ) . $wo . ' ORDER BY name, id LIMIT ' . ACADEMY_MENSCHEN_JE_SEITE . ' OFFSET ' . ( ( $seite - 1 ) * ACADEMY_MENSCHEN_JE_SEITE ) );
	$q->execute( $werte );

	$zeilen = '';
	foreach ( $q as $k ) {
		$link    = academy_url( '/verwaltung/mensch?id=' . (int) $k['id'] );
		$zeilen .= '<tr><td><a href="' . e( $link ) . '">' . e( $k['name'] ) . '</a></td><td>' . e( $k['email'] ) . '</td><td>' . e( academy_kontorollen()[ $k['rolle'] ]['name'] ?? $k['rolle'] ) . '</td><td>' . academy_konto_marke( $k ) . '</td><td>' . e( academy_datum( $k['angemeldet'] ) ?: 'noch nie' ) . '</td></tr>';
	}
	$html .= '<section class="k pad st"><h2>' . ( '' !== $suche ? 'Gefunden' : 'Alle Konten' ) . ' (' . $zahl . ')</h2>'
		. '<form method="get" action="' . e( academy_url( '/verwaltung/menschen' ) ) . '" class="reihe" role="search"><div class="feld"><label for="f-suche">Name oder Mailadresse</label><input type="search" id="f-suche" name="suche" maxlength="100" value="' . e( $suche ) . '"></div><button class="b o">Suchen</button></form>'
		. ( $zeilen ? '<div class="rollt"><table class="tabelle"><thead><tr><th scope="col">Name</th><th scope="col">Mailadresse</th><th scope="col">Rolle</th><th scope="col">Status</th><th scope="col">Zuletzt angemeldet</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>' : '<p class="mut">Niemand gefunden.</p>' );
	if ( $seiten > 1 ) {
		$blatt = fn( int $n, string $text ) => $n >= 1 && $n <= $seiten ? '<a class="b o" href="' . e( academy_url( '/verwaltung/menschen?' . http_build_query( array_filter( array( 'suche' => $suche, 'seite' => $n ) ) ) ) ) . '">' . $text . '</a>' : '';
		$html .= '<nav class="reihe" aria-label="Seiten">' . $blatt( $seite - 1, 'Zurück' ) . "<span>Seite $seite von $seiten</span>" . $blatt( $seite + 1, 'Weiter' ) . '</nav>';
	}
	academy_verwaltung_rahmen( 'Menschen', $html . '</section>', '/verwaltung/menschen' );
}

/** Status eines Kontos. $k braucht aktiv, eingeladen und hat_passwort. */
function academy_konto_marke( array $k ): string {
	if ( ! $k['aktiv'] ) {
		return '<span class="status offen">Gesperrt</span>';
	}
	if ( $k['hat_passwort'] ) {
		return '<span class="status gut">Aktiv</span>';
	}
	return '<span class="status offen">' . ( $k['eingeladen'] ? 'Eingeladen am ' . e( academy_datum( $k['eingeladen'] ) ) : 'Ohne Mail' ) . '</span>';
}

/** Konto aus der Adresse oder dem Formular. Fehlt es, endet die Anfrage. */
function academy_mensch( $id ): array {
	$konto = academy_konto( (int) filter_var( $id, FILTER_VALIDATE_INT ) );
	if ( ! $konto ) {
		academy_fehlerseite( 404, 'Dieses Konto gibt es nicht mehr.' );
	}
	return $konto;
}

function academy_mensch_seite(): void {
	$k                 = academy_mensch( $_GET['id'] ?? 0 );
	$id                = (int) $k['id'];
	$q                 = academy_db()->prepare( 'SELECT passwort IS NOT NULL FROM ' . academy_t( 'konten' ) . ' WHERE id = ?' );
	$q->execute( array( $id ) );
	$k['hat_passwort'] = (bool) $q->fetchColumn();

	$form = fn( string $was, string $felder, string $knopf, string $klasse = 'b o' ) => academy_formular( '/verwaltung/mensch', '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="was" value="' . $was . '">' . $felder, $knopf, $klasse );
	$html = '<p><a href="' . e( academy_url( '/verwaltung/menschen' ) ) . '">Zurück zur Liste</a></p>'
		. '<div class="k pad"><p>' . e( $k['email'] ) . '<br>' . academy_konto_marke( $k ) . '</p><p class="klein mut">Konto seit ' . e( academy_datum( $k['erstellt'] ) ) . '. Zuletzt angemeldet: ' . e( academy_datum( $k['angemeldet'] ) ?: 'noch nie' ) . '.</p></div>';

	if ( $id === (int) academy_ich()['id'] ) {
		$html .= '<div class="k pad"><p>Das ist dein eigenes Konto. Name, Passwort und Löschen findest du unter <a href="' . e( academy_url( '/konto' ) ) . '">Dein Konto</a>. Deine Rolle kann nur eine andere Person der Leitung ändern.</p></div>';
		academy_verwaltung_rahmen( $k['name'], $html, '/verwaltung/menschen' );
		return;
	}
	$html .= '<div class="zwei">';
	if ( $k['aktiv'] && ! $k['hat_passwort'] ) {
		$html .= '<section class="k pad st"><h2>Einladung</h2><p>Schickt eine neue Mail mit einem neuen Link. Der alte gilt dann nicht mehr.</p>' . $form( 'einladen', '', 'Einladung erneut senden', 'b' ) . '</section>';
	}
	$html .= '<section class="k pad st"><h2>Rolle</h2>' . $form( 'rolle', academy_auswahl( 'rolle', 'Rolle', academy_rollen_auswahl(), $k['rolle'], 'Danach muss sich die Person neu anmelden.' ), 'Rolle ändern' ) . '</section>'
		. '<section class="k pad st"><h2>' . ( $k['aktiv'] ? 'Sperren' : 'Entsperren' ) . '</h2>'
		. ( $k['aktiv']
			? '<p>Die Person wird sofort abgemeldet und kann sich nicht mehr anmelden. Ihr Lernstand bleibt.</p>' . $form( 'sperren', '', 'Konto sperren' )
			: '<p>Die Person kann sich danach wieder anmelden.</p>' . $form( 'entsperren', '', 'Konto entsperren' ) )
		. '</section><section class="k pad st"><h2>Löschen</h2><p>Konto, Lernstand und alle Texte verschwinden sofort und endgültig.</p>'
		. $form( 'loeschen', academy_haken( 'sicher', 'Ja, ' . $k['name'] . ' endgültig löschen', false, 'required' ), 'Konto löschen' ) . '</section></div>';
	academy_verwaltung_rahmen( $k['name'], $html, '/verwaltung/menschen' );
}

function academy_mensch_absenden(): void {
	$k    = academy_mensch( $_POST['id'] ?? 0 );
	$id   = (int) $k['id'];
	$ziel = "/verwaltung/mensch?id=$id";
	try {
		if ( $id === (int) academy_ich()['id'] ) {
			throw new AcademyFehler( 'Dein eigenes Konto kannst du hier nicht ändern.' );
		}
		switch ( $_POST['was'] ?? '' ) {
			case 'einladen':
				if ( ! academy_einladung_offen( $id ) ) {
					throw new AcademyFehler( 'Für dieses Konto ist keine Einladung offen.' );
				}
				if ( ! academy_einladung_senden( $k ) ) {
					throw new AcademyFehler( 'Die Mail konnte nicht gesendet werden. ' . academy_mail_fehler_text() );
				}
				academy_meldung( 'Die Einladung ist noch einmal verschickt.' );
				break;
			case 'rolle':
				academy_konto_aendern( $id, array( 'rolle' => academy_feld( 'rolle' ) ) );
				academy_meldung( 'Die Rolle ist geändert.' );
				break;
			case 'sperren':
				academy_konto_aendern( $id, array( 'aktiv' => 0 ) );
				academy_meldung( 'Das Konto ist gesperrt.' );
				break;
			case 'entsperren':
				academy_konto_aendern( $id, array( 'aktiv' => 1 ) );
				academy_meldung( 'Das Konto ist wieder frei.' );
				break;
			case 'loeschen':
				if ( empty( $_POST['sicher'] ) ) {
					throw new AcademyFehler( 'Setz zuerst das Häkchen.' );
				}
				academy_konto_loeschen( $id );
				academy_meldung( 'Das Konto ' . $k['email'] . ' ist gelöscht.' );
				$ziel = '/verwaltung/menschen';
				break;
			default:
				academy_fehlerseite( 400 );
		}
	} catch ( AcademyFehler $f ) {
		academy_meldung( $f->getMessage(), 'fehler' );
	}
	academy_weiter( $ziel );
}

// ---------- Einstellungen ----------

/** $aus sagt, welches Formular gerade mit einem Fehler zurückkommt: '', 'einstellungen' oder 'zugangsdaten'. */
function academy_einstellungen_seite( string $aus = '', string $extra = '' ): void {
	$da   = 'einstellungen' === $aus;
	$an   = fn( string $name ) => $da ? ! empty( $_POST[ $name ] ) : (bool) academy_option( $name );
	$wert = fn( string $name ) => $da ? academy_feld( $name ) : (string) academy_option( $name );

	$html = $extra . '<div class="zwei"><section class="k pad st"><h2>Zugang und Grenzen</h2>'
		. academy_formular(
			'/verwaltung/einstellungen',
			academy_haken( 'gesperrt', 'Academy sperren: Nur angemeldete Menschen sehen sie. Impressum und Datenschutz bleiben offen.', $an( 'gesperrt' ) )
			. academy_haken( 'registrierung', 'Registrierung erlauben: Alle dürfen sich selbst ein Konto als Lernende anlegen.', $an( 'registrierung' ) )
			. academy_zeile_feld( 'ki_modell', 'KI-Modell', 'text', 'required autocomplete="off" spellcheck="false" maxlength="80"', $wert( 'ki_modell' ), 'Vorgabe: ' . academy_vorgaben()['ki_modell'] . '. Klick nach einer Änderung in der Übersicht auf „KI testen“.' )
			. academy_zeile_feld( 'limit_person', 'KI-Aufrufe pro Person und Tag', 'number', 'required min="0" max="1000"', $wert( 'limit_person' ), 'Ein ganzes Interview braucht bis zu ' . ( ACADEMY_MAXFRAGEN + 1 ) . ' Aufrufe.' )
			. academy_zeile_feld( 'limit_gesamt', 'KI-Aufrufe für alle pro Tag', 'number', 'required min="0" max="100000"', $wert( 'limit_gesamt' ), 'Schützt vor hohen Kosten.' ),
			'Speichern'
		)
		. '</section><section class="k pad st">'
		. academy_formular( '/verwaltung/zugangsdaten', academy_geheimes_felder( academy_config_laden(), 'zugangsdaten' === $aus ), 'Zugangsdaten speichern' )
		. '<p class="klein mut">Diese Angaben stehen nur in config.php auf dem Webspace, nicht in der Datenbank.</p></section></div>';
	academy_verwaltung_rahmen( 'Einstellungen', $html, '/verwaltung/einstellungen', '' === $aus ? 200 : 400 );
}

function academy_einstellungen_absenden(): void {
	try {
		// Alles oder nichts, sonst wäre bei einem Tippfehler nur die Hälfte gespeichert.
		academy_transaktion(
			function () {
				academy_option_setzen( 'gesperrt', ! empty( $_POST['gesperrt'] ) );
				academy_option_setzen( 'registrierung', ! empty( $_POST['registrierung'] ) );
				foreach ( array( 'ki_modell', 'limit_person', 'limit_gesamt' ) as $name ) {
					academy_option_setzen( $name, academy_feld( $name ) );
				}
			}
		);
	} catch ( AcademyFehler $f ) {
		academy_optionen( true );
		academy_meldung( $f->getMessage() . ' Es wurde nichts gespeichert.', 'fehler' );
		academy_einstellungen_seite( 'einstellungen' );
		return;
	}
	academy_meldung( 'Die Einstellungen sind gespeichert.' );
	academy_weiter( '/verwaltung/einstellungen' );
}

function academy_zugangsdaten_absenden(): void {
	$alt = academy_config_laden();
	try {
		$neu = array_replace( $alt, academy_geheimes_pruefen( $alt ) );
	} catch ( AcademyFehler $f ) {
		academy_meldung( $f->getMessage(), 'fehler' );
		academy_einstellungen_seite( 'zugangsdaten' );
		return;
	}
	if ( ! academy_config_schreiben( $neu ) ) {
		academy_meldung( 'config.php ließ sich nicht speichern. Es gilt weiter der alte Stand.', 'fehler' );
		academy_einstellungen_seite( 'zugangsdaten', academy_config_hilfe() );
		return;
	}
	if ( ( $alt['mail'] ?? array() ) !== $neu['mail'] ) {
		academy_merker_setzen( 'mail_test', null );
		academy_merker_setzen( 'mail_fehler', null );
	}
	if ( ( $alt['ki_schluessel'] ?? '' ) !== $neu['ki_schluessel'] ) {
		academy_option_setzen( 'ki_fehler', null );
	}
	academy_meldung( 'Die Zugangsdaten sind gespeichert. Prüfe sie in der Übersicht mit den Knöpfen zum Testen.' );
	academy_weiter( '/verwaltung/einstellungen' );
}

/** Anleitung für den Fall, dass der Ordner nicht beschreibbar ist. Zeigt nur Platzhalter, keine Geheimnisse. */
function academy_config_hilfe(): string {
	$muster = "'mail' => array(\n  'host' => 'smtp.world4you.com',\n  'port' => 587,\n  'user' => 'academy@beispiel.at',\n  'pass' => 'PASSWORT',\n  'von' => 'academy@beispiel.at',\n),\n'ki_schluessel' => 'SCHLÜSSEL',";
	return '<section class="k pad st"><h2>So trägst du die Daten von Hand ein</h2><p>Der Webserver darf in den Ordner der Academy nicht schreiben. Du hast zwei Möglichkeiten.</p>'
		. '<ol><li>Gib dem Ordner der Academy im FTP-Programm die Rechte 755 und versuch es noch einmal. Hilft das nicht, frag deinen Hoster.</li>'
		. '<li>Oder lade config.php herunter, heb eine Kopie auf, ändere die Einträge mit einem Texteditor und lade die Datei wieder hoch. So sehen sie aus:</li></ol><pre class="rollt">' . e( $muster ) . '</pre></section>';
}

// ---------- Rechtstexte ----------

/** Vorlagen mit Fragen in eckigen Klammern. Hier steht nie eine erfundene Angabe. */
function academy_rechtstext_vorlage( string $name ): string {
	if ( 'datenschutz' === $name ) {
		return academy_datenschutz_vorschlag();
	}
	return 'Medieninhaber und Herausgeber
[Name oder Firma, Rechtsform]

Anschrift
[Straße, Hausnummer, Postleitzahl, Ort, Land]

Kontakt
[Mailadresse und Telefonnummer]

Angaben zum Unternehmen
[Firmenbuchnummer, Firmenbuchgericht, UID-Nummer und Aufsichtsbehörde, soweit vorhanden. Sonst diesen Abschnitt löschen]

Grundlegende Richtung
[Zweck und inhaltliche Ausrichtung dieser Website]

Bildnachweise
[Wer hat Fotos und Grafiken gemacht und wer hat die Rechte daran]';
}

function academy_rechtstexte_seite(): void {
	$vorlage = $_GET['vorlage'] ?? '';
	$html    = '<p>Beide Texte sind öffentlich, auch wenn die Academy gesperrt ist. Eine Leerzeile beginnt einen neuen Absatz. Lass die Texte rechtlich prüfen.</p>';
	foreach ( array( 'impressum' => 'Impressum', 'datenschutz' => 'Datenschutz' ) as $name => $titel ) {
		$stand  = academy_rechtstext_stand( $name );
		$neu    = $vorlage === $name && 'leer' === $stand;
		$text   = $neu ? academy_rechtstext_vorlage( $name ) : (string) academy_option( $name );
		$html  .= '<section class="k pad st" id="' . $name . '"><h2>' . $titel . ' <span class="status ' . ( 'fertig' === $stand ? 'gut">Ausgefüllt' : 'offen">' . ( 'leer' === $stand ? 'Leer' : 'Mit Lücken' ) ) . '</span></h2>';
		if ( $neu ) {
			$html .= '<p><strong>Das ist eine Vorlage und noch nicht gespeichert.</strong> Ersetze jede eckige Klammer durch deine Angaben. Die Vorlage ist kein geprüfter Rechtstext.</p>';
		} elseif ( 'leer' === $stand ) {
			$html .= '<p><a class="b o" href="' . e( academy_url( "/verwaltung/rechtstexte?vorlage=$name#$name" ) ) . '">Vorlage einsetzen</a></p>';
		} elseif ( 'luecken' === $stand ) {
			$html .= '<p>Es stehen noch eckige Klammern im Text. Er zählt erst als fertig, wenn alle weg sind.</p>';
		}
		$html .= academy_formular( '/verwaltung/rechtstexte', '<input type="hidden" name="name" value="' . $name . '"><div class="feld"><label for="f-' . $name . '">Text</label><textarea id="f-' . $name . '" name="text" rows="18" maxlength="50000">' . "\n" . e( $text ) . '</textarea></div>', $titel . ' speichern' ) . '</section>';
	}
	academy_verwaltung_rahmen( 'Rechtstexte', $html, '/verwaltung/rechtstexte' );
}

function academy_rechtstexte_absenden(): void {
	$name = academy_feld( 'name' );
	if ( ! in_array( $name, array( 'impressum', 'datenschutz' ), true ) ) {
		academy_fehlerseite( 400 );
	}
	try {
		academy_option_setzen( $name, academy_feld( 'text' ) );
		$stand = academy_rechtstext_stand( $name );
		if ( 'luecken' === $stand ) {
			academy_meldung( 'Gespeichert, aber noch nicht fertig: Es stehen eckige Klammern im Text. Er ist so schon öffentlich zu sehen.', 'fehler' );
		} else {
			academy_meldung( 'fertig' === $stand ? 'Der Text ist gespeichert.' : 'Der Text ist jetzt leer.' );
		}
	} catch ( AcademyFehler $f ) {
		academy_meldung( $f->getMessage(), 'fehler' );
	}
	academy_weiter( "/verwaltung/rechtstexte" );
}

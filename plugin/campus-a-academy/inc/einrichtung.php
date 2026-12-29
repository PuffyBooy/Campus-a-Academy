<?php
/** Seiten anlegen und Checkliste für die Einrichtung. */

defined( 'ABSPATH' ) || exit;

const ACADEMY_LUECKE = '[Bitte ergänzen';

/** Seite mit einem bestimmten Slug, auch als Entwurf. */
function academy_seite_mit_slug( string $slug ): ?WP_Post {
	$seiten = get_posts(
		array(
			'post_type'   => 'page',
			'name'        => $slug,
			'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'numberposts' => 1,
		)
	);
	return $seiten[0] ?? null;
}

/** Ohne has_shortcode(), weil das erst nach dem Registrieren des Shortcodes greift. */
function academy_hat_shortcode( WP_Post $seite ): bool {
	return (bool) preg_match( '/\[academy[\s\]\/]/', $seite->post_content );
}

/** Seite mit der Academy, veröffentlichte zuerst. */
function academy_seite_finden(): ?WP_Post {
	$merk = (int) get_option( 'academy_seite_id' );
	$post = $merk ? get_post( $merk ) : null;
	if ( $post && 'publish' === $post->post_status && academy_hat_shortcode( $post ) ) {
		return $post;
	}
	foreach ( array( array( 'publish' ), array( 'draft', 'pending', 'private', 'future' ) ) as $status ) {
		$seiten = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => $status,
				'numberposts' => 20,
				's'           => '[academy',
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		foreach ( $seiten as $seite ) {
			if ( academy_hat_shortcode( $seite ) ) {
				return $seite;
			}
		}
	}
	return null;
}

/** Legt fehlende Seiten an. Bestehende Seiten bleiben unverändert, mehrfaches Aufrufen schadet nicht. */
function academy_seiten_anlegen(): void {
	$seite = academy_seite_finden();
	if ( ! $seite ) {
		$id    = wp_insert_post(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_title'     => 'Academy',
				'post_name'      => 'academy',
				'post_content'   => "<!-- wp:shortcode -->\n[academy]\n<!-- /wp:shortcode -->",
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			)
		);
		$seite = $id ? get_post( $id ) : null;
	}
	if ( $seite ) {
		update_option( 'academy_seite_id', $seite->ID );
		if ( 'publish' === $seite->post_status && 'posts' === get_option( 'show_on_front', 'posts' ) ) {
			update_option( 'page_on_front', $seite->ID );
			update_option( 'show_on_front', 'page' );
		}
	}

	foreach ( academy_rechtliche_seiten() as $slug => $vorlage ) {
		if ( academy_seite_mit_slug( $slug ) ) {
			continue;
		}
		$id = wp_insert_post(
			array(
				'post_type'      => 'page',
				'post_status'    => 'draft',
				'post_title'     => $vorlage['titel'],
				'post_name'      => $slug,
				'post_content'   => academy_vorlage_bloecke( $vorlage['teile'] ),
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			)
		);
		// WordPress legt selbst einen Entwurf an und verlinkt ihn. Nur eine veröffentlichte Seite hat Vorrang.
		if ( $id && 'datenschutz' === $slug && 'publish' !== get_post_status( (int) get_option( 'wp_page_for_privacy_policy' ) ?: -1 ) ) {
			update_option( 'wp_page_for_privacy_policy', $id );
		}
	}
}

/** Nur Fragen, keine erfundenen Angaben. Überschrift => Platzhalter. */
function academy_rechtliche_seiten(): array {
	return array(
		'impressum'   => array(
			'titel' => 'Impressum',
			'teile' => array(
				'Medieninhaber und Herausgeber' => 'Name oder Firma, Rechtsform',
				'Anschrift'                     => 'Straße, Hausnummer, Postleitzahl, Ort, Land',
				'Kontakt'                       => 'E-Mail-Adresse und Telefonnummer',
				'Unternehmensangaben'           => 'Firmenbuchnummer, Firmenbuchgericht, UID-Nummer und Aufsichtsbehörde, soweit vorhanden',
				'Grundlegende Richtung'         => 'Zweck und inhaltliche Ausrichtung dieser Website',
				'Bildnachweise'                 => 'Wer hat die Fotos und Grafiken gemacht und wer hat die Rechte daran',
			),
		),
		'datenschutz' => array(
			'titel' => 'Datenschutz',
			'teile' => array(
				'Verantwortlich'                  => 'Name, Anschrift und E-Mail-Adresse der verantwortlichen Stelle',
				'Welche Daten wir speichern'      => 'Prüfen und beschreiben, zum Beispiel Name, E-Mail-Adresse, Lernstand, eigene Texte und Interviews',
				'Wozu und auf welcher Grundlage'  => 'Zweck und Rechtsgrundlage je Datenart',
				'Einsatz von KI'                  => 'Welche Eingaben an welchen Anbieter gehen, in welches Land und unter welchem Vertrag',
				'Hosting und Mailversand'         => 'Name und Anschrift der Anbieter, Verträge zur Auftragsverarbeitung',
				'Cookies'                         => 'Welche Cookies gesetzt werden, zum Beispiel für die Anmeldung',
				'Wie lange wir Daten aufbewahren' => 'Fristen und Regeln für das Löschen',
				'Minderjährige'                   => 'Ab welchem Alter die Nutzung erlaubt ist und wann eine Zustimmung der Eltern oder der Schule nötig ist',
				'Deine Rechte'                    => 'Auskunft, Berichtigung, Löschung, Widerspruch, Beschwerde bei der zuständigen Behörde, Kontakt dafür',
			),
		),
	);
}

function academy_vorlage_bloecke( array $teile ): string {
	$html = "<!-- wp:paragraph -->\n<p>" . ACADEMY_LUECKE . ': Alle Klammern ausfüllen und den Text rechtlich prüfen lassen. Diesen Absatz danach löschen.]</p>' . "\n<!-- /wp:paragraph -->\n\n";
	foreach ( $teile as $titel => $frage ) {
		$html .= "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( $titel ) . "</h2>\n<!-- /wp:heading -->\n\n"
			. "<!-- wp:paragraph -->\n<p>" . ACADEMY_LUECKE . ': ' . esc_html( $frage ) . "]</p>\n<!-- /wp:paragraph -->\n\n";
	}
	return trim( $html );
}

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'academy', 'Einrichtung', 'Einrichtung', 'manage_options', 'academy-einrichtung', 'academy_einrichtung_seite' );
	},
	30
);

/** Stand einer rechtlichen Seite. Nur diese Slugs sind trotz Sperre offen, siehe inc/zugang.php. */
function academy_pruefe_rechtstext( string $slug, string $titel ): array {
	$post = academy_seite_mit_slug( $slug );
	$link = $post ? (string) get_edit_post_link( $post->ID, 'raw' ) : '';
	if ( ! $post ) {
		return array( $titel, false, 'Die Seite fehlt.', 'Klick unten auf „Fehlende Seiten anlegen“.', '' );
	}
	if ( str_contains( $post->post_content, ACADEMY_LUECKE ) ) {
		return array( $titel, false, 'publish' === $post->post_status ? 'Veröffentlicht, aber noch mit Lücken.' : 'Entwurf mit Lücken.', 'Fülle alle eckigen Klammern aus, lass den Text prüfen und veröffentliche die Seite.', $link );
	}
	return 'publish' === $post->post_status
		? array( $titel, true, 'Veröffentlicht.', '', $link )
		: array( $titel, false, 'Noch nicht veröffentlicht.', 'Öffne die Seite und veröffentliche sie.', $link );
}

/**
 * Alle Punkte der Checkliste.
 *
 * @return array<int,array{0:string,1:?bool,2:string,3:string,4:string}> Titel, erledigt (null = Hinweis), Stand, nächster Schritt, Link.
 */
function academy_einrichtung_punkte(): array {
	$punkte = array();

	$https    = wp_is_using_https();
	$punkte[] = array( 'HTTPS', $https, $https ? 'Beide Adressen der Website beginnen mit https.' : 'Die Website läuft ohne https.', $https ? '' : 'Aktiviere beim Hoster ein SSL-Zertifikat und stell danach unter Einstellungen, Allgemein beide Adressen auf https um.', admin_url( 'options-general.php' ) );

	$schoen   = '' !== (string) get_option( 'permalink_structure' );
	$punkte[] = array( 'Permalinks', $schoen, $schoen ? 'Lesbare Adressen sind eingeschaltet.' : 'WordPress nutzt noch Adressen mit Fragezeichen.', $schoen ? '' : 'Wähle unter Einstellungen, Permalinks den Beitragsnamen und speichere.', admin_url( 'options-permalink.php' ) );

	$theme    = 'campus-a-academy' === get_template();
	$punkte[] = array( 'Theme', $theme, $theme ? 'Das Academy-Theme ist aktiv.' : 'Aktiv ist „' . wp_get_theme()->get( 'Name' ) . '“.', $theme ? '' : 'Lade das Academy-Theme unter Design, Themes hoch und aktiviere es.', admin_url( 'themes.php' ) );

	$seite = academy_seite_finden();
	if ( ! $seite ) {
		$punkte[] = array( 'Seite mit der Academy', false, 'Es gibt noch keine.', 'Klick unten auf „Fehlende Seiten anlegen“.', '' );
	} elseif ( 'publish' !== $seite->post_status ) {
		$punkte[] = array( 'Seite mit der Academy', false, 'Die Seite ist noch nicht veröffentlicht.', 'Öffne die Seite und veröffentliche sie.', (string) get_edit_post_link( $seite->ID, 'raw' ) );
	} else {
		$start    = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $seite->ID;
		$punkte[] = array( 'Seite mit der Academy', true, $start ? 'Sie ist veröffentlicht und die Startseite.' : 'Sie ist veröffentlicht, aber nicht die Startseite. Das kannst du unter Einstellungen, Lesen ändern.', '', (string) get_permalink( $seite ) );
	}

	$punkte[] = academy_pruefe_mail();

	$ki       = defined( 'ACADEMY_KI_SCHLUESSEL' ) && '' !== trim( (string) ACADEMY_KI_SCHLUESSEL );
	$modell   = $ki && function_exists( 'academy_option' ) ? ' Modell: ' . academy_option( 'ki_modell' ) . '.' : '';
	$punkte[] = array( 'KI-Schlüssel', $ki, $ki ? 'Ein Schlüssel ist eingetragen. Ob er gültig ist, zeigt „KI testen“ in den Einstellungen.' . $modell : 'Kein Schlüssel eingetragen. Interviews laufen mit festen Antworten, die Rückmeldung zu Texten ist aus.', $ki ? '' : 'Trag ACADEMY_KI_SCHLUESSEL in wp-config.php ein.', '' );

	if ( function_exists( 'academy_option' ) ) {
		$zu       = (bool) academy_option( 'gesperrt' );
		$punkte[] = array( 'Zugang', null, $zu ? 'Gesperrt. Nur angemeldete Menschen sehen die Seite.' : 'Offen. Alle können die Seite sehen. In den Einstellungen der Academy kannst du sie sperren.', '', admin_url( 'admin.php?page=academy' ) );
	}

	$punkte[] = academy_pruefe_rechtstext( 'impressum', 'Impressum' );
	$punkte[] = academy_pruefe_rechtstext( 'datenschutz', 'Datenschutz' );

	$wp       = get_bloginfo( 'version' );
	$neu      = get_site_transient( 'update_core' );
	$update   = 'upgrade' === ( $neu->updates[0]->response ?? '' );
	$wp_ok    = is_wp_version_compatible( '6.6' ) && ! $update;
	$punkte[] = array( 'WordPress', $wp_ok, 'Version ' . $wp . ( $update ? ', es gibt eine neuere.' : '.' ), $wp_ok ? '' : 'Mach zuerst eine Sicherung und aktualisiere dann WordPress.', admin_url( 'update-core.php' ) );

	$php_ok   = is_php_version_compatible( '8.1' );
	$punkte[] = array( 'PHP', $php_ok, 'Version ' . PHP_VERSION . '.', $php_ok ? '' : 'Stell beim Hoster mindestens PHP 8.1 ein, besser die empfohlene Version.', '' );

	return $punkte;
}

function academy_pruefe_mail(): array {
	$fehler = academy_mail_letzter_fehler();
	$test   = (int) get_option( 'academy_mail_test' );
	if ( ! academy_mail_smtp_aktiv() ) {
		return array( 'Mailversand', false, 'Kein Postfach eingetragen.', 'Trag die Werte ACADEMY_SMTP_HOST, ACADEMY_SMTP_PORT, ACADEMY_SMTP_USER, ACADEMY_SMTP_PASS und ACADEMY_MAIL_VON in wp-config.php ein.', '' );
	}
	if ( ! is_email( academy_mail_konstante( 'ACADEMY_MAIL_VON' ) ) ) {
		return array( 'Mailversand', false, 'Die Absenderadresse fehlt oder ist ungültig.', 'Trag in ACADEMY_MAIL_VON die Adresse deines Postfachs ein.', '' );
	}
	if ( $fehler ) {
		return array( 'Mailversand', false, 'Letzter Fehler am ' . wp_date( 'j. n. Y, H:i', $fehler['zeit'] ) . ': ' . $fehler['meldung'], academy_mail_fehler_text(), '' );
	}
	if ( ! $test ) {
		return array( 'Mailversand', false, 'Die Daten sind eingetragen, aber noch nicht getestet.', 'Klick unten auf „Testmail an mich senden“ und schau in dein Postfach.', '' );
	}
	return array( 'Mailversand', true, 'Der Mailserver hat am ' . wp_date( 'j. n. Y, H:i', $test ) . ' eine Testmail angenommen.', '', '' );
}

function academy_einrichtung_zurueck( string $art, string $text ): void {
	set_transient( 'academy_einrichtung_' . get_current_user_id(), array( $art, $text ), 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=academy-einrichtung' ) );
	exit;
}

function academy_einrichtung_pruefen( string $aktion ): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Das darfst du nicht.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( $aktion );
}

add_action(
	'admin_post_academy_seiten',
	function () {
		academy_einrichtung_pruefen( 'academy_seiten' );
		academy_seiten_anlegen();
		academy_einrichtung_zurueck( 'success', 'Alle Seiten sind da. Bestehende Seiten wurden nicht verändert.' );
	}
);

add_action(
	'admin_post_academy_testmail',
	function () {
		academy_einrichtung_pruefen( 'academy_testmail' );
		$an = wp_get_current_user()->user_email;
		$ok = academy_mail(
			$an,
			'Testmail von ' . academy_mail_seitenname(),
			'Der Mailversand funktioniert',
			array(
				'Diese Mail wurde über die Einrichtungsseite verschickt.',
				'Kommt sie im Spam an, prüfe beim Hoster die Einträge SPF und DKIM für deine Domain.',
			),
			'Zur Einrichtung',
			admin_url( 'admin.php?page=academy-einrichtung' )
		);
		if ( ! $ok ) {
			delete_option( 'academy_mail_test' );
			academy_einrichtung_zurueck( 'error', 'Die Testmail konnte nicht gesendet werden. ' . academy_mail_fehler_text() );
		}
		update_option( 'academy_mail_test', time(), false );
		academy_einrichtung_zurueck( 'success', 'Die Testmail ist unterwegs an ' . $an . '. Schau auch im Spam nach.' );
	}
);

function academy_einrichtung_knopf( string $aktion, string $text ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 8px 0">';
	echo '<input type="hidden" name="action" value="' . esc_attr( $aktion ) . '">';
	wp_nonce_field( $aktion );
	echo '<button class="button button-secondary">' . esc_html( $text ) . '</button></form>';
}

function academy_einrichtung_seite(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$schluessel = 'academy_einrichtung_' . get_current_user_id();
	$meldung    = get_transient( $schluessel );
	delete_transient( $schluessel );

	$punkte = academy_einrichtung_punkte();
	$offen  = count( array_filter( $punkte, fn( $p ) => false === $p[1] ) );

	echo '<div class="wrap"><h1>Einrichtung</h1>';
	if ( is_array( $meldung ) ) {
		echo '<div class="notice notice-' . esc_attr( $meldung[0] ) . '"><p>' . esc_html( $meldung[1] ) . '</p></div>';
	}
	echo '<p>' . esc_html( $offen ? ( 1 === $offen ? 'Ein Punkt ist noch offen.' : $offen . ' Punkte sind noch offen.' ) : 'Alles ist erledigt.' ) . '</p>';

	echo '<table class="widefat striped"><thead><tr><th scope="col">Punkt</th><th scope="col">Stand</th><th scope="col">Was du tun musst</th></tr></thead><tbody>';
	foreach ( $punkte as list( $titel, $ok, $stand, $schritt, $link ) ) {
		$wort  = null === $ok ? 'Hinweis' : ( $ok ? 'Erledigt' : 'Offen' );
		$farbe = null === $ok ? '#50575e' : ( $ok ? '#00701a' : '#b32d2e' );
		echo '<tr><th scope="row">' . esc_html( $titel ) . '</th>';
		echo '<td><strong style="color:' . esc_attr( $farbe ) . '">' . esc_html( $wort ) . '</strong><br>' . esc_html( $stand ) . '</td>';
		echo '<td>' . esc_html( $schritt );
		if ( '' !== $link ) {
			echo ( '' !== $schritt ? '<br>' : '' ) . '<a href="' . esc_url( $link ) . '">Öffnen<span class="screen-reader-text">: ' . esc_html( $titel ) . '</span></a>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table><p></p>';

	academy_einrichtung_knopf( 'academy_testmail', 'Testmail an mich senden' );
	academy_einrichtung_knopf( 'academy_seiten', 'Fehlende Seiten anlegen' );
	echo '</div>';
}

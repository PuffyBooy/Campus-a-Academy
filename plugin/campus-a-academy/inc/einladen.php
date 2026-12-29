<?php
/** Menschen einladen: Konto anlegen und Link zum Passwort schicken. */

defined( 'ABSPATH' ) || exit;

const ACADEMY_EINLADUNG_TAGE = 7;
const ACADEMY_EINLADUNG_MAX  = 50;

/** Nur diese Rollen können über die Einladung vergeben werden. */
function academy_einladung_rollen(): array {
	return array(
		'academy_lernende'  => 'Lernende',
		'academy_redaktion' => 'Redaktion',
	);
}

function academy_einladen_recht(): string {
	return current_user_can( 'create_users' ) ? 'create_users' : 'manage_options';
}

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'academy', 'Menschen einladen', 'Einladen', academy_einladen_recht(), 'academy-einladen', 'academy_einladen_seite' );
	},
	20
);

/** Freier Benutzername aus dem Namen, zum Beispiel lena-muster-2. */
function academy_einladung_benutzername( string $name ): string {
	$basis = sanitize_title( sanitize_user( remove_accents( $name, 'de_DE' ), true ) );
	$basis = trim( substr( $basis, 0, 50 ), '-' );
	$basis = '' !== $basis ? $basis : 'person';
	$login = $basis;
	for ( $i = 2; username_exists( $login ); $i++ ) {
		$login = $basis . '-' . $i;
	}
	return $login;
}

/**
 * Link zum Festlegen des Passworts.
 *
 * WordPress prüft den gespeicherten Zeitpunkt gegen eine Frist, die für alle Links gilt (sonst 1 Tag).
 * Deshalb verschieben wir nur den Zeitpunkt dieses einen Schlüssels. Andere Links behalten ihre Frist.
 *
 * @return array{url:string,bis:int}|WP_Error
 */
function academy_einladung_link( WP_User $user ) {
	$key = get_password_reset_key( $user );
	if ( is_wp_error( $key ) ) {
		return $key;
	}

	$frist  = (int) apply_filters( 'password_reset_expiration', DAY_IN_SECONDS );
	$mehr   = max( 0, ACADEMY_EINLADUNG_TAGE * DAY_IN_SECONDS - $frist );
	$bis    = time() + $frist;
	$teile  = explode( ':', (string) get_userdata( $user->ID )->user_activation_key, 2 );
	if ( $mehr > 0 && 2 === count( $teile ) && ctype_digit( $teile[0] ) ) {
		$ok = wp_update_user(
			array(
				'ID'                  => $user->ID,
				'user_activation_key' => ( (int) $teile[0] + $mehr ) . ':' . $teile[1],
			)
		);
		if ( ! is_wp_error( $ok ) ) {
			$bis += $mehr;
		}
	}

	return array(
		'url' => network_site_url( 'wp-login.php?login=' . rawurlencode( $user->user_login ) . "&key=$key&action=rp", 'login' ),
		'bis' => $bis,
	);
}

/** Schickt die Einladung und hält fest, ob das geklappt hat. */
function academy_einladung_senden( WP_User $user ): bool {
	update_user_meta( $user->ID, 'academy_einladung_mail', 'offen' );
	$link = academy_einladung_link( $user );
	if ( is_wp_error( $link ) ) {
		update_user_meta( $user->ID, 'academy_einladung_mail', 'fehler' );
		return false;
	}

	$seite = academy_mail_seitenname();
	$ok    = academy_mail(
		$user->user_email,
		'Deine Einladung zu ' . $seite,
		'Willkommen bei ' . $seite,
		array(
			'Hallo ' . $user->display_name . ',',
			'du bist eingeladen. Hier lernst du journalistisches Arbeiten mit Kursen, Fällen und Übungsinterviews.',
			'Leg zuerst dein Passwort fest. Danach meldest du dich mit deiner E-Mail-Adresse oder mit deinem Benutzernamen an.',
			'Dein Benutzername: ' . $user->user_login,
			sprintf( 'Der Link gilt bis %s. Danach kannst du auf der Anmeldeseite unter „Passwort vergessen“ einen neuen anfordern.', wp_date( 'j.n.Y, H:i', $link['bis'] ) . ' Uhr' ),
			'Kennst du die Seite nicht? Dann ignoriere diese Mail.',
		),
		'Passwort festlegen',
		$link['url']
	);
	update_user_meta( $user->ID, 'academy_einladung_mail', $ok ? 'ok' : 'fehler' );
	update_user_meta( $user->ID, 'academy_einladung_zeit', time() );
	return $ok;
}

/**
 * Legt ein Konto an und schickt die Einladung.
 *
 * @param bool $senden Bei false wird nur das Konto angelegt.
 * @return array{konto:bool,mail:bool,text:string}
 */
function academy_einladen_person( string $name, string $email, string $rolle, bool $senden = true ): array {
	$name   = mb_substr( trim( sanitize_text_field( $name ) ), 0, 80 );
	$email  = trim( $email );
	$fehler = fn( string $text ) => array(
		'konto' => false,
		'mail'  => false,
		'text'  => $text,
	);

	if ( '' === $name ) {
		return $fehler( 'Der Name fehlt.' );
	}
	if ( ! is_email( $email ) || strlen( $email ) > 100 ) {
		return $fehler( 'Die E-Mail-Adresse ist nicht gültig.' );
	}
	if ( ! isset( academy_einladung_rollen()[ $rolle ] ) || ! get_role( $rolle ) ) {
		return $fehler( 'Diese Rolle gibt es nicht.' );
	}
	if ( email_exists( $email ) ) {
		return $fehler( 'Unter dieser Adresse gibt es schon ein Konto.' );
	}

	$id = wp_insert_user(
		wp_slash(
			array(
				'user_login'   => academy_einladung_benutzername( $name ),
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'display_name' => $name,
				'nickname'     => $name,
				'role'         => $rolle,
			)
		)
	);
	if ( is_wp_error( $id ) ) {
		return $fehler( 'Das Konto konnte nicht angelegt werden. ' . wp_strip_all_tags( $id->get_error_message() ) );
	}
	update_user_meta( $id, 'academy_eingeladen', time() );

	if ( ! $senden ) {
		update_user_meta( $id, 'academy_einladung_mail', 'offen' );
		return array(
			'konto' => true,
			'mail'  => false,
			'text'  => 'Das Konto ist angelegt. Die Mail wurde nicht versucht, weil der Mailserver gerade nicht funktioniert. Sende die Einladung später unten erneut.',
		);
	}

	$ok = academy_einladung_senden( get_userdata( $id ) );
	return array(
		'konto' => true,
		'mail'  => $ok,
		'text'  => $ok
			? 'Das Konto ist angelegt und die Einladung ist verschickt.'
			: 'Das Konto ist angelegt, aber die Mail konnte nicht gesendet werden. ' . academy_mail_fehler_text() . ' Sende die Einladung danach unten erneut.',
	);
}

/** Zerlegt eine Zeile „Name, E-Mail“. Getrennt wird am letzten Komma, Strichpunkt oder Tabulator. */
function academy_einladung_zeile( string $zeile ): ?array {
	return preg_match( '/^(.+)[,;\t]\s*([^,;\t]+)$/u', trim( $zeile ), $t ) ? array( trim( $t[1], " \t,;\"" ), trim( $t[2], " \t\"<>" ) ) : null;
}

/**
 * Lädt mehrere Menschen ein, eine Zeile pro Person.
 *
 * @return array{ergebnisse:array,rest:string,zuviel:int}
 */
function academy_einladen_viele( string $text, string $rolle ): array {
	$zeilen     = array_values( array_filter( array_map( 'trim', preg_split( '/\R/u', $text ) ?: array() ), 'strlen' ) );
	$rest       = array_slice( $zeilen, ACADEMY_EINLADUNG_MAX );
	$offen      = array();
	$ergebnisse = array();
	$senden     = true;

	academy_mail_verbindung_halten( true );
	foreach ( array_slice( $zeilen, 0, ACADEMY_EINLADUNG_MAX ) as $zeile ) {
		$teile = academy_einladung_zeile( $zeile );
		$e     = $teile
			? academy_einladen_person( $teile[0], $teile[1], $rolle, $senden )
			: array(
				'konto' => false,
				'mail'  => false,
				'text'  => 'Die Zeile hat nicht die Form „Name, E-Mail“.',
			);

		$ergebnisse[] = $e + array( 'zeile' => $zeile );
		if ( ! $e['konto'] ) {
			$offen[] = $zeile;
		} elseif ( $senden && ! $e['mail'] ) {
			// Ist der Server nicht erreichbar, würde jede weitere Mail bis zum Zeitlimit warten.
			$senden = ! in_array( academy_mail_letzter_fehler()['art'] ?? '', array( 'verbindung', 'anmeldung' ), true );
		}
	}
	academy_mail_verbindung_halten( false );

	return array(
		'ergebnisse' => $ergebnisse,
		'rest'       => implode( "\n", array_merge( $offen, $rest ) ),
		'zuviel'     => count( $rest ),
	);
}

/** Darf für dieses Konto noch eine Einladung verschickt werden? */
function academy_einladung_offen( WP_User $user ): bool {
	return get_user_meta( $user->ID, 'academy_eingeladen', true )
		&& ! get_user_meta( $user->ID, 'academy_einladung_angenommen', true )
		&& $user->roles
		&& ! array_diff( $user->roles, array_keys( academy_einladung_rollen() ) );
}

add_action(
	'after_password_reset',
	function ( $user ) {
		if ( get_user_meta( $user->ID, 'academy_eingeladen', true ) ) {
			update_user_meta( $user->ID, 'academy_einladung_angenommen', time() );
		}
	}
);

function academy_einladen_zurueck( array $daten ): void {
	set_transient( 'academy_einladen_' . get_current_user_id(), $daten, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=academy-einladen' ) );
	exit;
}

add_action(
	'admin_post_academy_einladen',
	function () {
		if ( ! current_user_can( academy_einladen_recht() ) ) {
			wp_die( 'Du darfst niemanden einladen.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'academy_einladen' );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore -- Manche Hoster sperren die Funktion.
		}

		$feld  = fn( $name ) => is_string( $_POST[ $name ] ?? null ) ? wp_unslash( $_POST[ $name ] ) : ''; // phpcs:ignore -- Prüfung folgt je Feld.
		$rolle = sanitize_key( $feld( 'rolle' ) );
		$name  = sanitize_text_field( $feld( 'name' ) );
		$email = sanitize_text_field( $feld( 'email' ) );
		$liste = sanitize_textarea_field( $feld( 'liste' ) );
		$daten = array(
			'ergebnisse' => array(),
			'rest'       => '',
			'zuviel'     => 0,
			'rolle'      => $rolle,
		);

		if ( '' !== $liste ) {
			$daten = academy_einladen_viele( $liste, $rolle ) + $daten;
		}
		if ( '' !== $name || '' !== $email ) {
			$e = academy_einladen_person( $name, $email, $rolle );
			array_unshift( $daten['ergebnisse'], $e + array( 'zeile' => "$name, $email" ) );
			if ( ! $e['konto'] ) {
				$daten += array(
					'name'  => $name,
					'email' => $email,
				);
			}
		}
		if ( ! $daten['ergebnisse'] ) {
			$daten['hinweis'] = 'Trag einen Namen und eine E-Mail-Adresse ein.';
		}
		academy_einladen_zurueck( $daten );
	}
);

add_action(
	'admin_post_academy_einladung_erneut',
	function () {
		if ( ! current_user_can( academy_einladen_recht() ) ) {
			wp_die( 'Du darfst niemanden einladen.', '', array( 'response' => 403 ) );
		}
		$id = absint( $_POST['konto'] ?? 0 );
		check_admin_referer( 'academy_einladung_erneut_' . $id );
		$user = get_userdata( $id );
		if ( ! $user || ! academy_einladung_offen( $user ) ) {
			academy_einladen_zurueck( array( 'hinweis' => 'Für dieses Konto ist keine Einladung mehr offen.' ) );
		}
		$ok = academy_einladung_senden( $user );
		academy_einladen_zurueck(
			array(
				'ergebnisse' => array(
					array(
						'zeile' => $user->display_name . ', ' . $user->user_email,
						'konto' => true,
						'mail'  => $ok,
						'text'  => $ok
							? 'Die Einladung ist noch einmal verschickt. Der frühere Link gilt nicht mehr.'
							: 'Die Mail konnte nicht gesendet werden. ' . academy_mail_fehler_text() . ' Das Konto bleibt bestehen.',
					),
				),
			)
		);
	}
);

function academy_einladen_seite(): void {
	if ( ! current_user_can( academy_einladen_recht() ) ) {
		return;
	}
	$schluessel = 'academy_einladen_' . get_current_user_id();
	$daten      = get_transient( $schluessel );
	$daten      = is_array( $daten ) ? $daten : array();
	delete_transient( $schluessel );
	$rolle = $daten['rolle'] ?? 'academy_lernende';

	echo '<div class="wrap"><h1>Menschen einladen</h1>';

	if ( ! empty( $daten['hinweis'] ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html( $daten['hinweis'] ) . '</p></div>';
	}
	if ( ! empty( $daten['ergebnisse'] ) ) {
		$alle = ! array_filter( $daten['ergebnisse'], fn( $e ) => ! $e['mail'] );
		echo '<div class="notice notice-' . ( $alle ? 'success' : 'warning' ) . '"><ul>';
		foreach ( $daten['ergebnisse'] as $e ) {
			echo '<li><strong>' . esc_html( $e['zeile'] ) . '</strong><br>' . esc_html( $e['text'] ) . '</li>';
		}
		echo '</ul></div>';
	}
	if ( ! empty( $daten['zuviel'] ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( 'Pro Durchgang gehen %d Zeilen. Die übrigen %d stehen noch im Feld. Klick noch einmal auf Einladen.', ACADEMY_EINLADUNG_MAX, $daten['zuviel'] ) ) . '</p></div>';
	}
	if ( ! academy_mail_smtp_aktiv() ) {
		echo '<div class="notice notice-info"><p>Für den Mailversand ist noch kein Postfach eingetragen. Mails können dann im Spam landen oder gar nicht ankommen.</p></div>';
	}

	echo '<p>Jede Person bekommt ein Konto und eine Mail mit einem Link. Damit legt sie ihr Passwort selbst fest. Der Link gilt ' . (int) ACADEMY_EINLADUNG_TAGE . ' Tage.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="academy_einladen">';
	wp_nonce_field( 'academy_einladen' );
	echo '<table class="form-table" role="presentation">';
	echo '<tr><th scope="row"><label for="academy-name">Name</label></th><td><input type="text" class="regular-text" id="academy-name" name="name" maxlength="80" value="' . esc_attr( $daten['name'] ?? '' ) . '"></td></tr>';
	echo '<tr><th scope="row"><label for="academy-email">E-Mail</label></th><td><input class="regular-text" type="email" id="academy-email" name="email" maxlength="100" value="' . esc_attr( $daten['email'] ?? '' ) . '"></td></tr>';
	echo '<tr><th scope="row"><label for="academy-rolle">Rolle</label></th><td><select id="academy-rolle" name="rolle">';
	foreach ( academy_einladung_rollen() as $id => $titel ) {
		echo '<option value="' . esc_attr( $id ) . '"' . selected( $rolle, $id, false ) . '>' . esc_html( $titel ) . '</option>';
	}
	echo '</select><p class="description">Lernende nutzen die Academy. Die Redaktion darf sie auch verwalten. Die Rolle gilt für alle in diesem Durchgang.</p></td></tr>';
	echo '<tr><th scope="row"><label for="academy-liste">Mehrere auf einmal</label></th><td><textarea class="large-text" rows="6" id="academy-liste" name="liste" aria-describedby="academy-liste-hilfe" placeholder="Vorname Nachname, name@beispiel.at">' . esc_textarea( $daten['rest'] ?? '' ) . '</textarea>';
	echo '<p class="description" id="academy-liste-hilfe">Optional. Eine Person pro Zeile, zuerst der Name, dann ein Komma, dann die E-Mail-Adresse. Höchstens ' . (int) ACADEMY_EINLADUNG_MAX . ' Zeilen.</p></td></tr>';
	echo '</table>';
	submit_button( 'Einladen' );
	echo '</form>';

	academy_einladungen_liste();
	echo '</div>';
}

function academy_einladungen_liste(): void {
	$seite   = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore -- Nur Anzeige.
	$abfrage = new WP_User_Query(
		array(
			'meta_key' => 'academy_eingeladen', // phpcs:ignore
			'orderby'  => 'registered',
			'order'    => 'DESC',
			'number'   => 50,
			'paged'    => $seite,
		)
	);
	echo '<h2>Eingeladen</h2>';
	if ( ! $abfrage->get_results() ) {
		echo '<p>Noch niemand.</p>';
		return;
	}

	$mail  = array(
		'ok'     => 'verschickt',
		'fehler' => 'nicht gesendet',
		'offen'  => 'noch nicht gesendet',
	);
	$namen = academy_einladung_rollen();
	echo '<table class="widefat striped"><thead><tr><th scope="col">Name</th><th scope="col">E-Mail</th><th scope="col">Rolle</th><th scope="col">Einladung</th><th scope="col">Passwort</th><th scope="col">Aktion</th></tr></thead><tbody>';
	foreach ( $abfrage->get_results() as $user ) {
		$zeit       = (int) get_user_meta( $user->ID, 'academy_einladung_zeit', true );
		$status     = $mail[ get_user_meta( $user->ID, 'academy_einladung_mail', true ) ] ?? $mail['offen'];
		$angenommen = get_user_meta( $user->ID, 'academy_einladung_angenommen', true );
		$rollen     = array_map( fn( $r ) => $namen[ $r ] ?? $r, $user->roles );

		echo '<tr><td>' . esc_html( $user->display_name ) . '</td><td>' . esc_html( $user->user_email ) . '</td><td>' . esc_html( implode( ', ', $rollen ) ) . '</td>';
		echo '<td>' . esc_html( $status . ( $zeit ? ', ' . wp_date( 'j. n. Y, H:i', $zeit ) : '' ) ) . '</td>';
		echo '<td>' . ( $angenommen ? 'festgelegt' : 'noch offen' ) . '</td><td>';
		if ( academy_einladung_offen( $user ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="academy_einladung_erneut"><input type="hidden" name="konto" value="' . (int) $user->ID . '">';
			wp_nonce_field( 'academy_einladung_erneut_' . $user->ID, '_wpnonce', true );
			echo '<button class="button button-small" aria-label="' . esc_attr( 'Einladung erneut senden an ' . $user->display_name ) . '">Einladung erneut senden</button></form>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';

	$links = paginate_links(
		array(
			'base'    => add_query_arg( 'paged', '%#%', admin_url( 'admin.php?page=academy-einladen' ) ),
			'format'  => '',
			'current' => $seite,
			'total'   => (int) ceil( $abfrage->get_total() / 50 ),
		)
	);
	if ( $links ) {
		echo '<p>' . wp_kses_post( $links ) . '</p>';
	}
}

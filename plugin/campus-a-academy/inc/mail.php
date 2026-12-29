<?php
/** SMTP-Versand und gestaltete Mails. */

defined( 'ABSPATH' ) || exit;

const ACADEMY_MAIL_FEHLER = 'academy_mail_fehler';

/** Liest eine Konstante aus wp-config.php, leer wenn sie fehlt. */
function academy_mail_konstante( string $name ): string {
	return defined( $name ) ? trim( (string) constant( $name ) ) : '';
}

/** Absenderadresse, leer wenn keine gültige hinterlegt ist. */
function academy_mail_von(): string {
	foreach ( array( 'ACADEMY_MAIL_VON', 'ACADEMY_SMTP_USER' ) as $name ) {
		$adresse = academy_mail_konstante( $name );
		if ( is_email( $adresse ) ) {
			return $adresse;
		}
	}
	return '';
}

function academy_mail_smtp_aktiv(): bool {
	return '' !== academy_mail_konstante( 'ACADEMY_SMTP_HOST' );
}

/** Name der Website als reiner Text ohne Zeilenumbrüche. */
function academy_mail_seitenname(): string {
	$name = academy_mail_zeile( wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) );
	return '' !== $name ? $name : 'campus a academy';
}

/** Macht aus einem Text eine einzelne Zeile, damit niemand Kopfzeilen einschleusen kann. */
function academy_mail_zeile( string $text ): string {
	return trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $text ) );
}

add_filter( 'wp_mail_from', fn( $von ) => academy_mail_von() ?: $von );

// Nur den Standardnamen ersetzen, damit andere Plugins ihren eigenen setzen können.
add_filter( 'wp_mail_from_name', fn( $name ) => 'WordPress' === $name ? academy_mail_seitenname() : $name );

add_action( 'phpmailer_init', 'academy_mail_versand' );
function academy_mail_versand( $mail ): void {
	$von = academy_mail_von();
	if ( '' !== $von ) {
		$mail->Sender = $von;
	}

	$text = academy_mail_textfassung( $mail->Body );
	if ( '' !== $text ) {
		$mail->AltBody = $text;
	}

	if ( ! academy_mail_smtp_aktiv() ) {
		return;
	}

	$port      = (int) academy_mail_konstante( 'ACADEMY_SMTP_PORT' ) ?: 587;
	$benutzer  = academy_mail_konstante( 'ACADEMY_SMTP_USER' );
	$mail->isSMTP();
	$mail->Host       = academy_mail_konstante( 'ACADEMY_SMTP_HOST' );
	$mail->Port       = $port;
	$mail->SMTPSecure = 465 === $port ? 'ssl' : 'tls';
	$mail->SMTPAuth   = '' !== $benutzer;
	$mail->Username   = $benutzer;
	// Das Passwort nicht kürzen, Leerzeichen am Rand können dazugehören.
	$mail->Password      = defined( 'ACADEMY_SMTP_PASS' ) ? (string) ACADEMY_SMTP_PASS : '';
	$mail->SMTPDebug     = 0;
	$mail->Timeout       = 15;
	$mail->SMTPKeepAlive = academy_mail_verbindung_halten();
}

/** Hält die Verbindung bei mehreren Mails hintereinander offen. Am Ende mit false aufrufen. */
function academy_mail_verbindung_halten( ?bool $neu = null ): bool {
	static $halten = false;
	if ( null !== $neu ) {
		$halten = $neu;
		global $phpmailer;
		if ( ! $neu && $phpmailer instanceof PHPMailer\PHPMailer\PHPMailer ) {
			$phpmailer->smtpClose();
		}
	}
	return $halten;
}

/** Merkt sich zu einer HTML-Mail die Textfassung oder liefert sie. So bleiben fremde Mails unberührt. */
function academy_mail_textfassung( string $html, ?string $text = null ): string {
	static $texte = array();
	$schluessel   = md5( $html );
	if ( null !== $text ) {
		$texte[ $schluessel ] = $text;
	}
	return $texte[ $schluessel ] ?? '';
}

/**
 * Baut eine gestaltete Mail und merkt sich die Textfassung.
 *
 * @param string   $ueberschrift Reiner Text.
 * @param string[] $absaetze     Reiner Text, wird beim Ausgeben maskiert.
 */
function academy_mail_html( string $ueberschrift, array $absaetze, string $knopf_text = '', string $knopf_url = '' ): string {
	$seite    = academy_mail_seitenname();
	$adresse  = home_url( '/' );
	$url_roh  = esc_url_raw( $knopf_url, array( 'http', 'https' ) );
	$url      = esc_url( $url_roh );
	$absaetze = array_filter( array_map( fn( $a ) => trim( (string) $a ), $absaetze ), 'strlen' );
	$fuss     = sprintf( 'Diese Mail wurde automatisch von %s verschickt.', $seite );
	$serif    = "font-family:Georgia,'Times New Roman',serif;";
	$sans     = 'font-family:Arial,Helvetica,sans-serif;';

	$inhalt = '';
	foreach ( $absaetze as $a ) {
		$inhalt .= '<p style="margin:0 0 16px;' . $sans . 'font-size:16px;line-height:1.55;color:#2B211A;">' . nl2br( esc_html( $a ) ) . '</p>';
	}
	if ( '' !== $url && '' !== $knopf_text ) {
		$inhalt .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0;"><tr>'
			. '<td bgcolor="#9A5524" style="background:#9A5524;border-radius:6px;">'
			. '<a href="' . $url . '" style="display:inline-block;padding:14px 24px;' . $sans . 'font-size:16px;line-height:1.25;font-weight:bold;color:#FFFFFF;text-decoration:none;">' . esc_html( $knopf_text ) . '</a>'
			. '</td></tr></table>'
			. '<p style="margin:0;' . $sans . 'font-size:13px;line-height:1.5;color:#5C4A3D;">Falls der Knopf nicht funktioniert, öffne diese Adresse im Browser:<br>'
			. '<a href="' . $url . '" style="color:#743E18;word-break:break-all;overflow-wrap:anywhere;">' . esc_html( $url_roh ) . '</a></p>';
	}

	$html = '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8">'
		. '<meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light">'
		. '<title>' . esc_html( $ueberschrift ) . '</title></head>'
		. '<body style="margin:0;padding:0;background:#F9F6F0;">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F9F6F0" style="background:#F9F6F0;"><tr><td align="center" style="padding:24px 12px;">'
		. '<!--[if mso]><table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;">'
		. '<tr><td align="left" style="padding:0 4px 16px;' . $serif . 'font-size:24px;line-height:1.2;color:#2B211A;">campus a <span style="color:#9A5524;">academy</span></td></tr>'
		. '<tr><td align="left" bgcolor="#FFFFFF" style="background:#FFFFFF;border:1px solid #F2E4D6;border-top:4px solid #9A5524;border-radius:6px;padding:28px 24px;">'
		. '<h1 style="margin:0 0 18px;' . $serif . 'font-size:24px;line-height:1.25;font-weight:normal;color:#743E18;">' . esc_html( $ueberschrift ) . '</h1>'
		. $inhalt
		. '</td></tr>'
		. '<tr><td align="left" style="padding:16px 4px 0;' . $sans . 'font-size:13px;line-height:1.5;color:#5C4A3D;">' . esc_html( $fuss )
		. '<br><a href="' . esc_url( $adresse ) . '" style="color:#743E18;">' . esc_html( $adresse ) . '</a></td></tr>'
		. '</table><!--[if mso]></td></tr></table><![endif]--></td></tr></table></body></html>';

	$text = "campus a academy\n\n" . $ueberschrift . "\n\n" . implode( "\n\n", $absaetze ) . "\n\n";
	if ( '' !== $url && '' !== $knopf_text ) {
		$text .= $knopf_text . ":\n" . $url_roh . "\n\n";
	}
	academy_mail_textfassung( $html, $text . $fuss . "\n" . $adresse . "\n" );

	return $html;
}

/** Verschickt eine gestaltete Mail an genau eine Adresse. */
function academy_mail( string $an, string $betreff, string $ueberschrift, array $absaetze, string $knopf_text = '', string $knopf_url = '' ): bool {
	$an = trim( $an );
	if ( ! is_email( $an ) ) {
		return false;
	}
	return (bool) wp_mail(
		$an,
		academy_mail_zeile( $betreff ),
		academy_mail_html( $ueberschrift, $absaetze, $knopf_text, $knopf_url ),
		array( 'Content-Type: text/html; charset=UTF-8' )
	);
}

/** Ersetzt den Text einer WordPress-Mail durch die gestaltete Fassung, der Link bleibt gleich. */
function academy_mail_umbauen( array $mail, string $betreff, string $ueberschrift, array $davor, string $knopf, array $danach = array() ): array {
	if ( ! preg_match( '~https?://\S+action=rp\S*~', (string) ( $mail['message'] ?? '' ), $treffer ) ) {
		return $mail; // Ohne erkennbaren Link lieber die Fassung von WordPress behalten.
	}
	$mail['subject'] = $betreff;
	$mail['message'] = academy_mail_html( $ueberschrift, array_merge( $davor, $danach ), $knopf, $treffer[0] );
	$kopf            = $mail['headers'] ?? '';
	$kopf            = is_array( $kopf ) ? $kopf : array_filter( explode( "\n", str_replace( "\r\n", "\n", (string) $kopf ) ) );
	$kopf            = array_filter( $kopf, fn( $k ) => 0 !== stripos( ltrim( $k ), 'content-type:' ) );
	$kopf[]          = 'Content-Type: text/html; charset=UTF-8';
	$mail['headers'] = array_values( $kopf );
	return $mail;
}

/** Gültigkeit eines normalen Passwort-Links in Worten. */
function academy_mail_gueltigkeit(): string {
	$stunden = max( 1, (int) round( apply_filters( 'password_reset_expiration', DAY_IN_SECONDS ) / HOUR_IN_SECONDS ) );
	return 1 === $stunden ? 'eine Stunde' : $stunden . ' Stunden';
}

add_filter(
	'retrieve_password_notification_email',
	function ( $mail, $key, $login ) {
		if ( ! is_array( $mail ) ) {
			return $mail;
		}
		return academy_mail_umbauen(
			$mail,
			'Neues Passwort für ' . academy_mail_seitenname(),
			'Neues Passwort festlegen',
			array(
				'Für dein Konto wurde ein neues Passwort angefordert.',
				'Dein Benutzername: ' . $login,
				'Mit dem Knopf legst du dein neues Passwort fest. Der Link gilt ' . academy_mail_gueltigkeit() . '.',
				'Hast du das nicht angefordert? Dann ignoriere diese Mail. Dein bisheriges Passwort gilt weiter.',
			),
			'Neues Passwort festlegen'
		);
	},
	10,
	3
);

add_filter(
	'wp_new_user_notification_email',
	function ( $mail, $user ) {
		// WordPress schickt den Betreff durch sprintf, deshalb Prozentzeichen verdoppeln.
		$seite = academy_mail_seitenname();
		return academy_mail_umbauen(
			(array) $mail,
			str_replace( '%', '%%', 'Dein Zugang zu ' . $seite ),
			'Dein Zugang ist angelegt',
			array(
				'Für dich gibt es jetzt ein Konto bei ' . $seite . '.',
				'Dein Benutzername: ' . $user->user_login,
				'Leg zuerst dein Passwort fest. Der Link gilt ' . academy_mail_gueltigkeit() . '. Danach kannst du auf der Anmeldeseite unter „Passwort vergessen“ einen neuen anfordern.',
			),
			'Passwort festlegen'
		);
	},
	10,
	2
);

add_action( 'wp_mail_failed', 'academy_mail_fehler_merken' );
/** Speichert nur Zeit, Art und eine kurze Meldung. Empfänger, Inhalt und Zugangsdaten bleiben draußen. */
function academy_mail_fehler_merken( WP_Error $fehler ): void {
	global $phpmailer;
	$meldung = $fehler->get_error_message();
	$art     = 'sonst';
	// WordPress übersetzt die Meldungen, deshalb mit den übersetzten Texten vergleichen.
	if ( $phpmailer instanceof PHPMailer\PHPMailer\PHPMailer ) {
		$texte = $phpmailer->getTranslations();
		$arten = array(
			'authenticate'      => 'anmeldung',
			'connect_host'      => 'verbindung',
			'recipients_failed' => 'empfaenger',
			'from_failed'       => 'absender',
			'data_not_accepted' => 'abgelehnt',
		);
		foreach ( $arten as $schluessel => $name ) {
			if ( ! empty( $texte[ $schluessel ] ) && str_contains( $meldung, trim( $texte[ $schluessel ] ) ) ) {
				$art = $name;
				break;
			}
		}
	}

	$meldung = academy_mail_zeile( wp_strip_all_tags( $meldung ) );
	foreach ( array( 'ACADEMY_SMTP_PASS', 'ACADEMY_SMTP_USER' ) as $name ) {
		$wert = academy_mail_konstante( $name );
		if ( '' !== $wert ) {
			$meldung = str_replace( array( $wert, base64_encode( $wert ) ), '…', $meldung );
		}
	}
	$meldung = preg_replace( '/[^\s<>:,;]+@[^\s<>:,;]+/', '…', $meldung );

	update_option(
		ACADEMY_MAIL_FEHLER,
		array(
			'zeit'    => time(),
			'art'     => $art,
			'meldung' => mb_substr( (string) $meldung, 0, 200 ),
		),
		false
	);
}

// Klappt der Versand wieder, ist der alte Fehler erledigt.
add_action(
	'wp_mail_succeeded',
	function () {
		if ( false !== get_option( ACADEMY_MAIL_FEHLER ) ) {
			delete_option( ACADEMY_MAIL_FEHLER );
		}
	}
);

/** Letzter Versandfehler als array( zeit, art, meldung ) oder null. */
function academy_mail_letzter_fehler(): ?array {
	$fehler = get_option( ACADEMY_MAIL_FEHLER );
	return is_array( $fehler ) ? $fehler : null;
}

/** Erklärt den letzten Fehler in einem Satz. */
function academy_mail_fehler_text(): string {
	$texte = array(
		'anmeldung'  => 'Der Mailserver hat Benutzername oder Passwort abgelehnt. Prüfe ACADEMY_SMTP_USER und ACADEMY_SMTP_PASS in wp-config.php.',
		'verbindung' => 'Der Mailserver ist nicht erreichbar oder die sichere Verbindung klappt nicht. Prüfe ACADEMY_SMTP_HOST und ACADEMY_SMTP_PORT in wp-config.php.',
		'empfaenger' => 'Der Mailserver hat die Empfängeradresse abgelehnt. Prüfe die Adresse und das Tageslimit des Postfachs.',
		'absender'   => 'Der Mailserver hat die Absenderadresse abgelehnt. ACADEMY_MAIL_VON muss zum Postfach in ACADEMY_SMTP_USER passen.',
		'abgelehnt'  => 'Der Mailserver hat die Mail abgelehnt. Vielleicht ist das Tageslimit des Postfachs erreicht.',
	);
	$fehler = academy_mail_letzter_fehler();
	return $texte[ $fehler['art'] ?? '' ] ?? 'Der Mailversand ist fehlgeschlagen. Prüfe die Maildaten in wp-config.php.';
}

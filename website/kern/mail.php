<?php
/** Versand über SMTP oder mail() und gestaltete Mails. */

defined( 'ACADEMY' ) || exit;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

/** Ob ein Postfach eingetragen ist. Sonst verschickt der Webserver selbst. */
function academy_mail_smtp(): bool {
	return '' !== trim( (string) academy_config( 'mail.host', '' ) );
}

/** Absenderadresse. Ohne Angabe eine Adresse mit der eigenen Domain. */
function academy_mail_von(): string {
	foreach ( array( 'mail.von', 'mail.user' ) as $name ) {
		$adresse = trim( (string) academy_config( $name, '' ) );
		if ( filter_var( $adresse, FILTER_VALIDATE_EMAIL ) ) {
			return $adresse;
		}
	}
	return 'academy@' . preg_replace( '/^www\./', '', (string) parse_url( (string) academy_config( 'adresse', '' ), PHP_URL_HOST ) );
}

/** Macht aus einem Text eine einzelne Zeile, damit niemand Kopfzeilen einschleusen kann. */
function academy_mail_zeile( string $text ): string {
	return trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', mb_scrub( $text, 'UTF-8' ) ) );
}

/** Schreibt einen Merker des Servers. academy_option() liest ihn, null löscht ihn. */
function academy_merker_setzen( string $name, $wert ): void {
	if ( null === $wert ) {
		academy_db()->prepare( 'DELETE FROM ' . academy_t( 'optionen' ) . ' WHERE name = ?' )->execute( array( $name ) );
	} else {
		academy_db()->prepare( 'INSERT INTO ' . academy_t( 'optionen' ) . ' (name, wert) VALUES (?, ?) ON DUPLICATE KEY UPDATE wert = VALUES(wert)' )
			->execute( array( $name, json_encode( $wert, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) ) );
	}
	$werte = &academy_optionen();
	unset( $werte[ $name ] );
	if ( null !== $wert ) {
		$werte[ $name ] = $wert;
	}
}

/**
 * Baut eine gestaltete Mail aus reinem Text.
 *
 * @return array{html:string,text:string}
 */
function academy_mail_bauen( string $ueberschrift, array $absaetze, string $knopf_text = '', string $knopf_url = '' ): array {
	$adresse  = academy_url( '/', true );
	$url      = preg_match( '#^https?://[^\s<>"\']+$#D', $knopf_url ) ? $knopf_url : '';
	$knopf    = '' !== $url && '' !== $knopf_text;
	$absaetze = array_filter( array_map( fn( $a ) => trim( (string) $a ), $absaetze ), 'strlen' );
	$fuss     = 'Diese Mail wurde automatisch von der campus a academy verschickt.';
	$serif    = "font-family:Georgia,'Times New Roman',serif;";
	$sans     = 'font-family:Arial,Helvetica,sans-serif;';

	$inhalt = '';
	foreach ( $absaetze as $a ) {
		$inhalt .= '<p style="margin:0 0 16px;' . $sans . 'font-size:16px;line-height:1.55;color:#2B211A;">' . nl2br( e( $a ), false ) . "</p>\n";
	}
	if ( $knopf ) {
		$inhalt .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0;"><tr>'
			. '<td bgcolor="#9A5524" style="background:#9A5524;border-radius:6px;">'
			. '<a href="' . e( $url ) . '" style="display:inline-block;padding:14px 24px;' . $sans . 'font-size:16px;line-height:1.25;font-weight:bold;color:#FFFFFF;text-decoration:none;">' . e( $knopf_text ) . '</a>'
			. "</td></tr></table>\n"
			. '<p style="margin:0;' . $sans . 'font-size:13px;line-height:1.5;color:#5C4A3D;">Falls der Knopf nicht funktioniert, öffne diese Adresse im Browser:<br>'
			. '<a href="' . e( $url ) . '" style="color:#743E18;word-break:break-all;overflow-wrap:anywhere;">' . e( $url ) . '</a></p>';
	}

	$html = '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8">'
		. '<meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light">'
		. '<title>' . e( $ueberschrift ) . "</title></head>\n"
		. '<body style="margin:0;padding:0;background:#F9F6F0;">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F9F6F0" style="background:#F9F6F0;"><tr><td align="center" style="padding:24px 12px;">'
		. "\n<!--[if mso]><table role=\"presentation\" width=\"560\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\"><tr><td><![endif]-->\n"
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;">'
		. '<tr><td align="left" style="padding:0 4px 16px;' . $serif . 'font-size:24px;line-height:1.2;color:#2B211A;">campus a <span style="color:#9A5524;">academy</span></td></tr>'
		. "\n" . '<tr><td align="left" bgcolor="#FFFFFF" style="background:#FFFFFF;border:1px solid #F2E4D6;border-top:4px solid #9A5524;border-radius:6px;padding:28px 24px;">'
		. '<h1 style="margin:0 0 18px;' . $serif . 'font-size:24px;line-height:1.25;font-weight:normal;color:#743E18;">' . e( $ueberschrift ) . "</h1>\n"
		. $inhalt
		. "</td></tr>\n"
		. '<tr><td align="left" style="padding:16px 4px 0;' . $sans . 'font-size:13px;line-height:1.5;color:#5C4A3D;">' . e( $fuss )
		. '<br><a href="' . e( $adresse ) . '" style="color:#743E18;">' . e( $adresse ) . '</a></td></tr>'
		. "</table>\n<!--[if mso]></td></tr></table><![endif]-->\n</td></tr></table></body></html>";

	$text = "campus a academy\n\n" . $ueberschrift . "\n\n" . implode( "\n\n", $absaetze ) . "\n\n"
		. ( $knopf ? $knopf_text . ":\n" . $url . "\n\n" : '' ) . $fuss . "\n" . $adresse . "\n";

	return compact( 'html', 'text' );
}

/**
 * Hält die Verbindung zum Mailserver für mehrere Mails offen. Am Ende mit false aufrufen.
 * Ohne Angabe kommt die offene Verbindung zurück oder null.
 */
function academy_mail_verbindung( ?bool $halten = null ): ?SMTP {
	static $smtp = null;
	if ( true === $halten ) {
		require_once __DIR__ . '/fremd/phpmailer/SMTP.php';
		$smtp = $smtp ?? new SMTP();
	} elseif ( false === $halten && $smtp ) {
		if ( $smtp->connected() ) {
			$smtp->quit();
		}
		$smtp = null;
	}
	return $smtp;
}

/** Verschickt eine gestaltete Mail an genau eine Adresse. Texte sind Klartext und werden hier maskiert. */
function academy_mail( string $an, string $betreff, string $ueberschrift, array $absaetze, string $knopf_text = '', string $knopf_url = '' ): bool {
	$an = trim( $an );
	if ( ! filter_var( $an, FILTER_VALIDATE_EMAIL ) ) {
		return false;
	}
	foreach ( array( 'Exception', 'SMTP', 'PHPMailer' ) as $datei ) {
		require_once __DIR__ . "/fremd/phpmailer/$datei.php";
	}

	$mail = new PHPMailer( true );
	try {
		$von           = academy_mail_von();
		$mail->CharSet = PHPMailer::CHARSET_UTF8;
		$mail->XMailer = ' '; // Version nicht verraten
		$mail->Timeout = 10;
		if ( academy_mail_smtp() ) {
			$mail->isSMTP();
			$smtp = academy_mail_verbindung();
			if ( $smtp ) {
				$mail->setSMTPInstance( $smtp );
				$mail->SMTPKeepAlive = true;
			}
			$mail->getSMTPInstance()->Timelimit = 15;

			$port             = (int) academy_config( 'mail.port', 587 ) ?: 587;
			$mail->Host       = trim( (string) academy_config( 'mail.host' ) );
			$mail->Port       = $port;
			$mail->SMTPSecure = 465 === $port ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
			$mail->Username   = (string) academy_config( 'mail.user', '' );
			$mail->Password   = (string) academy_config( 'mail.pass', '' );
			$mail->SMTPAuth   = '' !== $mail->Username;
			$mail->Hostname   = (string) parse_url( (string) academy_config( 'adresse', '' ), PHP_URL_HOST );
		} else {
			$mail->isMail();
		}
		$mail->setFrom( $von, 'campus a academy', false );
		$mail->Sender = $von;
		$mail->addAddress( $an );
		$mail->Subject = academy_mail_zeile( $betreff );
		$teile         = academy_mail_bauen( academy_mail_zeile( $ueberschrift ), $absaetze, academy_mail_zeile( $knopf_text ), $knopf_url );
		$mail->isHTML( true );
		$mail->Body    = $teile['html'];
		$mail->AltBody = $teile['text'];
		$mail->send();
	} catch ( Throwable $f ) {
		academy_mail_fehler_merken( $f->getMessage() );
		return false;
	} finally {
		// PHPMailer trennt sonst beim Aufräumen auch die offen gehaltene Verbindung.
		if ( academy_mail_verbindung() ) {
			$mail->setSMTPInstance( new SMTP() );
		}
	}
	if ( academy_option( 'mail_fehler' ) ) {
		academy_merker_setzen( 'mail_fehler', null );
	}
	return true;
}

/** Speichert nur Zeit, Art und eine kurze Meldung. Empfänger, Inhalt und Zugangsdaten bleiben draußen. */
function academy_mail_fehler_merken( string $meldung ): void {
	$art = 'sonst';
	foreach ( array(
		'Could not authenticate'      => 'anmeldung',
		'Could not connect'           => 'verbindung',
		'recipients failed'           => 'empfaenger',
		'From address failed'         => 'absender',
		'Data not accepted'           => 'abgelehnt',
		'Could not instantiate mail'  => 'webserver',
	) as $teil => $name ) {
		if ( str_contains( $meldung, $teil ) ) {
			$art = $name;
			break;
		}
	}
	$meldung = academy_mail_zeile( strip_tags( $meldung ) );
	foreach ( array( 'mail.pass', 'mail.user' ) as $name ) {
		$wert = (string) academy_config( $name, '' );
		if ( '' !== $wert ) {
			$meldung = str_replace( array( $wert, base64_encode( $wert ) ), '…', $meldung );
		}
	}
	$meldung = (string) preg_replace( '/[^\s<>:,;]+@[^\s<>:,;]+/', '…', $meldung );
	try {
		academy_merker_setzen( 'mail_fehler', array( 'zeit' => time(), 'art' => $art, 'meldung' => mb_substr( $meldung, 0, 200 ) ) );
	} catch ( Throwable $f ) {
		error_log( 'Academy: Mailfehler lässt sich nicht speichern' );
	}
}

/** Letzter Versandfehler als array( zeit, art, meldung ) oder null. Die nächste gelungene Mail löscht ihn. */
function academy_mail_fehler(): ?array {
	$fehler = academy_option( 'mail_fehler' );
	return is_array( $fehler ) ? $fehler : null;
}

/** Erklärt den letzten Fehler in einem Satz. */
function academy_mail_fehler_text(): string {
	$texte = array(
		'anmeldung'  => 'Der Mailserver hat Benutzername oder Passwort abgelehnt. Prüfe beides in den Einstellungen.',
		'verbindung' => 'Der Mailserver ist nicht erreichbar oder die sichere Verbindung klappt nicht. Prüfe Server und Port in den Einstellungen.',
		'empfaenger' => 'Der Mailserver hat die Empfängeradresse abgelehnt. Prüfe die Adresse und das Tageslimit des Postfachs.',
		'absender'   => 'Der Mailserver hat die Absenderadresse abgelehnt. Sie muss zum Postfach passen.',
		'abgelehnt'  => 'Der Mailserver hat die Mail abgelehnt. Vielleicht ist das Tageslimit des Postfachs erreicht.',
		'webserver'  => 'Der Webserver kann selbst keine Mails verschicken. Trag in den Einstellungen ein Postfach ein.',
	);
	return $texte[ academy_mail_fehler()['art'] ?? '' ] ?? 'Der Mailversand ist fehlgeschlagen. Prüfe die Maildaten in den Einstellungen.';
}

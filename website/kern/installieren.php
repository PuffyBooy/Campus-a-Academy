<?php
/** Installation im Browser und alles, was config.php schreibt. */

defined( 'ACADEMY' ) || exit;

// Endet auf .php und beginnt mit exit: Selbst ohne .htaccess zeigt der Webserver den Code nicht an.
const ACADEMY_CODE_DATEI = 'kern/INSTALLATIONSCODE.php';

academy_route( 'GET', '/installieren', 'academy_installieren_seite', 'offen' );
academy_route( 'POST', '/installieren', 'academy_installieren_absenden', 'offen' );

// ---------- config.php ----------

/** Inhalt von config.php. var_export() macht jeden Wert zu sicherem PHP. */
function academy_config_inhalt( array $config ): string {
	return "<?php\n// Zugangsdaten der Academy. Diese Datei niemandem schicken und nie veröffentlichen.\nreturn " . var_export( $config, true ) . ";\n";
}

/**
 * Schreibt config.php in einem Schritt: Entweder steht danach die neue Fassung da oder unverändert die alte.
 * false, wenn der Ordner nicht beschreibbar ist.
 */
function academy_config_schreiben( array $config ): bool {
	$ziel = ACADEMY_PFAD . 'config.php';
	$neu  = ACADEMY_PFAD . 'config-neu-' . bin2hex( random_bytes( 8 ) ) . '.php';
	$text = academy_config_inhalt( $config );
	$ok   = false;
	$alt  = umask( 0077 );
	try {
		if ( is_writable( ACADEMY_PFAD ) && strlen( $text ) === @file_put_contents( $neu, $text ) && ( include $neu ) === $config ) {
			// Hat jemand die Rechte bewusst anders gesetzt, bleiben sie so.
			@chmod( $neu, is_file( $ziel ) ? fileperms( $ziel ) & 0777 : 0600 );
			$ok = @rename( $neu, $ziel );
		}
	} catch ( Throwable $f ) {
		$ok = false;
	} finally {
		umask( $alt );
		if ( ! $ok && is_file( $neu ) ) {
			@unlink( $neu );
		}
	}
	if ( $ok ) {
		clearstatcache();
		if ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( $ziel, true );
		}
		academy_config_laden( $config );
	}
	return $ok;
}

/**
 * Prüft Maildaten und KI-Schlüssel aus einem Formular und liefert die neue Fassung von mail und ki_schluessel.
 * Leere Felder für Passwort und Schlüssel behalten den gespeicherten Wert.
 */
function academy_geheimes_pruefen( array $alt ): array {
	$mail  = (array) ( $alt['mail'] ?? array() ) + array( 'host' => '', 'port' => 587, 'user' => '', 'pass' => '', 'von' => '' );
	$neu   = array(
		'host' => strtolower( academy_feld( 'mail_host' ) ),
		'port' => academy_feld( 'mail_port' ),
		'user' => academy_feld( 'mail_user' ),
		'pass' => academy_passwort_feld( 'mail_pass' ),
		'von'  => academy_feld( 'mail_von' ),
	);
	if ( '' === $neu['host'] ) {
		if ( '' !== $neu['user'] || '' !== $neu['pass'] ) {
			throw new AcademyFehler( 'Für den Mailversand fehlt der Server, zum Beispiel smtp.world4you.com.' );
		}
		if ( '' !== $neu['von'] && ! filter_var( $neu['von'], FILTER_VALIDATE_EMAIL ) ) {
			throw new AcademyFehler( 'Die Absenderadresse sieht nicht richtig aus.' );
		}
		$neu = array( 'host' => '', 'port' => 587, 'user' => '', 'pass' => '', 'von' => $neu['von'] );
	} else {
		if ( ! preg_match( '/^[a-z0-9]([a-z0-9.-]{0,250}[a-z0-9])?$/D', $neu['host'] ) ) {
			throw new AcademyFehler( 'Der Mailserver sieht nicht richtig aus. Trag nur den Namen ein, ohne https und ohne Port.' );
		}
		$neu['port'] = filter_var( '' === $neu['port'] ? 587 : $neu['port'], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => 65535 ) ) );
		if ( false === $neu['port'] ) {
			throw new AcademyFehler( 'Der Port des Mailservers ist eine Zahl, meistens 587.' );
		}
		$neu['user'] = academy_mail_zeile( $neu['user'] );
		$neu['von']  = '' !== $neu['von'] ? $neu['von'] : $neu['user'];
		if ( ! filter_var( $neu['von'], FILTER_VALIDATE_EMAIL ) ) {
			throw new AcademyFehler( 'Die Absenderadresse fehlt oder sieht nicht richtig aus.' );
		}
		if ( '' === $neu['pass'] && '' !== $neu['user'] ) {
			// Sonst ginge das alte Passwort an einen fremden Server.
			if ( '' === (string) $mail['pass'] || $neu['host'] !== $mail['host'] || $neu['user'] !== $mail['user'] ) {
				throw new AcademyFehler( 'Trag das Passwort des Postfachs ein. Bei einem anderen Server oder Benutzer gilt das alte nicht mehr.' );
			}
			$neu['pass'] = $mail['pass'];
		}
	}

	$ki = academy_feld( 'ki_schluessel' );
	if ( '' !== $ki && ! preg_match( '/^[\x21-\x7E]{20,300}$/D', $ki ) ) {
		throw new AcademyFehler( 'Der KI-Schlüssel sieht nicht richtig aus. Kopier ihn noch einmal ganz.' );
	}
	if ( '' === $ki && empty( $_POST['ki_loeschen'] ) ) {
		$ki = (string) ( $alt['ki_schluessel'] ?? '' );
	}
	return array( 'mail' => $neu, 'ki_schluessel' => $ki );
}

/** Felder für Maildaten und KI-Schlüssel. Gespeicherte Geheimnisse werden nie angezeigt. */
function academy_geheimes_felder( array $alt, bool $aus_formular ): string {
	$mail = (array) ( $alt['mail'] ?? array() );
	$wert = fn( $name, $vorgabe = '' ) => $aus_formular ? academy_feld( "mail_$name" ) : (string) ( $mail[ $name ] ?? $vorgabe );
	$html = '<h2>Mailversand</h2><p>Trag das Postfach ein, von dem die Academy Einladungen verschickt.</p>'
		. academy_zeile_feld( 'mail_host', 'Mailserver', 'text', 'autocomplete="off" spellcheck="false" placeholder="smtp.world4you.com"', $wert( 'host' ), 'Bei World4You smtp.world4you.com. Leer bedeutet, dass der Webserver selbst verschickt. Das landet oft im Spam.' )
		. academy_zeile_feld( 'mail_port', 'Port', 'number', 'min="1" max="65535"', $wert( 'port', '587' ), 'Meistens 587.' )
		. academy_zeile_feld( 'mail_user', 'Benutzername', 'text', 'autocomplete="off" spellcheck="false" placeholder="academy@beispiel.at"', $wert( 'user' ), 'Meistens die ganze Mailadresse.' )
		. academy_zeile_feld( 'mail_pass', 'Passwort des Postfachs', 'password', 'autocomplete="new-password"', '', '' !== (string) ( $mail['pass'] ?? '' ) ? 'Ein Passwort ist gespeichert. Lass das Feld leer, um es zu behalten.' : '' )
		. academy_zeile_feld( 'mail_von', 'Absenderadresse', 'email', 'autocomplete="off" placeholder="academy@beispiel.at"', $wert( 'von' ), 'Muss zum Postfach passen. Leer bedeutet, sie ist gleich dem Benutzernamen.' )
		. '<h2>KI</h2><p>Ohne Schlüssel antwortet der Interview-Trainer mit festen Texten und die Rückmeldung zu Texten ist aus.</p>'
		. academy_zeile_feld( 'ki_schluessel', 'KI-Schlüssel', 'password', 'autocomplete="new-password" spellcheck="false"', '', '' !== (string) ( $alt['ki_schluessel'] ?? '' ) ? 'Ein Schlüssel ist gespeichert. Lass das Feld leer, um ihn zu behalten.' : 'Den Schlüssel bekommst du in der Claude Console.' );
	if ( '' !== (string) ( $alt['ki_schluessel'] ?? '' ) ) {
		$html .= '<div class="feld"><label><input type="checkbox" name="ki_loeschen" value="1"> Gespeicherten Schlüssel löschen und KI ausschalten</label></div>';
	}
	return $html;
}

// ---------- Code gegen Fremde ----------

/** Der Code aus der Datei. Fehlt sie, entsteht sie neu. Leer, wenn das nicht geht. */
function academy_installationscode(): string {
	$datei = ACADEMY_PFAD . ACADEMY_CODE_DATEI;
	if ( ! is_file( $datei ) ) {
		$zeichen = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
		$code    = '';
		for ( $i = 0; $i < 12; $i++ ) {
			$code .= ( $i && 0 === $i % 4 ? '-' : '' ) . $zeichen[ random_int( 0, 31 ) ];
		}
		$griff = @fopen( $datei, 'x' );
		if ( ! $griff ) {
			return '';
		}
		fwrite( $griff, "<?php exit; ?>\n\nCode: $code\n\nGib diesen Code auf der Seite /installieren ein. Danach verschwindet die Datei von selbst.\n" );
		fclose( $griff );
	}
	return preg_match( '/^Code:\s*([A-Za-z0-9-]{10,60})\s*$/m', (string) @file_get_contents( $datei ), $m ) ? academy_code_form( $m[1] ) : '';
}

/** Groß und klein, Striche und Leerzeichen sind beim Abtippen egal. */
function academy_code_form( string $code ): string {
	return strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', $code ) );
}

function academy_code_siegel( string $code ): string {
	return hash_hmac( 'sha256', 'installation', $code );
}

function academy_code_bekannt(): bool {
	$code = academy_installationscode();
	return '' !== $code && hash_equals( academy_code_siegel( $code ), academy_cookie( 'installation' ) );
}

// ---------- Prüfungen ----------

/** Voraussetzungen als array( Titel, 'gut' | 'warnung' | 'fehlt', Text ). */
function academy_installieren_pruefen(): array {
	$liste = array( array( 'PHP', 'gut', 'Version ' . PHP_VERSION . '.' ) );
	$fehlt = array_values( array_filter( array( 'pdo_mysql', 'mbstring', 'json', 'openssl' ), fn( $e ) => ! extension_loaded( $e ) ) );
	$liste[] = $fehlt
		? array( 'Erweiterungen', 'fehlt', 'Es fehlt: ' . implode( ', ', $fehlt ) . '. Frag deinen Hoster, wie du sie einschaltest.' )
		: array( 'Erweiterungen', 'gut', 'Alles Nötige ist da.' );
	if ( ! extension_loaded( 'curl' ) ) {
		$liste[] = array( 'curl', 'warnung', 'Ohne die Erweiterung curl funktioniert die KI nicht. Alles andere schon.' );
	}
	$liste[] = is_writable( ACADEMY_PFAD )
		? array( 'Schreibrechte', 'gut', 'Die Installation kann config.php selbst anlegen.' )
		: array( 'Schreibrechte', 'warnung', 'Der Ordner ist nicht beschreibbar. Am Ende bekommst du den Inhalt von config.php zum Hochladen.' );
	$liste[] = academy_https()
		? array( 'HTTPS', 'gut', 'Die Verbindung ist verschlüsselt.' )
		: array( 'HTTPS', 'warnung', 'Die Verbindung ist nicht verschlüsselt. Schalte zuerst das SSL-Zertifikat ein und öffne diese Seite dann mit https.' );
	return $liste;
}

/** Vermutete Adresse der Website aus der Anfrage. */
function academy_adresse_vermuten(): string {
	$host = strtolower( (string) ( $_SERVER['HTTP_HOST'] ?? '' ) );
	return preg_match( '/^[a-z0-9.-]+(:\d{1,5})?$/D', $host )
		? ( academy_https() ? 'https' : 'http' ) . '://' . $host . rtrim( str_replace( '\\', '/', dirname( $_SERVER['SCRIPT_NAME'] ?? '/' ) ), '/' )
		: '';
}

/** Übersetzt Fehler der Datenbank in einen Satz, mit dem man etwas anfangen kann. */
function academy_db_fehler_text( PDOException $f ): string {
	$nummer = (int) ( $f->errorInfo[1] ?? 0 );
	$nummer = $nummer ? $nummer : (int) $f->getCode();
	return array(
		1045 => 'Die Datenbank lehnt Benutzer oder Passwort ab. Kopier beides noch einmal aus dem Kundencenter.',
		1698 => 'Die Datenbank lehnt Benutzer oder Passwort ab. Kopier beides noch einmal aus dem Kundencenter.',
		1044 => 'Dieser Benutzer darf die Datenbank nicht öffnen, oder ihr Name stimmt nicht.',
		1049 => 'Diese Datenbank gibt es nicht. Prüfe den Namen oder leg sie zuerst im Kundencenter an.',
		2002 => 'Der Datenbankserver ist nicht erreichbar. Prüfe den Server. Er steht im Kundencenter bei der Datenbank und heißt oft nicht localhost.',
		2005 => 'Diesen Datenbankserver gibt es nicht. Prüfe den Namen auf Tippfehler.',
		2006 => 'Der Datenbankserver hat die Verbindung beendet. Prüfe Server und Port.',
		1040 => 'Der Datenbankserver ist gerade überlastet. Versuch es in ein paar Minuten noch einmal.',
		1203 => 'Der Datenbankserver ist gerade überlastet. Versuch es in ein paar Minuten noch einmal.',
		1130 => 'Der Datenbankserver nimmt von diesem Webspace keine Verbindung an. Prüfe den Server.',
		1142 => 'Dieser Benutzer darf in der Datenbank keine Tabellen anlegen.',
	)[ $nummer ] ?? "Die Datenbank meldet Fehler $nummer. Prüfe die Angaben oder frag deinen Hoster.";
}

/** Bricht ab, wenn unter dem Präfix schon Tabellen eines anderen Programms liegen. */
function academy_praefix_frei(): void {
	foreach ( array(
		'optionen'   => 'name, wert',
		'konten'     => 'id, name, email, passwort, rolle, aktiv, erstellt, eingeladen, angemeldet',
		'sitzungen'  => 'id, konto_id, erstellt, gesehen',
		'schluessel' => 'id, konto_id, art, ablauf',
		'staende'    => 'konto_id, stand, geaendert',
		'abgaben'    => 'id, konto_id, auftrag, zustand, besprechen, erstellt, geaendert',
		'fassungen'  => 'id, abgabe_id, nummer, titel, text, belege, urteile, erstellt',
		'kommentare' => 'id, fassung_id, konto_id, zitat, text, erstellt',
		'ki_zaehler' => 'tag, konto_id, anzahl',
		'bremse'     => 'id, anzahl, ablauf',
	) as $tabelle => $spalten ) {
		try {
			academy_db()->query( "SELECT $spalten FROM " . academy_t( $tabelle ) . ' LIMIT 0' );
		} catch ( PDOException $f ) {
			if ( '42S22' === $f->getCode() ) {
				throw new AcademyFehler( 'Unter diesem Präfix liegen schon Tabellen eines anderen Programms. Wähle einen anderen, zum Beispiel academy2_.' );
			}
			if ( '42S02' !== $f->getCode() ) {
				throw $f;
			}
		}
	}
}

// ---------- Seiten ----------

function academy_installieren_seite( bool $aus_formular = false, int $status = 200 ): void {
	if ( academy_config_laden() ) {
		academy_fehlerseite( 404 );
	}
	header( 'X-Robots-Tag: noindex, nofollow' );
	if ( ! academy_code_bekannt() ) {
		academy_code_seite( $status );
		return;
	}

	$zeilen = '';
	$geht   = true;
	foreach ( academy_installieren_pruefen() as list( $titel, $art, $text ) ) {
		$geht    = $geht && 'fehlt' !== $art;
		$wort    = array( 'gut' => 'In Ordnung', 'warnung' => 'Hinweis', 'fehlt' => 'Fehlt' )[ $art ];
		$zeilen .= '<tr><th scope="row">' . e( $titel ) . '</th><td><span class="status ' . ( 'gut' === $art ? 'gut' : 'offen' ) . '">' . $wort . '</span></td><td>' . e( $text ) . '</td></tr>';
	}
	$html = '<h1>Academy installieren</h1><p>Das dauert etwa fünf Minuten. Halte die Zugangsdaten der Datenbank bereit.</p>'
		. '<section class="k pad st"><h2>1. Voraussetzungen</h2><div class="rollt"><table class="tabelle"><tbody>' . $zeilen . '</tbody></table></div></section>';
	if ( ! $geht ) {
		academy_seite( 'Academy installieren', '<div class="st">' . $html . '<p class="meldung fehler">So kann die Academy noch nicht laufen. Behebe zuerst, was fehlt, und lade die Seite dann neu.</p></div>', array( 'status' => $status ) );
		return;
	}

	$w     = fn( $name, $vorgabe = '' ) => $aus_formular ? academy_feld( $name ) : $vorgabe;
	$html .= '<form method="post" action="' . e( academy_url( '/installieren' ) ) . '" class="st">' . academy_token_feld() . '<input type="hidden" name="was" value="installieren">'
		. '<section class="k pad st"><h2>2. Datenbank</h2><p>Leg die Datenbank zuerst im Kundencenter deines Hosters an. Dort stehen auch diese Angaben.</p>'
		. academy_zeile_feld( 'db_host', 'Server', 'text', 'required autocomplete="off" spellcheck="false" maxlength="255"', $w( 'db_host', 'localhost' ), 'Steht im Kundencenter bei der Datenbank.' )
		. academy_zeile_feld( 'db_name', 'Name der Datenbank', 'text', 'required autocomplete="off" spellcheck="false" maxlength="64"', $w( 'db_name' ) )
		. academy_zeile_feld( 'db_user', 'Benutzer', 'text', 'required autocomplete="off" spellcheck="false" maxlength="80"', $w( 'db_user' ) )
		. academy_zeile_feld( 'db_pass', 'Passwort der Datenbank', 'password', 'autocomplete="new-password"' )
		. academy_zeile_feld( 'db_praefix', 'Präfix der Tabellen', 'text', 'required autocomplete="off" spellcheck="false" maxlength="30" pattern="[A-Za-z0-9_]+"', $w( 'db_praefix', 'academy_' ), 'Lass das so. Ändere es nur, wenn zwei Academys in derselben Datenbank liegen.' )
		. '</section><section class="k pad st"><h2>3. Adresse</h2>'
		. academy_zeile_feld( 'adresse', 'Adresse der Website', 'url', 'required autocomplete="off" maxlength="255"', $w( 'adresse', academy_adresse_vermuten() ), 'So stehen die Links in den Mails. Mit https, sobald das Zertifikat läuft.' )
		. '</section><section class="k pad st"><h2>4. Dein Konto</h2><p>Dieses Konto leitet die Academy. Es darf Menschen einladen und alles einstellen.</p>'
		. academy_zeile_feld( 'name', 'Name', 'text', 'required autocomplete="name" maxlength="100"', $w( 'name' ) )
		. academy_zeile_feld( 'email', 'Mailadresse', 'email', 'required autocomplete="username" maxlength="190"', $w( 'email' ) )
		. academy_zeile_feld( 'passwort', 'Passwort', 'password', 'required minlength="10" autocomplete="new-password"', '', 'Mindestens 10 Zeichen. Nimm eines, das du sonst nirgends verwendest.' )
		. academy_zeile_feld( 'passwort2', 'Noch einmal', 'password', 'required minlength="10" autocomplete="new-password"' )
		. '</section><section class="k pad st"><p class="kick">Freiwillig</p><p>Mail und KI kannst du auch später unter Verwaltung, Einstellungen eintragen.</p>'
		. academy_geheimes_felder( array(), $aus_formular )
		. '</section><div class="reihe"><button class="b">Installieren</button></div></form>';
	academy_seite( 'Academy installieren', '<div class="st">' . $html . '</div>', array( 'status' => $status ) );
}

function academy_code_seite( int $status = 200 ): void {
	$datei = basename( ACADEMY_CODE_DATEI );
	$html  = '<p>Damit niemand Fremdes diese Academy einrichtet, zeig bitte zuerst, dass der Webspace dir gehört.</p>';
	if ( '' !== academy_installationscode() ) {
		$html .= '<ol><li>Öffne deinen Webspace mit WebFTP oder einem FTP-Programm.</li><li>Geh in den Ordner der Academy und dort in den Ordner <strong>kern</strong>.</li>'
			. '<li>Lade die Datei <strong>' . e( $datei ) . '</strong> herunter und öffne sie mit einem Texteditor.</li><li>Gib den Code hier ein.</li></ol>';
	} else {
		$html .= '<p class="meldung fehler">Die Academy kann im Ordner kern keine Datei anlegen. Mach das bitte selbst.</p>'
			. '<ol><li>Leg auf deinem Computer eine Textdatei mit dem Namen <strong>' . e( $datei ) . '</strong> an.</li><li>Schreib in die erste Zeile <code>&lt;?php exit; ?&gt;</code></li>'
			. '<li>Schreib in die zweite Zeile <code>Code:</code> und dahinter einen eigenen Code aus mindestens 10 Buchstaben und Ziffern.</li>'
			. '<li>Lade die Datei in den Ordner <strong>kern</strong> hoch, lade diese Seite neu und gib den Code ein.</li></ol>';
	}
	$html .= academy_formular( '/installieren', '<input type="hidden" name="was" value="code">' . academy_zeile_feld( 'code', 'Code aus der Datei', 'text', 'required autocomplete="off" spellcheck="false" maxlength="80"' ), 'Weiter' );
	academy_karte( 'Academy installieren', $html, array( 'status' => $status ) );
}

function academy_installieren_absenden(): void {
	if ( academy_config_laden() ) {
		academy_fehlerseite( 404 );
	}
	if ( 'code' === ( $_POST['was'] ?? '' ) ) {
		$code = academy_installationscode();
		if ( '' === $code || ! hash_equals( $code, academy_code_form( academy_feld( 'code' ) ) ) ) {
			usleep( 300000 );
			academy_meldung( 'Dieser Code stimmt nicht. Schau noch einmal in die Datei.', 'fehler' );
			academy_code_seite( 403 );
			return;
		}
		academy_cookie_setzen( 'installation', academy_code_siegel( $code ), 86400 );
		academy_weiter( '/installieren' );
	}
	if ( ! academy_code_bekannt() ) {
		academy_meldung( 'Gib zuerst den Code ein.', 'fehler' );
		academy_code_seite( 403 );
		return;
	}
	try {
		$geschrieben = academy_installieren_ausfuehren();
	} catch ( AcademyFehler | PDOException $f ) {
		// Ab jetzt wieder so, als gäbe es noch keine Einstellungen.
		$text = $f instanceof PDOException ? academy_db_fehler_text( $f ) : $f->getMessage();
		academy_db_zu();
		academy_config_laden( array() );
		academy_optionen( true );
		academy_ich( true );
		academy_meldung( $text . ' Gib danach auch die Passwörter noch einmal ein.', 'fehler' );
		academy_installieren_seite( true, 400 );
		return;
	}
	if ( ! $geschrieben ) {
		academy_config_von_hand();
		return;
	}
	@unlink( ACADEMY_PFAD . ACADEMY_CODE_DATEI );
	academy_cookie_setzen( 'installation', '' );
	academy_anmelden( (int) academy_konto_mit_email( academy_feld( 'email' ) )['id'] );
	academy_meldung( 'Die Academy ist installiert. Hier siehst du, was noch offen ist.' );
	academy_weiter( '/verwaltung' );
}

/** Legt Tabellen, Konto und config.php an. Bricht etwas ab, kann man alles noch einmal machen. */
function academy_installieren_ausfuehren(): bool {
	foreach ( academy_installieren_pruefen() as list( $titel, $art, $text ) ) {
		if ( 'fehlt' === $art ) {
			throw new AcademyFehler( $text );
		}
	}
	$db = array(
		'host'    => academy_feld( 'db_host' ),
		'name'    => academy_feld( 'db_name' ),
		'user'    => academy_feld( 'db_user' ),
		'pass'    => academy_passwort_feld( 'db_pass' ),
		'praefix' => academy_feld( 'db_praefix' ),
	);
	if ( ! preg_match( '#^[A-Za-z0-9._-]*(:(\d{1,5}|/[A-Za-z0-9._/-]+))?$#D', $db['host'] ) || '' === $db['host'] ) {
		throw new AcademyFehler( 'Der Datenbankserver sieht nicht richtig aus. Trag nur den Namen ein, wenn nötig mit Port.' );
	}
	if ( ! preg_match( '/^[^\s;\/\\\\`]{1,64}$/uD', $db['name'] ) || '' === $db['user'] ) {
		throw new AcademyFehler( 'Name oder Benutzer der Datenbank fehlt oder enthält ein Zeichen, das nicht geht.' );
	}
	if ( ! preg_match( '/^[A-Za-z0-9_]{1,30}$/D', $db['praefix'] ) ) {
		throw new AcademyFehler( 'Der Präfix darf nur Buchstaben ohne Umlaute, Ziffern und _ enthalten.' );
	}
	$adresse = rtrim( academy_feld( 'adresse' ), '/' );
	if ( ! preg_match( '#^https?://[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{1,5})?(/[A-Za-z0-9._~-]+)*$#Di', $adresse ) ) {
		throw new AcademyFehler( 'Die Adresse der Website muss mit https:// beginnen und darf kein Fragezeichen enthalten.' );
	}
	$passwort = academy_passwort_feld();
	if ( $passwort !== academy_passwort_feld( 'passwort2' ) ) {
		throw new AcademyFehler( 'Die beiden Passwörter für dein Konto sind verschieden.' );
	}
	$konto = array( 'name' => academy_feld( 'name' ), 'email' => academy_feld( 'email' ), 'rolle' => 'leitung', 'passwort' => $passwort );
	academy_konto_pruefen( $konto );
	$config = array( 'db' => $db, 'adresse' => $adresse, 'geheim' => bin2hex( random_bytes( 32 ) ) ) + academy_geheimes_pruefen( array() );

	academy_db_zu();
	academy_config_laden( $config );
	academy_praefix_frei();
	academy_schema_anlegen();
	// Nach einem Abbruch oder über einer früheren Installation gibt es das Konto vielleicht schon.
	$da = academy_konto_mit_email( $konto['email'] );
	if ( $da ) {
		academy_konto_aendern( (int) $da['id'], array( 'name' => $konto['name'], 'rolle' => 'leitung', 'aktiv' => 1, 'passwort' => $passwort ) );
	} else {
		academy_konto_anlegen( $konto['name'], $konto['email'], 'leitung', $passwort );
	}
	return academy_config_schreiben( $config );
}

/** Lässt sich config.php nicht anlegen, bekommt nur die Person mit dem Code den Inhalt. */
function academy_config_von_hand(): void {
	$inhalt = academy_config_inhalt( academy_config_laden() );
	academy_db_zu();
	academy_config_laden( array() );
	academy_optionen( true );
	academy_seite(
		'Fast fertig',
		'<div class="k pad st"><h1>Fast fertig</h1><p>Datenbank und Konto sind angelegt. Nur die Datei config.php konnte die Academy nicht selbst speichern.</p>'
		. '<ol><li>Leg auf deinem Computer mit einem Texteditor eine Datei mit dem Namen <strong>config.php</strong> an.</li><li>Kopier den ganzen Text unten hinein und speichere.</li>'
		. '<li>Lade die Datei in den Ordner der Academy hoch, neben index.php.</li><li>Lösch die Datei <strong>' . e( ACADEMY_CODE_DATEI ) . '</strong> auf dem Webspace und config.php auf deinem Computer.</li>'
		. '<li>Öffne die Anmeldung und melde dich mit deinem neuen Konto an.</li></ol>'
		. '<div class="feld"><label for="f-inhalt">Inhalt von config.php</label><textarea id="f-inhalt" rows="24" readonly spellcheck="false">' . e( $inhalt ) . '</textarea><p class="hilfe">Darin stehen Passwörter. Zeig den Text niemandem.</p></div>'
		. '<p><a class="b" href="' . e( academy_url( '/anmelden' ) ) . '">Zur Anmeldung</a></p></div>'
	);
}

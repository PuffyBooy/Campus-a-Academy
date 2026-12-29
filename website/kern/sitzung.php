<?php
/** Konten, Anmeldung, Sitzungen, Token gegen CSRF, Bremse gegen Durchprobieren. */

defined( 'ACADEMY' ) || exit;

const ACADEMY_SITZUNG_RUHE = 14 * 86400; // So lange bleibt man ohne Besuch angemeldet.
const ACADEMY_SITZUNG_MAX  = 90 * 86400; // Danach ist in jedem Fall eine neue Anmeldung nötig.

/** Rollen der Konten mit ihren Rechten. */
function academy_kontorollen(): array {
	return array(
		'lernende'  => array( 'name' => 'Lernende', 'rechte' => array( 'lernen' ) ),
		'redaktion' => array( 'name' => 'Redaktion', 'rechte' => array( 'lernen', 'verwalten' ) ),
		'leitung'   => array( 'name' => 'Leitung', 'rechte' => array( 'lernen', 'verwalten', 'leiten' ) ),
	);
}

// ---------- Konten ----------
// Alle ändernden Funktionen werfen AcademyFehler mit einem Text, der so auf der Seite stehen darf.

function academy_konto_felder(): string {
	return 'id, name, email, rolle, aktiv, erstellt, eingeladen, angemeldet';
}

function academy_konto( int $id ): ?array {
	$q = academy_db()->prepare( 'SELECT ' . academy_konto_felder() . ' FROM ' . academy_t( 'konten' ) . ' WHERE id = ?' );
	$q->execute( array( $id ) );
	return $q->fetch() ?: null;
}

function academy_konto_mit_email( string $email ): ?array {
	$q = academy_db()->prepare( 'SELECT ' . academy_konto_felder() . ' FROM ' . academy_t( 'konten' ) . ' WHERE email = ?' );
	$q->execute( array( academy_email( $email ) ) );
	return $q->fetch() ?: null;
}

/** Schreibweise für Vergleich und Datenbank. */
function academy_email( string $email ): string {
	return mb_strtolower( trim( mb_scrub( $email ) ) );
}

/** Prüft Felder eines Kontos und liefert sie so, wie sie in die Datenbank gehören. $felder['passwort'] ist Klartext. */
function academy_konto_pruefen( array $felder ): array {
	if ( array_key_exists( 'name', $felder ) ) {
		$felder['name'] = trim( (string) preg_replace( '/\s+/u', ' ', academy_text( (string) $felder['name'] ) ) );
		if ( '' === $felder['name'] || mb_strlen( $felder['name'] ) > 100 ) {
			throw new AcademyFehler( 'Der Name darf nicht leer sein und höchstens 100 Zeichen haben.' );
		}
	}
	if ( array_key_exists( 'email', $felder ) ) {
		$felder['email'] = academy_email( (string) $felder['email'] );
		if ( strlen( $felder['email'] ) > 190 || ! filter_var( $felder['email'], FILTER_VALIDATE_EMAIL ) ) {
			throw new AcademyFehler( 'Diese Mailadresse sieht nicht richtig aus.' );
		}
	}
	if ( array_key_exists( 'rolle', $felder ) && ! isset( academy_kontorollen()[ $felder['rolle'] ] ) ) {
		throw new AcademyFehler( 'Diese Rolle gibt es nicht.' );
	}
	if ( array_key_exists( 'aktiv', $felder ) ) {
		$felder['aktiv'] = $felder['aktiv'] ? 1 : 0;
	}
	if ( isset( $felder['passwort'] ) ) {
		$fehler = academy_passwort_fehler( $felder['passwort'] );
		if ( $fehler ) {
			throw new AcademyFehler( $fehler );
		}
		$felder['passwort'] = password_hash( $felder['passwort'], PASSWORD_DEFAULT );
	}
	return $felder;
}

/** Warum ein Passwort nicht geht, oder null. */
function academy_passwort_fehler( string $passwort ): ?string {
	if ( mb_strlen( $passwort ) < 10 ) {
		return 'Das Passwort braucht mindestens 10 Zeichen.';
	}
	// bcrypt beachtet nur die ersten 72 Bytes und kein Nullzeichen.
	if ( strlen( $passwort ) > 72 || str_contains( $passwort, "\0" ) ) {
		return 'Das Passwort ist zu lang. 72 Zeichen sind möglich, Umlaute zählen doppelt.';
	}
	if ( count( array_unique( mb_str_split( $passwort ) ) ) < 5 || in_array( strtolower( $passwort ), array( '1234567890', '0123456789', 'passwort123', 'passwort1234', 'qwertzuiop' ), true ) ) {
		return 'Dieses Passwort ist zu leicht zu erraten.';
	}
	return null;
}

/** Legt ein Konto an und liefert die Nummer. Ohne Passwort kann sich niemand anmelden, bis eines gesetzt ist. */
function academy_konto_anlegen( string $name, string $email, string $rolle, ?string $passwort = null ): int {
	$f = academy_konto_pruefen( compact( 'name', 'email', 'rolle', 'passwort' ) );
	try {
		academy_db()->prepare( 'INSERT INTO ' . academy_t( 'konten' ) . ' (name, email, rolle, passwort, erstellt) VALUES (?, ?, ?, ?, ?)' )
			->execute( array( $f['name'], $f['email'], $f['rolle'], $f['passwort'], academy_jetzt() ) );
	} catch ( PDOException $e ) {
		throw 1062 === (int) ( $e->errorInfo[1] ?? 0 ) ? new AcademyFehler( 'Für diese Mailadresse gibt es schon ein Konto.' ) : $e;
	}
	return (int) academy_db()->lastInsertId();
}

/**
 * Ändert name, email, rolle, aktiv, passwort (Klartext) oder eingeladen (DATETIME).
 * Neues Passwort, neue Rolle, neue Mailadresse oder Sperre beenden alle Sitzungen des Kontos.
 */
function academy_konto_aendern( int $id, array $felder ): void {
	if ( ! $felder || array_diff_key( $felder, array_flip( array( 'name', 'email', 'rolle', 'aktiv', 'passwort', 'eingeladen' ) ) ) ) {
		throw new InvalidArgumentException( 'Unbekanntes Feld im Konto' );
	}
	$felder = academy_konto_pruefen( $felder );
	academy_transaktion(
		function ( PDO $db ) use ( $id, $felder ) {
			if ( array_intersect_key( $felder, array( 'rolle' => 1, 'aktiv' => 1 ) ) ) {
				$nachher = $felder + array( 'rolle' => 'leitung', 'aktiv' => 1 );
				academy_leitung_bleibt( $id, 'leitung' === $nachher['rolle'] && $nachher['aktiv'] );
			}
			$q = $db->prepare( 'SELECT email, rolle, aktiv FROM ' . academy_t( 'konten' ) . ' WHERE id = ? FOR UPDATE' );
			$q->execute( array( $id ) );
			$vorher = $q->fetch();
			if ( ! $vorher ) {
				throw new AcademyFehler( 'Dieses Konto gibt es nicht mehr.' );
			}
			try {
				$db->prepare( 'UPDATE ' . academy_t( 'konten' ) . ' SET ' . implode( ', ', array_map( fn( $f ) => "$f = ?", array_keys( $felder ) ) ) . ' WHERE id = ?' )
					->execute( array_merge( array_values( $felder ), array( $id ) ) );
			} catch ( PDOException $e ) {
				throw 1062 === (int) ( $e->errorInfo[1] ?? 0 ) ? new AcademyFehler( 'Für diese Mailadresse gibt es schon ein Konto.' ) : $e;
			}
			$anders = fn( $f ) => array_key_exists( $f, $felder ) && (string) $felder[ $f ] !== (string) $vorher[ $f ];
			if ( array_key_exists( 'passwort', $felder ) || $anders( 'rolle' ) || $anders( 'aktiv' ) || $anders( 'email' ) ) {
				academy_sitzungen_beenden( $id );
			}
			// Alte Links gingen an die alte Adresse oder gelten für ein altes Passwort.
			if ( array_key_exists( 'passwort', $felder ) || $anders( 'email' ) || $anders( 'aktiv' ) ) {
				$db->prepare( 'DELETE FROM ' . academy_t( 'schluessel' ) . ' WHERE konto_id = ?' )->execute( array( $id ) );
			}
		}
	);
	academy_ich( true );
}

/** Löscht das Konto samt Lernstand, Sitzungen, Schlüsseln und Zählern. */
function academy_konto_loeschen( int $id ): void {
	academy_transaktion(
		function ( PDO $db ) use ( $id ) {
			academy_leitung_bleibt( $id, false );
			// Sitzungen, Schlüssel und Lernstand gehen über die Verweise mit.
			$db->prepare( 'DELETE FROM ' . academy_t( 'konten' ) . ' WHERE id = ?' )->execute( array( $id ) );
			$db->prepare( 'DELETE FROM ' . academy_t( 'ki_zaehler' ) . ' WHERE konto_id = ? AND konto_id > 0' )->execute( array( $id ) );
		}
	);
	academy_ich( true );
}

/** Es muss immer jemand übrig bleiben, der sich als Leitung anmelden kann. Nur in einer Transaktion aufrufen. */
function academy_leitung_bleibt( int $id, bool $bleibt_leitung ): void {
	// Sperrt alle Leitungen, damit sich nicht zwei gleichzeitig gegenseitig entfernen.
	$leitungen = academy_db()->query( 'SELECT id FROM ' . academy_t( 'konten' ) . " WHERE rolle = 'leitung' AND aktiv = 1 AND passwort IS NOT NULL ORDER BY id FOR UPDATE" )->fetchAll( PDO::FETCH_COLUMN );
	if ( ! $bleibt_leitung && array( $id ) === array_map( 'intval', $leitungen ) ) {
		throw new AcademyFehler( 'Das ist das letzte Konto der Leitung. Gib zuerst jemand anderem diese Rolle.' );
	}
}

// ---------- Links zum Setzen des Passworts ----------

/**
 * Neuer Schlüssel für /passwort-setzen?k=… Ältere derselben Art werden ungültig.
 * Arten: einladung (7 Tage), passwort (1 Stunde), registrierung (1 Tag, danach wird das Konto gelöscht).
 */
function academy_schluessel_neu( int $konto_id, string $art ): string {
	$dauer = array( 'einladung' => 7 * 86400, 'passwort' => 3600, 'registrierung' => 86400 )[ $art ];
	$k     = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
	academy_transaktion(
		function ( PDO $db ) use ( $konto_id, $art, $dauer, $k ) {
			$db->prepare( 'DELETE FROM ' . academy_t( 'schluessel' ) . ' WHERE konto_id = ? AND art = ?' )->execute( array( $konto_id, $art ) );
			$db->prepare( 'INSERT INTO ' . academy_t( 'schluessel' ) . ' (id, konto_id, art, ablauf) VALUES (?, ?, ?, ?)' )
				->execute( array( hash( 'sha256', $k ), $konto_id, $art, time() + $dauer ) );
		}
	);
	return $k;
}

/** Konto zu einem gültigen Schlüssel. Verbraucht ihn nicht, denn auch Virenscanner öffnen Links. */
function academy_schluessel_konto( $k ): ?array {
	if ( ! is_string( $k ) || ! preg_match( '/^[A-Za-z0-9_-]{43}$/D', $k ) ) {
		return null;
	}
	$q = academy_db()->prepare( 'SELECT konto_id FROM ' . academy_t( 'schluessel' ) . ' WHERE id = ? AND ablauf > ?' );
	$q->execute( array( hash( 'sha256', $k ), time() ) );
	$konto = academy_konto( (int) $q->fetchColumn() );
	return $konto && $konto['aktiv'] ? $konto : null;
}

/** Setzt das Passwort und verbraucht den Schlüssel. false, wenn er nicht mehr gilt. */
function academy_schluessel_einloesen( string $k, string $passwort ): bool {
	$fehler = academy_passwort_fehler( $passwort );
	if ( $fehler ) {
		throw new AcademyFehler( $fehler );
	}
	$konto = academy_schluessel_konto( $k );
	return $konto && academy_transaktion(
		function ( PDO $db ) use ( $k, $konto, $passwort ) {
			$q = $db->prepare( 'DELETE FROM ' . academy_t( 'schluessel' ) . ' WHERE id = ? AND ablauf > ?' );
			$q->execute( array( hash( 'sha256', $k ), time() ) );
			if ( 1 !== $q->rowCount() ) {
				return false;
			}
			academy_konto_aendern( (int) $konto['id'], array( 'passwort' => $passwort ) );
			return true;
		}
	);
}

// ---------- Anmeldung ----------

/** Prüft Mailadresse und Passwort. Dauert bei unbekannten Adressen gleich lang. */
function academy_passwort_stimmt( string $email, string $passwort ): ?array {
	$q = academy_db()->prepare( 'SELECT id, passwort FROM ' . academy_t( 'konten' ) . ' WHERE email = ?' );
	$q->execute( array( academy_email( $email ) ) );
	$z = $q->fetch();
	if ( strlen( $passwort ) > 72 || str_contains( $passwort, "\0" ) ) {
		$passwort = '';
	}
	if ( ! $z || ! $z['passwort'] ) {
		password_hash( $passwort, PASSWORD_DEFAULT );
		return null;
	}
	if ( ! password_verify( $passwort, $z['passwort'] ) ) {
		return null;
	}
	if ( password_needs_rehash( $z['passwort'], PASSWORD_DEFAULT ) ) {
		academy_db()->prepare( 'UPDATE ' . academy_t( 'konten' ) . ' SET passwort = ? WHERE id = ? AND passwort = ?' )
			->execute( array( password_hash( $passwort, PASSWORD_DEFAULT ), $z['id'], $z['passwort'] ) );
	}
	return academy_konto( (int) $z['id'] );
}

function academy_cookie_sicher(): bool {
	return academy_config_laden() ? str_starts_with( (string) academy_config( 'adresse', '' ), 'https://' ) : academy_https();
}

/** Name samt Vorsilbe, mit der Browser fremde Subdomains aussperren. Der Ordner trennt zwei Academys auf einer Domain. */
function academy_cookie_name( string $art ): string {
	return ( academy_cookie_sicher() ? '__Host-' : '' ) . 'academy_' . $art . ( '' === academy_basis() ? '' : '_' . substr( md5( academy_basis() ), 0, 6 ) );
}

function academy_cookie( string $art ): string {
	$wert = $_COOKIE[ academy_cookie_name( $art ) ] ?? '';
	return is_string( $wert ) ? $wert : '';
}

/** Setzt ein Cookie, bei leerem Wert löscht es. $dauer 0 gilt, bis der Browser schließt. */
function academy_cookie_setzen( string $art, string $wert, int $dauer = 0 ): void {
	$name = academy_cookie_name( $art );
	if ( '' === $wert ) {
		unset( $_COOKIE[ $name ] );
	} else {
		$_COOKIE[ $name ] = $wert;
	}
	if ( headers_sent() ) {
		return;
	}
	setcookie( $name, $wert, array( 'expires' => '' === $wert ? 1 : ( $dauer ? time() + $dauer : 0 ), 'path' => '/', 'secure' => academy_cookie_sicher(), 'httponly' => true, 'samesite' => 'Lax' ) );
}

/** Beginnt eine neue Sitzung. Eine alte in diesem Browser endet, damit niemand eine vorbereitete unterschieben kann. */
function academy_anmelden( int $konto_id ): void {
	academy_abmelden();
	$token = bin2hex( random_bytes( 32 ) );
	academy_db()->prepare( 'INSERT INTO ' . academy_t( 'sitzungen' ) . ' (id, konto_id, erstellt, gesehen) VALUES (?, ?, ?, ?)' )
		->execute( array( hash( 'sha256', $token ), $konto_id, time(), time() ) );
	academy_db()->prepare( 'UPDATE ' . academy_t( 'konten' ) . ' SET angemeldet = ? WHERE id = ?' )->execute( array( academy_jetzt(), $konto_id ) );
	academy_cookie_setzen( 'sitzung', $token, ACADEMY_SITZUNG_RUHE );
	academy_cookie_setzen( 'gast', '' );
	academy_ich( true );
}

/** Beendet die Sitzung in diesem Browser. */
function academy_abmelden(): void {
	$token = academy_cookie( 'sitzung' );
	if ( '' !== $token ) {
		academy_db()->prepare( 'DELETE FROM ' . academy_t( 'sitzungen' ) . ' WHERE id = ?' )->execute( array( hash( 'sha256', $token ) ) );
		academy_cookie_setzen( 'sitzung', '' );
	}
	academy_ich( true );
}

/** Beendet alle Sitzungen eines Kontos. */
function academy_sitzungen_beenden( int $konto_id ): void {
	academy_db()->prepare( 'DELETE FROM ' . academy_t( 'sitzungen' ) . ' WHERE konto_id = ?' )->execute( array( $konto_id ) );
}

/** Das angemeldete Konto ohne Passwort oder null. */
function academy_ich( bool $neu = false ): ?array {
	static $ich = false;
	if ( $neu ) {
		$ich = false;
	}
	if ( false !== $ich ) {
		return $ich;
	}
	$ich   = null;
	$token = academy_cookie( 'sitzung' );
	if ( ! preg_match( '/^[0-9a-f]{64}$/D', $token ) || ! academy_config_laden() ) {
		return null;
	}
	$id = hash( 'sha256', $token );
	$q  = academy_db()->prepare(
		'SELECT s.gesehen, k.id, k.name, k.email, k.rolle, k.aktiv, k.erstellt, k.eingeladen, k.angemeldet FROM ' . academy_t( 'sitzungen' ) . ' s JOIN ' . academy_t( 'konten' ) . ' k ON k.id = s.konto_id
		WHERE s.id = ? AND s.gesehen > ? AND s.erstellt > ? AND k.aktiv = 1'
	);
	$q->execute( array( $id, time() - ACADEMY_SITZUNG_RUHE, time() - ACADEMY_SITZUNG_MAX ) );
	$z = $q->fetch();
	if ( ! $z ) {
		return null;
	}
	if ( $z['gesehen'] < time() - 3600 ) {
		academy_db()->prepare( 'UPDATE ' . academy_t( 'sitzungen' ) . ' SET gesehen = ? WHERE id = ?' )->execute( array( time(), $id ) );
		academy_cookie_setzen( 'sitzung', $token, ACADEMY_SITZUNG_RUHE );
	}
	unset( $z['gesehen'] );
	return $ich = $z;
}

/** Ob das angemeldete Konto ein Recht hat: lernen, verwalten oder leiten. */
function academy_darf( string $recht ): bool {
	$ich = academy_ich();
	return $ich && in_array( $recht, academy_kontorollen()[ $ich['rolle'] ]['rechte'] ?? array(), true );
}

// ---------- Token gegen CSRF ----------

/** Token für Formulare und die App. Funktioniert auch ohne Anmeldung und vor der Installation. */
function academy_token(): string {
	if ( academy_ich() ) {
		return hash_hmac( 'sha256', 'token', academy_cookie( 'sitzung' ) );
	}
	if ( ! preg_match( '/^[0-9a-f]{64}$/D', academy_cookie( 'gast' ) ) ) {
		academy_cookie_setzen( 'gast', bin2hex( random_bytes( 32 ) ) );
	}
	return hash_hmac( 'sha256', 'token', academy_cookie( 'gast' ) );
}

function academy_token_feld(): string {
	return '<input type="hidden" name="token" value="' . e( academy_token() ) . '">';
}

function academy_token_stimmt(): bool {
	$da = $_SERVER['HTTP_X_ACADEMY_TOKEN'] ?? $_POST['token'] ?? '';
	return is_string( $da ) && ( academy_ich() || '' !== academy_cookie( 'gast' ) ) && hash_equals( academy_token(), $da );
}

// ---------- Meldungen ----------

/** Merkt eine Meldung für die nächste Seite, auch über eine Weiterleitung hinweg. $art: gut oder fehler. */
function academy_meldung( string $text, string $art = 'gut' ): void {
	$liste   = academy_meldungen( false );
	$liste[] = array( 'text' => mb_strcut( $text, 0, 800 ), 'art' => 'fehler' === $art ? 'fehler' : 'gut' );
	$wert    = rtrim( strtr( base64_encode( json_encode( array_slice( $liste, -3 ), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) ), '+/', '-_' ), '=' );
	academy_cookie_setzen( 'meldung', $wert . '.' . hash_hmac( 'sha256', $wert, academy_meldung_schluessel() ), 300 );
}

/** Liefert alle Meldungen als array( 'text', 'art' ) und vergisst sie. Der Rahmen ruft das vor der Ausgabe auf. */
function academy_meldungen( bool $vergessen = true ): array {
	list( $wert, $siegel ) = array_pad( explode( '.', academy_cookie( 'meldung' ), 2 ), 2, '' );
	$liste                 = '' !== $wert && hash_equals( hash_hmac( 'sha256', $wert, academy_meldung_schluessel() ), $siegel )
		? json_decode( base64_decode( strtr( $wert, '-_', '+/' ) ), true )
		: array();
	if ( $vergessen && '' !== $wert ) {
		academy_cookie_setzen( 'meldung', '' );
	}
	return is_array( $liste ) ? $liste : array();
}

function academy_meldung_schluessel(): string {
	return 'meldung' . academy_config( 'geheim', __DIR__ );
}

// ---------- Bremse ----------

/** Hash der IP-Adresse. Bei IPv6 zählt das Netz, denn jeder Anschluss hat unzählige Adressen. */
function academy_ip(): string {
	$ip = inet_pton( $_SERVER['REMOTE_ADDR'] ?? '' ) ?: '';
	return bin2hex( 16 === strlen( $ip ) ? substr( $ip, 0, 8 ) : $ip );
}

function academy_bremse_id( string $art, string $wert ): string {
	return hash_hmac( 'sha256', "$art|$wert", (string) academy_config( 'geheim' ) );
}

/** Zählt einen Versuch und sagt, ob er noch erlaubt ist. Zählen vor dem Prüfen hält auch viele Versuche zugleich auf. */
function academy_bremse( string $art, string $wert, int $hoechstens, int $sekunden ): bool {
	$id    = academy_bremse_id( $art, $wert );
	$jetzt = time();
	// MySQL setzt von links nach rechts: anzahl muss den alten Ablauf sehen.
	academy_db()->prepare(
		'INSERT INTO ' . academy_t( 'bremse' ) . ' (id, anzahl, ablauf) VALUES (?, 1, ?)
		ON DUPLICATE KEY UPDATE anzahl = IF(ablauf <= ?, 1, anzahl + 1), ablauf = IF(ablauf <= ?, VALUES(ablauf), ablauf)'
	)->execute( array( $id, $jetzt + $sekunden, $jetzt, $jetzt ) );
	$q = academy_db()->prepare( 'SELECT anzahl FROM ' . academy_t( 'bremse' ) . ' WHERE id = ?' );
	$q->execute( array( $id ) );
	return (int) $q->fetchColumn() <= $hoechstens;
}

/** Nimmt einen Versuch zurück oder vergisst alle. */
function academy_bremse_loesen( string $art, string $wert, bool $ganz = true ): void {
	academy_db()->prepare( 'UPDATE ' . academy_t( 'bremse' ) . ' SET anzahl = ' . ( $ganz ? '0' : 'anzahl - 1' ) . ' WHERE id = ? AND anzahl > 0' )
		->execute( array( academy_bremse_id( $art, $wert ) ) );
}

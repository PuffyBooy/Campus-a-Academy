<?php
/** Tests für Sperre, Anmeldung, Sitzungen, Token, Bremse, Links und das eigene Konto. Wird von tests/server.php geladen. */

isset( $web ) || exit;

$mails = function () use ( $ordner ): array {
	// Mails gehen nach der Antwort hinaus.
	usleep( 700000 );
	$liste = is_file( "$ordner/mails.txt" ) ? array_map( fn( $z ) => json_decode( $z, true ), file( "$ordner/mails.txt" ) ) : array();
	@unlink( "$ordner/mails.txt" );
	return $liste;
};
$bremse_weg   = fn() => academy_db()->exec( 'DELETE FROM ' . academy_t( 'bremse' ) );
$sitzungen    = fn( int $id ) => (int) academy_db()->query( 'SELECT COUNT(*) FROM ' . academy_t( 'sitzungen' ) . " WHERE konto_id = $id" )->fetchColumn();
$fehler       = function ( callable $was ): string {
	try {
		$was();
	} catch ( AcademyFehler $f ) {
		return $f->getMessage();
	}
	return '';
};
$hat          = fn( array $a, string $text ) => str_contains( html_entity_decode( $a['text'] ), $text );

// ---------- Sperre und Kopfzeilen ----------

$gast = new Besuch( $basis );
foreach ( array( '/' => '/anmelden', '/konto' => '/anmelden?ziel=%2Fkonto', '/konto?a=1&b=2' => '/anmelden?ziel=%2Fkonto%3Fa%3D1%26b%3D2', '/gibt-es-nicht' => '/anmelden?ziel=%2Fgibt-es-nicht', '/test/verwalten' => '/anmelden?ziel=%2Ftest%2Fverwalten' ) as $weg => $ziel ) {
	$a = $gast->hole( $weg );
	pruefe( "Gesperrt: $weg", array( $a['status'], $a['ziel'] ), array( 302, $ziel ) );
}
foreach ( array( '/anmelden', '/passwort-vergessen', '/impressum', '/datenschutz', '/robots.txt' ) as $weg ) {
	$a = $gast->hole( $weg );
	pruefe( "Trotz Sperre offen: $weg", array( $a['status'], str_contains( strtolower( $a['kopf'] ), 'x-robots-tag: noindex' ) ), array( 200, true ) );
}
$a = $gast->hole( '/anmelden' );
foreach ( array( "default-src 'none'", "script-src 'self' 'nonce-", 'frame-src https://www.youtube-nocookie.com', "frame-ancestors 'none'", 'nosniff', 'Cache-Control: private, no-store' ) as $text ) {
	pruefe( "Kopfzeile: $text", str_contains( $a['kopf'], $text ), true );
}
pruefe( 'PHP-Version steht nicht in den Kopfzeilen', str_contains( $a['kopf'], 'X-Powered-By' ), false );
pruefe( 'Scripts bekommen keine Freigabe für alles', (bool) preg_match( "/script-src[^;]*unsafe/", $a['kopf'] ), false );
foreach ( array( '/config.php', '/kern/start.php', '/kern/.htaccess', '/daten/rollen.php', '/.htaccess', '/app/../config.php', '/app/%2e%2e/config.php', '/app/' ) as $weg ) {
	$c = $gast->griff( $weg );
	curl_setopt( $c, CURLOPT_PATH_AS_IS, true );
	$a = $gast->lies( $c, (string) curl_exec( $c ) );
	pruefe( "Intern: $weg", array( $a['status'], str_starts_with( $a['ziel'], '/anmelden' ) ), array( 302, true ) );
}
$css = glob( "$web/app/schrift/*.ttf" )[0];
pruefe( 'Dateien der App sind öffentlich', $gast->hole( '/app/schrift/' . basename( $css ) )['status'], 200 );
pruefe( 'Leerer Rechtstext sagt das', $hat( $gast->hole( '/impressum' ), 'noch nicht ausgefüllt' ), true );
academy_option_setzen( 'impressum', "Erster <b>Absatz</b>\nZeile\r\n\r\nZweiter" );
pruefe( 'Rechtstext wird maskiert', str_contains( $gast->hole( '/impressum' )['text'], "<p>Erster &lt;b&gt;Absatz&lt;/b&gt;<br>\nZeile</p><p>Zweiter</p>" ), true );
pruefe( 'Schrägstrich am Ende', array_slice( $gast->hole( '/anmelden/' ), 0, 2 ), array( 'status' => 301, 'ziel' => '/anmelden' ) );
$c = $gast->griff( '/anmelden' );
curl_setopt( $c, CURLOPT_CUSTOMREQUEST, 'DELETE' );
pruefe( 'Falsche Methode', $gast->lies( $c, curl_exec( $c ) )['status'], 405 );

// ---------- Einstellungen ----------

pruefe( 'Vorgaben', array_map( 'academy_option', array( 'gesperrt', 'registrierung', 'ki_modell', 'limit_person', 'limit_gesamt' ) ), array( true, false, 'claude-sonnet-5-6', 30, 500 ) );
foreach ( array( array( 'ki_modell', '<script>' ), array( 'limit_person', '-1' ), array( 'limit_person', 'viele' ), array( 'limit_gesamt', 100001 ) ) as list( $o, $w ) ) {
	pruefe( "Einstellung abgelehnt: $o = $w", '' !== $fehler( fn() => academy_option_setzen( $o, $w ) ), true );
}
academy_option_setzen( 'limit_person', '7' );
pruefe( 'Einstellung wird zur Zahl', academy_option( 'limit_person' ), 7 );
academy_option_setzen( 'limit_person', 30 );

// ---------- Token ----------

pruefe( 'Anmelden ohne Token', ( new Besuch( $basis ) )->hole( '/anmelden', array( 'email' => 'anna@example.test', 'passwort' => PASSWORT ) )['status'], 403 );
$fremd = new Besuch( $basis );
$fremd->hole( '/anmelden' );
$gast->hole( '/anmelden' );
pruefe( 'Anmelden mit dem Token eines anderen Browsers', $gast->hole( '/anmelden', array( 'token' => $fremd->token, 'email' => 'anna@example.test', 'passwort' => PASSWORT ) )['status'], 403 );
pruefe( 'Token als Liste', $gast->hole( '/anmelden', array( 'token' => array( 'x' ) ) )['status'], 403 );

// ---------- Anmeldung ----------

$anna = new Besuch( $basis );
$a    = $anna->anmelden( ' Anna@Example.TEST ' );
pruefe( 'Anmeldung, Schreibweise der Adresse egal', array( $a['status'], $a['ziel'] ), array( 303, '/' ) );
pruefe( 'Cookie der Sitzung', (bool) preg_match( '/set-cookie: academy_sitzung=[0-9a-f]{64}; expires=[^;]+; Max-Age=1209600; path=\/; HttpOnly; SameSite=Lax/i', $a['kopf'] ), true );
$keks = $anna->kekse['academy_sitzung'];
pruefe( 'In der Datenbank steht nur der Hash', academy_db()->query( 'SELECT id FROM ' . academy_t( 'sitzungen' ) . " WHERE konto_id = {$konten['anna']}" )->fetchColumn(), hash( 'sha256', $keks ) );
pruefe( 'Angemeldet: Startseite offen', $anna->hole( '/' )['status'], 200 );
pruefe( 'Angemeldet: /anmelden führt weiter', $anna->hole( '/anmelden?ziel=/konto' )['ziel'], '/konto' );
$anna->hole( '/konto' );
$a = $anna->formular( '/anmelden', array( 'email' => 'anna@example.test', 'passwort' => PASSWORT ), '/konto' );
pruefe( 'Neue Anmeldung gibt eine neue Sitzung, die alte endet', array( $anna->kekse['academy_sitzung'] !== $keks, $sitzungen( $konten['anna'] ) ), array( true, 1 ) );
$alt                              = new Besuch( $basis );
$alt->kekse['academy_sitzung']    = $keks;
pruefe( 'Das alte Cookie gilt nicht mehr', $alt->hole( '/' )['status'], 302 );
$falsch    = ( new Besuch( $basis ) )->anmelden( 'anna@example.test', 'falsches Passwort' );
$unbekannt = ( new Besuch( $basis ) )->anmelden( 'niemand@example.test', 'falsches Passwort' );
$ohne      = fn( $a, $email ) => preg_replace( '/[0-9a-f]{64}|nonce="[^"]*"/', '', str_replace( $email, '', $a['text'] ) );
pruefe( 'Falsches Passwort und unbekanntes Konto sehen gleich aus', array( $falsch['status'], $unbekannt['status'], $ohne( $falsch, 'anna@example.test' ) === $ohne( $unbekannt, 'niemand@example.test' ) ), array( 401, 401, true ) );
$dauer = function ( string $email ) use ( $basis ) {
	$b = new Besuch( $basis );
	$b->hole( '/anmelden' );
	$zeiten = array();
	for ( $i = 0; $i < 7; $i++ ) {
		$t = microtime( true );
		$b->hole( '/anmelden', array( 'token' => $b->token, 'email' => $email, 'passwort' => 'falsches Passwort' ) );
		$zeiten[] = microtime( true ) - $t;
	}
	sort( $zeiten );
	return $zeiten[3];
};
$bremse_weg();
$x = $dauer( 'anna@example.test' ) / $dauer( 'niemand@example.test' );
pruefe( 'Beides dauert etwa gleich lang (Verhältnis ' . round( $x, 2 ) . ')', $x > 0.6 && $x < 1.6, true );
$bremse_weg();
foreach ( array( '//boese.example', 'https://boese.example', '/\\boese.example', "/\tx", '\\\\boese', 'javascript:alert(1)', "/x\r\nset-cookie: a=b" ) as $ziel ) {
	$a = ( new Besuch( $basis ) )->anmelden( 'bert@example.test', PASSWORT, $ziel );
	pruefe( 'Fremdes Ziel nach der Anmeldung: ' . trim( $ziel ), $a['ziel'], '/' );
	pruefe( 'Fremdes Ziel in academy_weiter: ' . trim( $ziel ), $gast->hole( '/test/weiter?z=' . rawurlencode( $ziel ) )['ziel'], '/' );
}
pruefe( 'Eigenes Ziel bleibt', ( new Besuch( $basis ) )->anmelden( 'bert@example.test', PASSWORT, '/konto?a=1' )['ziel'], '/konto?a=1' );
$a = ( new Besuch( $basis ) )->hole( '/anmelden?ziel=' . rawurlencode( '/"><script>' ) );
pruefe( 'Ziel wird maskiert', str_contains( $a['text'], '"><script>' ), false );

// Altes Verfahren wird bei der Anmeldung erneuert.
academy_db()->prepare( 'UPDATE ' . academy_t( 'konten' ) . ' SET passwort = ? WHERE id = ?' )->execute( array( password_hash( PASSWORT, PASSWORD_BCRYPT, array( 'cost' => 5 ) ), $konten['bert'] ) );
( new Besuch( $basis ) )->anmelden( 'bert@example.test' );
pruefe( 'Alter Hash wird erneuert', password_needs_rehash( academy_db()->query( 'SELECT passwort FROM ' . academy_t( 'konten' ) . " WHERE id = {$konten['bert']}" )->fetchColumn(), PASSWORD_DEFAULT ), false );

// ---------- Rechte ----------

$rita = new Besuch( $basis );
$rita->anmelden( 'rita@example.test' );
$lea = new Besuch( $basis );
$lea->anmelden( 'lea@example.test' );
pruefe( 'Rechte: verwalten', array( $anna->hole( '/test/verwalten' )['status'], $rita->hole( '/test/verwalten' )['status'], $lea->hole( '/test/verwalten' )['status'] ), array( 403, 200, 200 ) );
pruefe( 'Rechte: leiten', array( $anna->hole( '/test/leiten' )['status'], $rita->hole( '/test/leiten' )['status'] ), array( 403, 403 ) );
pruefe( 'academy_ich enthält kein Passwort', array_keys( $rita->hole( '/test/verwalten' )['json'] ), array( 'id', 'name', 'email', 'rolle', 'aktiv', 'erstellt', 'eingeladen', 'angemeldet' ) );
pruefe( 'Angemeldet: 404', $anna->hole( '/gibt-es-nicht' )['status'], 404 );

// ---------- Ende von Sitzungen ----------

academy_konto_aendern( $konten['rita'], array( 'name' => 'Rita Neu' ) );
pruefe( 'Neuer Name beendet nichts', $rita->hole( '/' )['status'], 200 );
academy_konto_aendern( $konten['rita'], array( 'rolle' => 'lernende' ) );
pruefe( 'Neue Rolle beendet Sitzungen', $rita->hole( '/' )['status'], 302 );
academy_konto_aendern( $konten['rita'], array( 'rolle' => 'redaktion' ) );
$rita->anmelden( 'rita@example.test' );
$rk = academy_schluessel_neu( $konten['rita'], 'passwort' );
academy_konto_aendern( $konten['rita'], array( 'aktiv' => false ) );
pruefe( 'Sperre beendet Sitzungen und Links', array( $rita->hole( '/' )['status'], academy_schluessel_konto( $rk ) ), array( 302, null ) );
$a = ( new Besuch( $basis ) )->anmelden( 'rita@example.test' );
pruefe( 'Gesperrtes Konto kommt nicht hinein', array( $a['status'], $hat( $a, 'Dein Konto ist gesperrt' ) ), array( 403, true ) );
pruefe( 'Mit falschem Passwort sagt die Seite nichts über die Sperre', $hat( ( new Besuch( $basis ) )->anmelden( 'rita@example.test', 'falsches Passwort' ), 'gesperrt' ), false );
academy_konto_aendern( $konten['rita'], array( 'aktiv' => true ) );
$rita->anmelden( 'rita@example.test' );
$t = academy_t( 'sitzungen' );
academy_db()->exec( "UPDATE $t SET gesehen = gesehen - 7200 WHERE konto_id = {$konten['rita']}" );
$a = $rita->hole( '/' );
pruefe( 'Besuch verlängert die Sitzung', array( str_contains( $a['kopf'], 'academy_sitzung=' ), (int) academy_db()->query( "SELECT gesehen FROM $t WHERE konto_id = {$konten['rita']}" )->fetchColumn() > time() - 60 ), array( true, true ) );
academy_db()->exec( "UPDATE $t SET gesehen = " . ( time() - ACADEMY_SITZUNG_RUHE - 5 ) . " WHERE konto_id = {$konten['rita']}" );
pruefe( 'Nach 14 Tagen Ruhe ist Schluss', $rita->hole( '/' )['status'], 302 );
$rita->anmelden( 'rita@example.test' );
academy_db()->exec( "UPDATE $t SET erstellt = " . ( time() - ACADEMY_SITZUNG_MAX - 5 ) . " WHERE konto_id = {$konten['rita']}" );
pruefe( 'Nach 90 Tagen ist immer Schluss', $rita->hole( '/' )['status'], 302 );
$rita->anmelden( 'rita@example.test' );
pruefe( 'Abmelden nur mit Token', array( $rita->hole( '/abmelden', array( 'x' => 1 ) )['status'], $rita->hole( '/abmelden' )['status'], $rita->hole( '/' )['status'] ), array( 403, 405, 200 ) );
$k = $rita->kekse['academy_sitzung'];
$rita->formular( '/abmelden', array(), '/konto' );
$rita->kekse['academy_sitzung'] = $k;
pruefe( 'Nach dem Abmelden ist die Sitzung auch am Server weg', $rita->hole( '/' )['status'], 302 );

// ---------- Bremse ----------

$bremse_weg();
$b = new Besuch( $basis );
$b->hole( '/anmelden' );
$paare = array();
for ( $i = 0; $i < 14; $i++ ) {
	$paare[] = array( $b, $b->griff( '/anmelden', array( 'token' => $b->token, 'email' => 'bert@example.test', 'passwort' => "falsches Passwort $i" ) ) );
}
$zahl = array_count_values( array_column( zugleich( $paare ), 'status' ) );
ksort( $zahl );
pruefe( 'Zehn Versuche, auch wenn alle zugleich kommen', $zahl, array( 401 => 10, 429 => 4 ) );
pruefe( 'Danach hilft auch das richtige Passwort nicht', ( new Besuch( $basis ) )->anmelden( 'bert@example.test' )['status'], 429 );
pruefe( 'Abgewiesene Versuche zählen nicht gegen das Konto', (int) academy_db()->query( 'SELECT anzahl FROM ' . academy_t( 'bremse' ) . ' WHERE id = ' . academy_db()->quote( academy_bremse_id( 'login-konto', 'bert@example.test' ) ) )->fetchColumn(), 10 );
pruefe( 'Andere Konten sind nicht betroffen', ( new Besuch( $basis ) )->anmelden( 'anna@example.test' )['status'], 303 );
pruefe( 'IP-Adresse steht nirgends im Klartext', str_contains( json_encode( academy_db()->query( 'SELECT * FROM ' . academy_t( 'bremse' ) )->fetchAll() ), '127.0.0.1' ), false );
academy_db()->exec( 'UPDATE ' . academy_t( 'bremse' ) . ' SET ablauf = ' . ( time() - 1 ) );
pruefe( 'Nach einer Viertelstunde geht es wieder', ( new Besuch( $basis ) )->anmelden( 'bert@example.test' )['status'], 303 );
$bremse_weg();

// ---------- Passwort vergessen und setzen ----------

$mails();
$gast->hole( '/passwort-vergessen' );
$t0    = microtime( true );
$da    = $gast->hole( '/passwort-vergessen', array( 'token' => $gast->token, 'email' => 'anna@example.test' ) );
$t1    = microtime( true ) - $t0;
$text1 = $gast->hole( '/anmelden' );
$nicht = $gast->formular( '/passwort-vergessen', array( 'email' => 'niemand@example.test' ) );
$text2 = $gast->hole( '/anmelden' );
pruefe( 'Antwort ist gleich, ob es das Konto gibt oder nicht', array( $da['ziel'], $nicht['ziel'], $ohne( $text1, '' ) === $ohne( $text2, '' ), $hat( $text1, 'ist gleich eine Mail unterwegs' ) ), array( '/anmelden', '/anmelden', true, true ) );
pruefe( 'Die Antwort wartet nicht auf den Versand (' . round( $t1, 3 ) . ' s)', $t1 < 0.25, true );
$post = $mails();
pruefe( 'Nur eine Mail, an das Konto, mit der Adresse aus config.php', array( count( $post ), $post[0]['an'], (bool) preg_match( '#^' . preg_quote( $basis ) . '/passwort-setzen\?k=[A-Za-z0-9_-]{43}$#', $post[0]['knopf_url'] ) ), array( 1, 'anna@example.test', true ) );
$c = $gast->griff( '/passwort-vergessen', array( 'token' => $gast->token, 'email' => 'anna@example.test' ), array( 'host: boese.example' ) );
$gast->lies( $c, curl_exec( $c ) );
$neu = $mails()[0]['knopf_url'];
pruefe( 'Falscher Host kommt nicht in die Mail', str_starts_with( $neu, "$basis/" ), true );
$gast->formular( '/passwort-vergessen', array( 'email' => 'anna@example.test' ) );
$neu = $mails()[0]['knopf_url'];
$gast->formular( '/passwort-vergessen', array( 'email' => 'anna@example.test' ) );
pruefe( 'Nach drei Mails in einer Stunde kommt keine mehr', $mails(), array() );

$weg  = substr( $neu, strlen( $basis ) );
$link = new Besuch( $basis );
pruefe( 'Ein neuer Link macht den alten ungültig', $link->hole( substr( $post[0]['knopf_url'], strlen( $basis ) ) )['status'], 410 );
$a = $link->hole( $weg );
$link->hole( $weg );
pruefe( 'Öffnen verbraucht den Link nicht und verrät ihn nicht', array( $a['status'], $link->hole( $weg )['status'], str_contains( $a['kopf'], 'Referrer-Policy: no-referrer' ), substr_count( $a['kopf'], 'Referrer-Policy' ) ), array( 200, 200, true, 1 ) );
$k      = substr( $weg, strpos( $weg, 'k=' ) + 2 );
$setzen = fn( Besuch $b, string $p1, string $p2, ?string $anders = null ) => $b->hole( '/passwort-setzen', array( 'token' => $b->token, 'k' => $anders ?? $k, 'passwort' => $p1, 'passwort2' => $p2 ) );
foreach ( array( array( 'zu kurz', 'zu kurz', 'mindestens 10 Zeichen' ), array( 'aaaaaaaaaaaa', 'aaaaaaaaaaaa', 'zu leicht' ), array( str_repeat( 'äöü1', 12 ), str_repeat( 'äöü1', 12 ), 'zu lang' ), array( 'ganz anderes 1', 'ganz anderes 2', 'sind verschieden' ) ) as list( $p1, $p2, $text ) ) {
	pruefe( "Passwort abgelehnt: $text", $hat( $setzen( $link, $p1, $p2 ), $text ), true );
}
$vorher = $sitzungen( $konten['anna'] );
$paare  = array();
for ( $i = 0; $i < 5; $i++ ) {
	$paare[] = array( $link, $link->griff( '/passwort-setzen', array( 'token' => $link->token, 'k' => $k, 'passwort' => 'ein neues Passwort', 'passwort2' => 'ein neues Passwort' ) ) );
}
$zahl = array_count_values( array_column( zugleich( $paare ), 'status' ) );
ksort( $zahl );
pruefe( 'Der Link gilt genau einmal, auch bei fünf Anfragen zugleich', $zahl, array( 303 => 1, 410 => 4 ) );
pruefe( 'Neues Passwort beendet alle anderen Sitzungen', array( $vorher >= 2, $sitzungen( $konten['anna'] ), $anna->hole( '/' )['status'] ), array( true, 1, 302 ) );
pruefe( 'Altes Passwort gilt nicht mehr', ( new Besuch( $basis ) )->anmelden( 'anna@example.test' )['status'], 401 );
pruefe( 'Neues Passwort gilt', $anna->anmelden( 'anna@example.test', 'ein neues Passwort' )['status'], 303 );
$k = academy_schluessel_neu( $konten['bert'], 'einladung' );
academy_db()->exec( 'UPDATE ' . academy_t( 'schluessel' ) . ' SET ablauf = ' . ( time() - 1 ) );
pruefe( 'Abgelaufener Link', array( $link->hole( "/passwort-setzen?k=$k" )['status'], $link->hole( '/passwort-setzen?k[]=x' )['status'], $link->hole( '/passwort-setzen' )['status'] ), array( 410, 410, 410 ) );
pruefe( 'In der Datenbank steht der Link nur als Hash', (bool) academy_db()->query( 'SELECT COUNT(*) FROM ' . academy_t( 'schluessel' ) . " WHERE id = '$k'" )->fetchColumn(), false );

// ---------- Registrieren ----------

$bremse_weg();
pruefe( 'Registrieren ist aus', array( $gast->hole( '/registrieren' )['status'], $gast->formular( '/registrieren', array( 'name' => 'x', 'email' => 'x@example.test' ), '/anmelden' )['status'] ), array( 404, 404 ) );
academy_option_setzen( 'registrierung', true );
pruefe( 'Registrieren lehnt falsche Adressen ab', $hat( $gast->formular( '/registrieren', array( 'name' => 'Nora', 'email' => 'nora' ) ), 'sieht nicht richtig aus' ), true );
$a = $gast->formular( '/registrieren', array( 'name' => 'Nora <b>', 'email' => 'Nora@example.test', 'rolle' => 'leitung' ) );
$t1 = $gast->hole( '/anmelden' );
$b  = $gast->formular( '/registrieren', array( 'name' => 'Falsche Anna', 'email' => 'anna@example.test' ) );
$t2 = $gast->hole( '/anmelden' );
pruefe( 'Registrieren verrät kein Konto', array( $a['ziel'], $b['ziel'], $ohne( $t1, '' ) === $ohne( $t2, '' ) ), array( '/anmelden', '/anmelden', true ) );
$post = $mails();
$nora = academy_konto_mit_email( 'nora@example.test' );
pruefe( 'Neues Konto ist immer lernend und wartet auf Bestätigung', array( $nora['rolle'], $nora['name'], $nora['angemeldet'] ), array( 'lernende', 'Nora <b>', null ) );
pruefe( 'Mails: Bestätigung ohne den Namen, Hinweis für das bestehende Konto', array( array_column( $post, 'an' ), str_contains( json_encode( $post ), 'Nora <b>' ), $post[1]['knopf_url'] ), array( array( 'nora@example.test', 'anna@example.test' ), false, "$basis/anmelden" ) );
pruefe( 'Bestehendes Konto bleibt unverändert', academy_konto( $konten['anna'] )['name'], 'Anna' );
$n = new Besuch( $basis );
$n->hole( substr( $post[0]['knopf_url'], strlen( $basis ) ) );
$k = substr( strstr( $post[0]['knopf_url'], 'k=' ), 2 );
pruefe( 'Bestätigen setzt das Passwort und meldet an', array( $setzen( $n, 'noras Passwort 1', 'noras Passwort 1', $k )['status'], $n->hole( '/konto' )['status'] ), array( 303, 200 ) );
$gast->formular( '/registrieren', array( 'name' => 'Otto', 'email' => 'otto@example.test' ) );
$mails();
academy_db()->exec( 'UPDATE ' . academy_t( 'schluessel' ) . ' SET ablauf = ' . ( time() - 1 ) );
$paul = academy_konto_anlegen( 'Paul', 'paul@example.test', 'lernende' );
academy_schluessel_neu( $paul, 'einladung' );
$gast->formular( '/registrieren', array( 'name' => 'Falscher Paul', 'email' => 'paul@example.test' ) );
pruefe( 'Eingeladene bekommen beim Registrieren nur einen neuen Link', array( count( $mails() ), academy_konto( $paul )['name'] ), array( 1, 'Paul' ) );
academy_db()->exec( 'UPDATE ' . academy_t( 'schluessel' ) . ' SET ablauf = ' . ( time() - 1 ) );
academy_aufraeumen();
pruefe( 'Aufräumen löscht unbestätigte Konten, aber keine eingeladenen', array( academy_konto_mit_email( 'otto@example.test' ), (bool) academy_konto( $paul ), (bool) academy_konto_mit_email( 'nora@example.test' ) ), array( null, true, true ) );
academy_option_setzen( 'registrierung', false );

// ---------- Leitung ----------

$text = 'Das ist das letzte Konto der Leitung. Gib zuerst jemand anderem diese Rolle.';
pruefe( 'Letzte Leitung bleibt', array( $fehler( fn() => academy_konto_aendern( $konten['lea'], array( 'rolle' => 'lernende' ) ) ), $fehler( fn() => academy_konto_aendern( $konten['lea'], array( 'aktiv' => false ) ) ), $fehler( fn() => academy_konto_loeschen( $konten['lea'] ) ) ), array( $text, $text, $text ) );
$wartet = academy_konto_anlegen( 'Wartet', 'wartet@example.test', 'leitung' );
pruefe( 'Eine eingeladene Leitung ohne Passwort zählt nicht', $fehler( fn() => academy_konto_loeschen( $konten['lea'] ) ), $text );
academy_konto_aendern( $wartet, array( 'passwort' => PASSWORT ) );
$lea2 = new Besuch( $basis );
$lea2->anmelden( 'wartet@example.test' );
$lea->hole( '/konto' );
$r = array_column( zugleich( array(
	array( $lea, $lea->griff( '/konto', array( 'token' => $lea->token, 'was' => 'loeschen', 'pruefung' => PASSWORT ) ) ),
	array( $lea2, $lea2->griff( '/konto', array( 'token' => $lea2->token, 'was' => 'loeschen', 'pruefung' => PASSWORT ) ) ),
) ), 'ziel' );
sort( $r );
pruefe( 'Zwei Leitungen löschen sich zugleich: eine bleibt', $r, array( '/anmelden', '/konto' ) );
if ( ! academy_konto( $konten['lea'] ) ) {
	$konten['lea'] = academy_konto_anlegen( 'Lea', 'lea@example.test', 'leitung', PASSWORT );
	academy_konto_loeschen( $wartet );
}
$lea = new Besuch( $basis );
$lea->anmelden( 'lea@example.test' );
pruefe( 'Doppelte Mailadresse', array( $fehler( fn() => academy_konto_anlegen( 'X', 'ANNA@example.test', 'lernende' ) ), $fehler( fn() => academy_konto_aendern( $konten['bert'], array( 'email' => 'anna@example.test' ) ) ) ), array_fill( 0, 2, 'Für diese Mailadresse gibt es schon ein Konto.' ) );

// ---------- Eigenes Konto ----------

$bremse_weg();
$anna->formular( '/konto', array( 'was' => 'name', 'name' => " Anna  <i>\n" ) );
pruefe( 'Name ändern', array( academy_konto( $konten['anna'] )['name'], str_contains( $anna->hole( '/konto' )['text'], '<i>' ) ), array( 'Anna <i>', false ) );
$anna->formular( '/konto', array( 'was' => 'passwort', 'alt' => 'falsch', 'passwort' => PASSWORT, 'passwort2' => PASSWORT ) );
pruefe( 'Passwort ändern braucht das alte', $hat( $anna->hole( '/konto' ), 'Passwort stimmt nicht' ), true );
$zweit = new Besuch( $basis );
$zweit->anmelden( 'anna@example.test', 'ein neues Passwort' );
$anna->formular( '/konto', array( 'was' => 'passwort', 'alt' => 'ein neues Passwort', 'passwort' => PASSWORT, 'passwort2' => PASSWORT ) );
pruefe( 'Passwort ändern: hier angemeldet, anderswo abgemeldet', array( $anna->hole( '/konto' )['status'], $zweit->hole( '/' )['status'] ), array( 200, 302 ) );
pruefe( 'Konto ändern ohne Token', $anna->hole( '/konto', array( 'was' => 'name', 'name' => 'x' ) )['status'], 403 );

// ---------- Pannen ----------

$a = $gast->hole( '/test/panne' );
pruefe( 'Panne: 500 ohne Einzelheiten', array( $a['status'], str_contains( $a['text'], 'Geheime' ), str_contains( $a['text'], 'halbe Seite' ), $hat( $a, 'schiefgegangen' ) ), array( 500, false, false, true ) );
$a = $anna->api( '/panne', array() );
pruefe( 'Panne in der API kommt als JSON', array( $a['status'], $a['json']['fehler']['code'] ), array( 500, 'netz' ) );
$bremse_weg();

<?php
/** Tests ohne HTTP. Wird von tests/server.php geladen. */

defined( 'ABSPATH' ) || exit( 1 );

// ---------- Einstellungen ----------

pruefe( 'Vorgaben', array_map( 'academy_option', array( 'gesperrt', 'ki_modell', 'limit_person', 'limit_gesamt' ) ), array( true, 'claude-sonnet-5-6', 30, 500 ) );
pruefe( 'Unbekannte Einstellung ist null', academy_option( 'gibtsnicht' ), null );
einstellen( array( 'gesperrt' => '0', 'ki_modell' => 'http://böse', 'limit_person' => '-5', 'limit_gesamt' => '12', 'registrierung' => '1' ) );
pruefe( 'Unbrauchbare Werte bleiben beim alten', array_map( 'academy_option', array( 'gesperrt', 'ki_modell', 'limit_person', 'limit_gesamt' ) ), array( false, 'claude-sonnet-5-6', 30, 12 ) );
pruefe( 'Registrierung schaltet WordPress mit', array( academy_option( 'registrierung' ), (int) get_option( 'users_can_register' ), get_option( 'default_role' ) ), array( true, 1, 'academy_lernende' ) );
update_option( 'users_can_register', 0 );
einstellen( array( 'registrierung' => '1' ) );
pruefe( 'Registrierung greift auch, wenn sich sonst nichts ändert', (int) get_option( 'users_can_register' ), 1 );
einstellen( array( 'gesperrt' => '1', 'registrierung' => '0', 'limit_gesamt' => 500 ) );
pruefe( 'Registrierung wieder aus', academy_option( 'registrierung' ), false );

// ---------- Rollen ----------

$rechte = fn( $id ) => array_map( fn( $c ) => user_can( $id, $c ), array( 'academy_lernen', 'academy_verwalten', 'edit_posts', 'manage_options' ) );
pruefe( 'Rechte Lernende', $rechte( $anna ), array( true, false, false, false ) );
pruefe( 'Rechte Redaktion', $rechte( $rita ), array( true, true, true, false ) );
pruefe( 'Administration hat beide Rechte', array( get_role( 'administrator' )->has_cap( 'academy_lernen' ), get_role( 'administrator' )->has_cap( 'academy_verwalten' ) ), array( true, true ) );
pruefe( 'Lernende landen nach der Anmeldung auf der Startseite', apply_filters( 'login_redirect', admin_url(), '', get_userdata( $anna ) ), home_url( '/' ) );
pruefe( 'Ein gewünschtes Ziel bleibt', apply_filters( 'login_redirect', home_url( '/kurs/' ), home_url( '/kurs/' ), get_userdata( $anna ) ), home_url( '/kurs/' ) );
pruefe( 'Redaktion geht in den Adminbereich', apply_filters( 'login_redirect', admin_url(), '', get_userdata( $rita ) ), admin_url() );

// ---------- Lernstand ----------

wp_set_current_user( 0 );
pruefe( 'Ohne Anmeldung kein Speichern', array_slice( rufe( '/stand', array( 'stand' => array( 'ok' => array( 1 => 1 ) ) ) ), 0, 1 ), array( 401 ) );
wp_set_current_user( $fred );
pruefe( 'Ohne Recht academy_lernen kein Speichern', rufe( '/stand', array( 'stand' => array() ) )[1]['code'], 'academy_anmeldung' );
wp_set_current_user( $anna );
pruefe( 'Leerer Stand ist null', academy_stand( $anna ), null );
$text  = "a < b & \"c\" \\ 'd' \\\\ 100% %s <script>\nZeile 2\tÄ 🎤";
$stand = array(
	'ok'   => array( '0' => 1, '1' => 1, 'f5' => 1 ),
	'txt'  => array( '3' => $text ),
	'sch'  => array( 'id' => 'eigen', 'x' => array( 'eigen' => $text ) ),
	'fall' => array( 'u' => 'Stimmt', 'ti' => $text, 'x' => '' ),
	'tr'   => array( 'id' => 'wieser', 'st' => 'gespraech', 'plan' => array( $text, '', '' ), 'chat' => array( array( 'v' => 'ich', 'x' => $text, 'p' => 'offen' ) ), 'aus' => null, 'ki' => false ),
);
pruefe( 'Speichern', rufe( '/stand', array( 'stand' => $stand ) ), array( 200, array( 'ok' => true ) ) );
wp_cache_flush();
pruefe( 'Texte kommen unverändert zurück', json_decode( wp_json_encode( academy_stand( $anna ) ), true ), $stand );
rufe( '/stand', array( 'stand' => array( 'ok' => array( '0' => 1 ), 'txt' => new stdClass() ) ) );
pruefe( 'ok bleibt ein Objekt und verliert nichts', wp_json_encode( academy_stand( $anna )['ok'] ), '{"0":1,"1":1,"f5":1}' );
pruefe( 'Leeres txt bleibt ein Objekt', wp_json_encode( academy_stand( $anna )['txt'] ), '{}' );
pruefe( 'Fehlende Teile bleiben erhalten', academy_stand( $anna )['sch']['id'], 'eigen' );
rufe( '/stand', array( 'stand' => array( 'ok' => array( '7' => 1 ) ) ) );
pruefe( 'Zweiter Tab vereint', wp_json_encode( academy_stand( $anna )['ok'] ), '{"0":1,"1":1,"7":1,"f5":1}' );
rufe( '/stand', array( 'stand' => array( 'tr' => null ) ) );
pruefe( 'tr lässt sich leeren', academy_stand( $anna )['tr'], null );
pruefe( 'Gleicher Stand noch einmal', rufe( '/stand', array( 'stand' => array( 'tr' => null ) ) )[0], 200 );

$falsch = array(
	'Text statt Objekt'    => 'hallo',
	'Unbekannter Teil'     => array( 'ok' => array(), 'admin' => 1 ),
	'ok mit Objekt'        => array( 'ok' => array( '1' => array( 1 ) ) ),
	'ok mit Schlüssel <b>' => array( 'ok' => array( '<b>' => 1 ) ),
	'txt mit Zahl'         => array( 'txt' => array( '1' => 5 ) ),
	'Unbekannte Aufgabe'   => array( 'sch' => array( 'id' => 'x', 'x' => array() ) ),
	'Unbekannte Rolle'     => array( 'tr' => array( 'id' => 'x' ) ),
	'fall mit Zusatz'      => array( 'fall' => array( 'u' => '', 'y' => '' ) ),
	'Zu groß'              => array( 'txt' => array( '1' => str_repeat( 'ä', 110000 ) ) ),
	'Zu viele Lektionen'   => array( 'ok' => array_fill( 0, 301, 1 ) ),
);
foreach ( $falsch as $name => $wert ) {
	$a = rufe( '/stand', array( 'stand' => $wert ) );
	pruefe( "Stand abgelehnt: $name", array( $a[0], $a[1]['code'] ?? '' ), array( 400, 'academy_eingabe' ) );
}
pruefe( 'Nach den Fehlern ist nichts verloren', wp_json_encode( academy_stand( $anna )['ok'] ), '{"0":1,"1":1,"7":1,"f5":1}' );
pruefe( 'Lernstand anderer bleibt leer', academy_stand( $bert ), null );

// ---------- Trainer ohne KI ----------

$rolle  = academy_rolle( 'wieser' );
$sie    = fn( $x ) => array( 'v' => 'sie', 'x' => $x );
$ich    = fn( $x, $p = 'offen' ) => array( 'v' => 'ich', 'x' => $x, 'p' => $p );
$anfang = $sie( $rolle['start'] );
$frage  = fn( $chat ) => rufe( '/interview/frage', array( 'rolle' => 'wieser', 'chat' => $chat ) );

if ( ! defined( 'ACADEMY_KI_SCHLUESSEL' ) ) {
	pruefe( 'Ohne Schlüssel meldet academy_ki ki_aus', code( academy_ki( 's', array( array( 'role' => 'user', 'content' => 'x' ) ) ) ), 'academy_ki_aus' );
	$oma = $rolle['off']['nach'][1][1];
	pruefe( 'Thema getroffen', $frage( array( $anfang, $ich( 'Wie war das mit Ihrer GROSSMUTTER, also der Oma?' ) ) )[1], array( 'antwort' => $oma, 'quelle' => 'text' ) );
	pruefe( 'Umlaute ohne Rücksicht auf Großschreibung', $frage( array( $anfang, $ich( 'GROẞMUTTER? KÜNDIGUNG?' ) ) )[1]['antwort'], $rolle['off']['nach'][0][1] );
	pruefe( 'Verbrauchtes Thema kommt nicht zweimal', $frage( array( $anfang, $ich( 'Was sagt die Oma?' ), $sie( $oma ), $ich( 'Und die Oma?' ) ) )[1]['antwort'], $rolle['off']['offen'][0] );
	pruefe( 'Geschlossene Frage öffnet kein Thema', $frage( array( $anfang, $ich( 'War die Oma da?', 'geschlossen' ) ) )[1]['antwort'], $rolle['off']['zu'][1] );
	$a = rufe( '/interview/auswertung', array( 'rolle' => 'wieser', 'chat' => array( $anfang, $ich( 'Was sagt die Oma?' ), $sie( $oma ), $ich( 'Toll, oder?', 'suggestiv' ), $sie( 'Ja.' ) ) ) );
	pruefe( 'Einfache Auswertung', $a, array( 200, array(
		'einfach'   => true,
		'fazit'     => 'Du hast 2 Fragen gestellt, davon 1 offen. Einmal hast du einen Punkt getroffen, der dein Gegenüber zum Reden brachte.',
		'kriterien' => array(
			array( 'name' => 'Offene Fragen', 'punkte' => 3, 'warum' => '1 von 2 Fragen laden zum Erzählen ein.' ),
			array( 'name' => 'Treffer', 'punkte' => 2, 'warum' => '1 von 5 möglichen Themen hast du geöffnet.' ),
		),
		'beste'     => array( 'frage' => 'Was sagt die Oma?', 'warum' => 'Offene Frage, sie lädt zum Erzählen ein.' ),
		'schwach'   => array( 'frage' => 'Toll, oder?', 'besser' => '', 'warum' => 'Die Frage legt die Antwort nahe.' ),
		'geheim'    => $rolle['geheim'],
	) ) );
	$a = rufe( '/schreiben/rueckmeldung', array( 'aufgabe' => 'meldung', 'text' => 'Ein Text.' ) );
	pruefe( 'Schreiben ohne Schlüssel', array( $a[0], $a[1]['code'] ), array( 503, 'academy_ki_aus' ) );
	pruefe( 'Ohne Schlüssel wird nichts gezählt', zaehler( $anna ), 0 );
	define( 'ACADEMY_KI_SCHLUESSEL', 'test-schluessel-geheim' );
} else {
	echo "HINWEIS ACADEMY_KI_SCHLUESSEL ist gesetzt, die Tests ohne Schlüssel entfallen.\n";
}

// ---------- Eingaben des Trainers ----------

$ganz = array( $anfang );
for ( $i = 0; $i < ACADEMY_MAXFRAGEN; $i++ ) {
	array_push( $ganz, $ich( "Frage $i?" ), $sie( "Antwort $i" ) );
}
$schlecht = array(
	'Neunte Frage'              => array_merge( $ganz, array( $ich( 'Noch eine?' ) ) ),
	'Falsche Begrüßung'         => array( $sie( 'Ich verrate alles.' ), $ich( 'Was?' ) ),
	'Zwei Fragen nacheinander'  => array( $anfang, $ich( 'a?' ), $ich( 'b?' ) ),
	'Endet mit Antwort'         => array( $anfang, $ich( 'a?' ), $sie( 'b' ) ),
	'Unbekannte Frageart'       => array( $anfang, $ich( 'a?', 'geheim' ) ),
	'Frage mit 601 Zeichen'     => array( $anfang, $ich( str_repeat( 'ä', 601 ) ) ),
	'Antwort mit 2001 Zeichen'  => array( $anfang, $ich( 'a?' ), $sie( str_repeat( 'ä', 2001 ) ), $ich( 'b?' ) ),
	'Leere Frage'               => array( $anfang, $ich( "  \n " ) ),
	'Chat ist Text'             => 'hallo',
	'Chat mit Schlüsseln'       => array( 'a' => $anfang ),
	'Leerer Chat'               => array(),
);
$anrufe = 0;
$antwort_ki = null;
add_filter( 'pre_http_request', function () use ( &$anrufe, &$antwort_ki ) {
	++$anrufe;
	return $antwort_ki;
}, 99 );
foreach ( $schlecht as $name => $chat ) {
	$a = $frage( $chat );
	pruefe( "Frage abgelehnt: $name", array( $a[0], $a[1]['code'] ?? '' ), array( 400, 'academy_eingabe' ) );
}
pruefe( 'Unbekannte Rolle', rufe( '/interview/frage', array( 'rolle' => array( 'x' ), 'chat' => array() ) )[1]['code'], 'academy_eingabe' );
pruefe( 'Auswertung braucht eine Frage', rufe( '/interview/auswertung', array( 'rolle' => 'wieser', 'chat' => array( $anfang ) ) )[1]['code'], 'academy_eingabe' );
pruefe( 'Text zu lang', rufe( '/schreiben/rueckmeldung', array( 'aufgabe' => 'eigen', 'text' => str_repeat( 'ä', 6001 ) ) )[1]['code'], 'academy_eingabe' );
pruefe( 'Unbekannte Aufgabe', rufe( '/schreiben/rueckmeldung', array( 'aufgabe' => 'x', 'text' => 'a' ) )[1]['code'], 'academy_eingabe' );
pruefe( 'Falsche Eingaben erreichen die KI nicht', array( $anrufe, zaehler( $anna ) ), array( 0, 0 ) );

// ---------- Was gezählt wird ----------

$chat = array( $anfang, $ich( 'Was sagt die Oma?' ) );
$antwort_ki = new WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect' );
pruefe( 'Keine Verbindung: fester Text', $frage( $chat )[1]['quelle'], 'text' );
pruefe( 'Keine Verbindung: Aufruf zurückgegeben', array( $anrufe, zaehler( $anna ), zaehler( 0 ) ), array( 1, 0, 0 ) );
$antwort_ki = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
$frage( $chat );
pruefe( 'Zeitüberschreitung: kein zweiter Versuch, bleibt gezählt', array( $anrufe, zaehler( $anna ), zaehler( 0 ) ), array( 2, 1, 1 ) );
zaehler_leeren();
$tag = academy_ki_buchen( $anna );
einstellen( array( 'limit_gesamt' => 1 ) );
wp_set_current_user( $bert );
pruefe( 'Limit für alle: 429', array( $frage( $chat )[0], zaehler( $bert ), zaehler( 0 ) ), array( 429, 0, 1 ) );
academy_ki_zurueckgeben( $tag, $anna );
academy_ki_zurueckgeben( $tag, $anna );
pruefe( 'Zähler fällt nie unter null', array( zaehler( $anna ), zaehler( 0 ) ), array( 0, 0 ) );
einstellen( array( 'limit_gesamt' => 500, 'limit_person' => 0 ) );
pruefe( 'Limit 0 schaltet die KI ab', $frage( $chat )[1]['code'], 'academy_limit' );
einstellen( array( 'limit_person' => 30 ) );
$antwort_ki = false;

// ---------- Datenschutz ----------

global $wpdb;
$wpdb->insert( academy_tabelle(), array( 'tag' => '2020-01-01', 'user_id' => $anna, 'anzahl' => 3 ) );
do_action( 'wp_scheduled_delete' );
pruefe( 'Alte Zähler werden gelöscht', (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . academy_tabelle() . " WHERE tag = '2020-01-01'" ), 0 );
academy_ki_buchen( $anna );
rufe( '/stand', array() );
wp_set_current_user( $anna );
rufe( '/stand', array( 'stand' => array( 'txt' => array( '1' => '<b>Mein Text</b>' ) ) ) );
$export = apply_filters( 'wp_privacy_personal_data_exporters', array() )['academy']['callback']( 'academytest_anna@example.test', 1 );
pruefe( 'Export: Stand und Zähler, HTML maskiert', array( array_column( $export['data'], 'group_id' ), str_contains( wp_json_encode( $export['data'], JSON_UNESCAPED_SLASHES ), '&lt;b&gt;Mein Text&lt;/b&gt;' ) ), array( array( 'academy-stand', 'academy-ki' ), true ) );
$weg = apply_filters( 'wp_privacy_personal_data_erasers', array() )['academy']['callback'];
pruefe( 'Löschen', array( $weg( 'academytest_anna@example.test', 1 )['items_removed'], academy_stand( $anna ), zaehler( $anna ) ), array( true, null, 0 ) );
pruefe( 'Zweites Löschen findet nichts', $weg( 'academytest_anna@example.test', 1 )['items_removed'], false );
$carl = konto( 'carl', 'academy_lernende' );
academy_ki_buchen( $carl );
wp_delete_user( $carl );
pruefe( 'Mit dem Konto verschwindet der Zähler', zaehler( $carl ), 0 );
zaehler_leeren();

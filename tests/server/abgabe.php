<?php
/** Tests für die Redaktionsschicht: einreichen, redigieren, Redaktionssitzung. Wird von tests/server.php geladen. */

isset( $web ) || exit;

$gruppe = array();
foreach ( array( 'anna', 'bert', 'rita', 'lea' ) as $name ) {
	$gruppe[ $name ] = new Besuch( $basis );
	$gruppe[ $name ]->anmelden( "$name@example.test" );
}
$wort   = fn( int $n ) => implode( ' ', array_fill( 0, $n, 'Wort' ) );
$satz   = 'In einer Umfrage waren 80 Prozent <b>dafür</b>.';
$daten  = fn( array $anders = array() ) => $anders + array( 'auftrag' => 'oberwaldbach', 'titel' => 'Titel & mehr', 'text' => "$satz " . $wort( 82 ), 'belege' => array( 'betrag' => '620.000 Euro', 'betrag_q' => 'budget', 'zeit' => 'am 9. Dezember', 'zeit_q' => 'interview', 'umfrage' => 'alle' ) );
$schick = fn( string $wer, array $anders = array() ) => $gruppe[ $wer ]->api( '/abgabe', $daten( $anders ) );
$ids    = fn( string $wer ) => academy_db()->query( 'SELECT a.id, MAX(f.id) AS fassung FROM ' . academy_t( 'abgaben' ) . ' a JOIN ' . academy_t( 'fassungen' ) . " f ON f.abgabe_id = a.id WHERE a.konto_id = {$konten[ $wer ]} GROUP BY a.id" )->fetch();
$tu     = function ( string $was, array $mehr = array(), string $wer = 'rita' ) use ( $gruppe, $ids ) {
	$i = $ids( 'anna' );
	return $gruppe[ $wer ]->formular( '/verwaltung/abgabe', $mehr + array( 'id' => $i['id'], 'fassung' => $i['fassung'], 'was' => $was ), "/verwaltung/abgabe?id=$i[id]" );
};
$stelle = fn( array $a ) => array( $a['status'], $a['json']['fehler']['text'] ?? $a['json']['zustand'] ?? '' );

pruefe( 'Abgabe ohne Anmeldung', $gast->api( '/abgabe', $daten() )['status'], 401 );
pruefe( 'App kennt den Auftrag, aber nicht die Lösungen', array( isset( academy_auftrag_oeffentlich()['fundstellen'] ), str_contains( $gruppe['anna']->hole( '/' )['text'], 'Zeitpunkt des Beschlusses' ) ), array( true, false ) );
foreach ( array(
	'unbekannter Auftrag' => array( 'auftrag' => 'x' ),
	'kein Titel'          => array( 'titel' => ' ' ),
	'zu kurz'             => array( 'text' => $wort( 60 ) ),
	'zu lang'             => array( 'text' => $wort( 140 ) ),
	'Text als Liste'      => array( 'text' => array( 'x' ) ),
	'keine Fundstelle'    => array( 'belege' => array( 'betrag' => '62.000' ) ),
) as $name => $anders ) {
	pruefe( "Abgelehnt: $name", $schick( 'anna', $anders )['status'], 400 );
}
pruefe( 'Abgelehntes hinterlässt keine Version', $ids( 'anna' ), false );

$paare = array();
for ( $i = 0; $i < 4; $i++ ) {
	$paare[] = array( $gruppe['anna'], $gruppe['anna']->griff( '/api/abgabe', json_encode( $daten() ), $gruppe['anna']->apikopf() ) );
}
$codes = array_column( zugleich( $paare ), 'status' );
sort( $codes );
pruefe( 'Vierfacher Klick ergibt eine Version', array( $codes, count( academy_abgabe_fuer( $konten['anna'] )['fassungen'] ) ), array( array( 200, 400, 400, 400 ), 1 ) );
$eins = academy_abgabe_fuer( $konten['anna'] );
pruefe( 'Eingereicht: Text unverändert', array( $eins['zustand'], $eins['fassungen'][0]['nummer'], $eins['fassungen'][0]['text'] ), array( 'eingereicht', 1, $daten()['text'] ) );

foreach ( array( '/verwaltung/abgaben', '/verwaltung/sitzung', '/verwaltung/abgabe?id=' . $ids( 'anna' )['id'] ) as $weg ) {
	pruefe( "Rechte für $weg", array( $gruppe['bert']->hole( $weg )['status'], $gruppe['rita']->hole( $weg )['status'], $gruppe['lea']->hole( $weg )['status'] ), array( 403, 200, 200 ) );
}
pruefe( 'Lernende können nichts entscheiden', array( $gruppe['bert']->hole( '/verwaltung/abgabe', array( 'token' => $gruppe['bert']->token, 'id' => $ids( 'anna' )['id'], 'fassung' => $ids( 'anna' )['fassung'], 'was' => 'frei' ) )['status'], academy_abgabe_fuer( $konten['anna'] )['zustand'] ), array( 403, 'eingereicht' ) );
pruefe( 'Unbekannte Abgabe', $gruppe['rita']->hole( '/verwaltung/abgabe?id=999999' )['status'], 404 );

pruefe( 'Zurück nur mit Kommentar', $tu( 'zurueck' )['status'], 400 );
pruefe( 'Zitat muss im Text stehen', $tu( 'kommentar', array( 'zitat' => 'steht nicht da', 'text' => 'Hm' ) )['status'], 400 );
pruefe( 'Kommentar speichern', $tu( 'kommentar', array( 'zitat' => "80  Prozent\n<b>dafür</b>", 'text' => 'Wer hat <i>tatsächlich</i> abgestimmt?' ) )['status'], 303 );
pruefe( 'Kommentar ist vor der Rückgabe nicht sichtbar', academy_abgabe_fuer( $konten['anna'] )['fassungen'][0]['kommentare'], array() );
$html = $gruppe['rita']->hole( '/verwaltung/abgabe?id=' . $ids( 'anna' )['id'] )['text'];
pruefe( 'Stelle ist markiert und maskiert', array( str_contains( $html, '<mark>80 Prozent &lt;b&gt;dafür&lt;/b&gt;<sup>1</sup></mark>' ), str_contains( $html, '<i>tatsächlich' ) ), array( true, false ) );
pruefe( 'Neue Version erst nach der Rückgabe', $schick( 'anna' )['status'], 400 );
$alt = $ids( 'anna' );
pruefe( 'Zur Überarbeitung', array( $tu( 'zurueck' )['status'], academy_abgabe_fuer( $konten['anna'] )['zustand'], count( academy_abgabe_fuer( $konten['anna'] )['fassungen'][0]['kommentare'] ) ), array( 303, 'ueberarbeitung', 1 ) );
pruefe( 'Danach kein weiterer Kommentar', $tu( 'kommentar', array( 'zitat' => 'Wort', 'text' => 'Hm' ) )['status'], 400 );
$a = $schick( 'anna', array( 'text' => 'In einer Story-Umfrage stimmten acht von zehn dafür. ' . $wort( 80 ), 'belege' => array( 'betrag' => '62 Tausend', 'betrag_q' => 'budget' ) ) );
pruefe( 'Version 2 lässt Version 1 und ihren Kommentar stehen', array( $a['status'], array_column( $a['json']['fassungen'], 'nummer' ), $a['json']['fassungen'][0]['text'], count( $a['json']['fassungen'][0]['kommentare'] ), $a['json']['fassungen'][1]['kommentare'] ), array( 200, array( 1, 2 ), $daten()['text'], 1, array() ) );
pruefe( 'Kommentar zur alten Version wird abgelehnt', $tu( 'kommentar', array( 'fassung' => $alt['fassung'], 'zitat' => 'Wort', 'text' => 'Hm' ) )['status'], 400 );
pruefe( 'Freigeben', array( $tu( 'frei' )['status'], academy_abgabe_fuer( $konten['anna'] )['zustand'], $schick( 'anna' )['status'] ), array( 303, 'freigegeben', 400 ) );

// Redaktionssitzung
$schick( 'bert' );
$zahl  = fn( array $b ) => academy_belege_zaehlen( $b + array( 'betrag' => '', 'betrag_q' => '', 'zeit' => '', 'zeit_q' => '', 'umfrage' => '' ) );
pruefe( 'Zählung: passt', $zahl( array( 'betrag' => 'rund 62 Tausend', 'betrag_q' => 'budget', 'zeit' => '09.12.', 'zeit_q' => 'interview', 'umfrage' => 'zehn' ) ), array( 'betrag' => true, 'zeitpunkt' => true, 'umfrage' => true ) );
pruefe( 'Zählung: braucht Hilfe', $zahl( array( 'betrag' => '62.000', 'betrag_q' => 'kommentar', 'zeit' => 'Oktober', 'zeit_q' => 'interview', 'umfrage' => 'alle' ) ), array( 'betrag' => false, 'zeitpunkt' => false, 'umfrage' => false ) );
pruefe( 'Zählung: keine Angabe', $zahl( array() ), array( 'betrag' => null, 'zeitpunkt' => null, 'umfrage' => null ) );
pruefe( 'Sitzung zählt die neueste Version', str_contains( $gruppe['rita']->hole( '/verwaltung/sitzung' )['text'], '1 von 2 mit offenen Fragen' ) );
$alle = array_map( 'strval', academy_db()->query( 'SELECT id FROM ' . academy_t( 'abgaben' ) . " WHERE zustand <> 'neu'" )->fetchAll( PDO::FETCH_COLUMN ) );
$gruppe['rita']->formular( '/verwaltung/sitzung', array( 'abgabe' => array( ...$alle, '999' ) ) );
$gewaehlt = fn() => (int) academy_db()->query( 'SELECT SUM(besprechen) FROM ' . academy_t( 'abgaben' ) )->fetchColumn();
pruefe( 'Höchstens zwei Überschriften', $gewaehlt(), 0 );
$gruppe['rita']->formular( '/verwaltung/sitzung', array( 'abgabe' => $alle ) );
$html = $gruppe['rita']->hole( '/verwaltung/sitzung' )['text'];
pruefe( 'Zwei Überschriften ohne Namen, mit Fundstelle', array( $gewaehlt(), str_contains( $html, 'Überschrift B' ), str_contains( $html, 'laufende Kosten im Jahr: 62.000 Euro' ), (bool) preg_match( '/\b(Anna|Bert)\b/', $html ) ), array( 2, true, true, false ) );
$i = $ids( 'anna' );
$tu( 'urteile', array( 'betrag' => 'hilfe', 'zeitpunkt' => '<x>', 'umfrage' => '' ) );
pruefe( 'Urteil der Redaktion geht vor', array( academy_belege_ergebnis( array_slice( academy_fassungen( (int) $i['id'] ), -1 )[0] )['betrag'], str_contains( $gruppe['rita']->hole( '/verwaltung/sitzung' )['text'], '2 von 2 mit offenen Fragen' ) ), array( false, true ) );

// Feste Antworten in der Schicht
$frag = fn( string $x, array $mehr = array() ) => $gruppe['bert']->api( '/interview/frage', $mehr + array( 'rolle' => 'brandner', 'chat' => array( array( 'v' => 'sie', 'x' => academy_rolle( 'brandner' )['start'] ), array( 'v' => 'ich', 'x' => $x, 'p' => 'genau' ) ) ) )['json'];
$fest = array( 'auftrag' => 'oberwaldbach' );
$a    = $frag( 'Wann ist die Entscheidung zur Schließung gefallen?', $fest );
$b    = $frag( 'An welchem Tag wurde der verbindliche Beschluss gefasst?', $fest );
pruefe( 'Zwei feste Wege im Interview, auch mit KI', array( $a['quelle'], str_contains( $a['antwort'], 'Oktober' ), str_contains( $a['antwort'], '9. Dezember' ), $b['quelle'], str_contains( $b['antwort'], '9. Dezember' ) ), array( 'fest', true, false, 'fest', true ) );
pruefe( 'Ohne Auftrag antwortet die KI', $frag( 'Wann ist die Entscheidung gefallen?' )['quelle'], 'ki' );
academy_db()->exec( 'DELETE FROM ' . academy_t( 'ki_zaehler' ) );

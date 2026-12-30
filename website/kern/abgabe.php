<?php
/** Redaktionsschicht: einreichen, redigieren, vergleichen, gemeinsam besprechen. */

defined( 'ACADEMY' ) || exit;

const ACADEMY_FASSUNGEN_MAX  = 20;
const ACADEMY_KOMMENTARE_MAX = 20;

academy_route( 'POST', '/api/abgabe', fn() => academy_api( 'academy_api_abgabe' ), 'lernen' );
academy_route( 'GET', '/verwaltung/abgaben', 'academy_abgaben_seite', 'verwalten' );
academy_route( 'GET', '/verwaltung/abgabe', 'academy_abgabe_seite', 'verwalten' );
academy_route( 'POST', '/verwaltung/abgabe', 'academy_abgabe_absenden', 'verwalten' );
academy_route( 'GET', '/verwaltung/sitzung', 'academy_sitzung_seite', 'verwalten' );
academy_route( 'POST', '/verwaltung/sitzung', 'academy_sitzung_absenden', 'verwalten' );

function academy_auftrag(): array {
	static $auftrag = null;
	return $auftrag ??= require ACADEMY_PFAD . 'daten/auftrag.php';
}

/** Der Auftrag ohne Lösungen. */
function academy_auftrag_oeffentlich(): array {
	return array_diff_key( academy_auftrag(), array( 'kriterien' => 1 ) );
}

function academy_zustaende(): array {
	return array(
		'eingereicht'    => 'Eingereicht',
		'ueberarbeitung' => 'Zur Überarbeitung',
		'freigegeben'    => 'Freigegeben',
	);
}

// ---------- Lesen ----------

/** Versionen einer Abgabe mit ihren Kommentaren, die älteste zuerst. */
function academy_fassungen( int $abgabe_id ): array {
	$q = academy_db()->prepare( 'SELECT id, nummer, titel, text, belege, urteile, erstellt FROM ' . academy_t( 'fassungen' ) . ' WHERE abgabe_id = ? ORDER BY nummer' );
	$q->execute( array( $abgabe_id ) );
	$fassungen = array();
	foreach ( $q->fetchAll() as $f ) {
		$f['belege']     = json_decode( $f['belege'], true ) ?: array();
		$f['urteile']    = json_decode( $f['urteile'], true ) ?: array();
		$f['kommentare'] = array();

		$fassungen[ $f['id'] ] = $f;
	}
	$q = academy_db()->prepare( 'SELECT k.fassung_id, k.zitat, k.text FROM ' . academy_t( 'kommentare' ) . ' k JOIN ' . academy_t( 'fassungen' ) . ' f ON f.id = k.fassung_id WHERE f.abgabe_id = ? ORDER BY k.id' );
	$q->execute( array( $abgabe_id ) );
	foreach ( $q->fetchAll() as $k ) {
		$fassungen[ $k['fassung_id'] ]['kommentare'][] = array( 'zitat' => $k['zitat'], 'text' => $k['text'] );
	}
	return array_values( $fassungen );
}

/** Die eigene Abgabe in der Form für die App oder null. Mit $alles auch Unfertiges der Redaktion, für die Auskunft über Daten. */
function academy_abgabe_fuer( int $konto_id, bool $alles = false ): ?array {
	$q = academy_db()->prepare( 'SELECT id, zustand FROM ' . academy_t( 'abgaben' ) . ' WHERE konto_id = ? AND auftrag = ?' );
	$q->execute( array( $konto_id, academy_auftrag()['id'] ) );
	$a = $q->fetch();
	if ( ! $a ) {
		return null;
	}
	$fassungen = academy_fassungen( (int) $a['id'] );
	if ( ! $alles && $fassungen && 'eingereicht' === $a['zustand'] ) {
		$fassungen[ array_key_last( $fassungen ) ]['kommentare'] = array(); // Die Redaktion schreibt noch.
	}
	return array(
		'zustand'   => $a['zustand'],
		'fassungen' => array_map(
			fn( $f ) => array( 'nummer' => (int) $f['nummer'], 'titel' => $f['titel'], 'text' => $f['text'], 'erstellt' => academy_datum( $f['erstellt'] ), 'kommentare' => $f['kommentare'] )
				+ ( $alles ? array( 'angaben' => $f['belege'], 'urteile' => $f['urteile'] ) : array() ),
			$fassungen
		),
	);
}

// ---------- Einreichen ----------

function academy_api_abgabe( array $anfrage ): array {
	if ( ( $anfrage['auftrag'] ?? null ) !== academy_auftrag()['id'] ) {
		throw academy_falsch( 'Diesen Auftrag gibt es nicht.' );
	}
	$titel = academy_text_pruefen( $anfrage['titel'] ?? null, 200 );
	$text  = academy_text_pruefen( $anfrage['text'] ?? null, ACADEMY_TEXT_MAX );
	if ( null === $titel ) {
		throw academy_falsch( 'Deine Meldung braucht einen Titel mit höchstens 200 Zeichen.' );
	}
	// Die App verlangt 80 bis 120. Der Server zählt Sonderfälle anders und lässt deshalb etwas Luft.
	$woerter = null === $text ? 0 : count( preg_split( '/\s+/u', $text ) );
	if ( $woerter < 70 || $woerter > 135 ) {
		throw academy_falsch( 'Deine Meldung soll 80 bis 120 Wörter haben.' );
	}
	$belege = academy_belege_pruefen( $anfrage['belege'] ?? null );
	$konto  = (int) academy_ich()['id'];
	academy_transaktion(
		function ( PDO $db ) use ( $konto, $titel, $text, $belege ) {
			$t = academy_t( 'abgaben' );
			// Erst die Zeile sichern, dann sperren: So entsteht auch bei einem Doppelklick nur eine Version.
			$db->prepare( "INSERT INTO $t (konto_id, auftrag, zustand, besprechen, erstellt, geaendert) VALUES (?, ?, 'neu', 0, ?, ?) ON DUPLICATE KEY UPDATE konto_id = VALUES(konto_id)" )
				->execute( array( $konto, academy_auftrag()['id'], academy_jetzt(), academy_jetzt() ) );
			$q = $db->prepare( "SELECT id, zustand FROM $t WHERE konto_id = ? AND auftrag = ? FOR UPDATE" );
			$q->execute( array( $konto, academy_auftrag()['id'] ) );
			$a = $q->fetch();
			if ( ! in_array( $a['zustand'], array( 'neu', 'ueberarbeitung' ), true ) ) {
				throw academy_falsch( 'eingereicht' === $a['zustand'] ? 'Deine Meldung liegt schon bei der Redaktion. Warte auf die Rückmeldung.' : 'Deine Meldung ist schon freigegeben.' );
			}
			$q = $db->prepare( 'SELECT COALESCE(MAX(nummer), 0) FROM ' . academy_t( 'fassungen' ) . ' WHERE abgabe_id = ?' );
			$q->execute( array( $a['id'] ) );
			$nummer = 1 + (int) $q->fetchColumn();
			if ( $nummer > ACADEMY_FASSUNGEN_MAX ) {
				throw academy_falsch( 'Mehr Versionen sind nicht möglich. Sprich mit der Redaktion.' );
			}
			$db->prepare( 'INSERT INTO ' . academy_t( 'fassungen' ) . " (abgabe_id, nummer, titel, text, belege, urteile, erstellt) VALUES (?, ?, ?, ?, ?, '{}', ?)" )
				->execute( array( $a['id'], $nummer, $titel, $text, json_encode( $belege, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR ), academy_jetzt() ) );
			$db->prepare( "UPDATE $t SET zustand = 'eingereicht', geaendert = ? WHERE id = ?" )->execute( array( academy_jetzt(), $a['id'] ) );
		}
	);
	return academy_abgabe_fuer( $konto );
}

/** Angaben zu Betrag, Zeitpunkt und Umfrage. Leer bedeutet: kommt im Text nicht vor. */
function academy_belege_pruefen( $belege ): array {
	$auftrag = academy_auftrag();
	$belege  = is_array( $belege ) ? $belege : array();
	$kurz    = fn( $name ) => academy_text_pruefen( $belege[ $name ] ?? null, 80 ) ?? '';
	$stelle  = fn( $name ) => is_string( $belege[ $name ] ?? null ) && isset( $auftrag['fundstellen'][ $belege[ $name ] ] ) ? $belege[ $name ] : '';
	$sauber  = array(
		'betrag'   => $kurz( 'betrag' ),
		'betrag_q' => $stelle( 'betrag_q' ),
		'zeit'     => $kurz( 'zeit' ),
		'zeit_q'   => $stelle( 'zeit_q' ),
		'umfrage'  => is_string( $belege['umfrage'] ?? null ) && isset( $auftrag['umfrage'][ $belege['umfrage'] ] ) ? $belege['umfrage'] : '',
	);
	foreach ( array( 'betrag' => 'Betrag', 'zeit' => 'Zeitpunkt' ) as $name => $wort ) {
		if ( '' !== $sauber[ $name ] && '' === $sauber[ "{$name}_q" ] ) {
			throw academy_falsch( "Woher weißt du das? Wähl zu deiner Angabe beim $wort die Fundstelle." );
		}
	}
	return $sauber;
}

/** „62.000 Euro“, „62 000,00“ und „62 Tausend“ werden zu 62000. */
function academy_betrag( string $text ): int {
	if ( ! preg_match( '/\d[\d.\s\x{00A0}\x{202F}\']*/u', $text, $m ) ) {
		return 0;
	}
	$zahl = (int) substr( preg_replace( '/\D/', '', $m[0] ), 0, 12 );
	return preg_match( '/tausend|tsd/iu', $text ) ? $zahl * 1000 : $zahl;
}

/** Zählt die Angaben von selbst: true passt, false braucht Hilfe, null kommt nicht vor. */
function academy_belege_zaehlen( array $b ): array {
	$k = academy_auftrag()['kriterien'];
	return array(
		'betrag'    => '' === $b['betrag'] ? null : (int) $k['betrag']['soll'] === academy_betrag( $b['betrag'] ) && $k['betrag']['stelle'] === $b['betrag_q'],
		'zeitpunkt' => '' === $b['zeit'] ? null : preg_match( $k['zeitpunkt']['soll'], $b['zeit'] ) && $k['zeitpunkt']['stelle'] === $b['zeit_q'],
		'umfrage'   => '' === $b['umfrage'] ? null : $k['umfrage']['soll'] === $b['umfrage'],
	);
}

/** Das Ergebnis je Kriterium. Ein Urteil der Redaktion geht vor, denn sie hat den Text gelesen. */
function academy_belege_ergebnis( array $fassung ): array {
	$ergebnis = academy_belege_zaehlen( $fassung['belege'] );
	foreach ( $ergebnis as $name => $wert ) {
		$urteil            = $fassung['urteile'][ $name ] ?? '';
		$ergebnis[ $name ] = match ( $urteil ) {
			'passt' => true,
			'hilfe' => false,
			default => $wert,
		};
	}
	return $ergebnis;
}

/** Was die Person angegeben hat, in Worten. */
function academy_beleg_worte( string $name, array $b ): string {
	$auftrag = academy_auftrag();
	if ( 'umfrage' === $name ) {
		return '' === $b['umfrage'] ? 'Keine Angabe' : $auftrag['umfrage'][ $b['umfrage'] ];
	}
	$feld = 'betrag' === $name ? 'betrag' : 'zeit';
	return '' === $b[ $feld ] ? 'Keine Angabe' : $b[ $feld ] . ', laut: ' . $auftrag['fundstellen'][ $b[ "{$feld}_q" ] ][0];
}

// ---------- Text mit Markierungen ----------

/** Sucht ein Zitat und verzeiht andere Abstände. Liefert array( Beginn, Länge ) in Bytes oder null. */
function academy_zitat_finden( string $text, string $zitat ): ?array {
	$muster = implode( '\s+', array_map( fn( $w ) => preg_quote( $w, '/' ), preg_split( '/\s+/u', trim( $zitat ), -1, PREG_SPLIT_NO_EMPTY ) ) );
	if ( '' === $muster || ! preg_match( "/$muster/u", $text, $m, PREG_OFFSET_CAPTURE ) ) {
		return null;
	}
	return array( $m[0][1], strlen( $m[0][0] ) );
}

/** Text als HTML, die Zitate der Kommentare sind markiert und nummeriert. */
function academy_text_markiert( string $text, array $kommentare ): string {
	$stellen = array();
	foreach ( $kommentare as $i => $k ) {
		$da = academy_zitat_finden( $text, $k['zitat'] );
		if ( $da ) {
			$stellen[] = array( $da[0], $da[0] + $da[1], $i + 1 );
		}
	}
	sort( $stellen );
	$html = '';
	$p    = 0;
	foreach ( $stellen as list( $a, $b, $n ) ) {
		// Überschneiden sich zwei Zitate, bleibt beim zweiten nur der Rest und die Nummer.
		$a     = max( $a, $p );
		$b     = max( $a, $b );
		$html .= e( substr( $text, $p, $a - $p ) ) . '<mark>' . e( substr( $text, $a, $b - $a ) ) . "<sup>$n</sup></mark>";
		$p     = $b;
	}
	return $html . e( substr( $text, $p ) );
}

function academy_fassung_html( array $f ): string {
	$liste = '';
	foreach ( $f['kommentare'] as $k ) {
		$liste .= '<li><q>' . e( $k['zitat'] ) . '</q><br>' . e( $k['text'] ) . '</li>';
	}
	return '<section class="k pad st" data-fassung="' . (int) $f['id'] . '"><p class="kick">Version ' . (int) $f['nummer'] . ' · ' . e( academy_datum( $f['erstellt'] ) ) . '</p>'
		. '<div class="fassung st"><h2>' . academy_text_markiert( $f['titel'], $f['kommentare'] ) . '</h2><p class="wortlaut">' . academy_text_markiert( $f['text'], $f['kommentare'] ) . '</p></div>'
		. ( $liste ? "<h3>Kommentare zu Version $f[nummer]</h3><ol class=\"kommentare\">$liste</ol>" : '' ) . '</section>';
}

// ---------- Seiten der Redaktion ----------

function academy_abgaben_seite(): void {
	$q = academy_db()->prepare(
		'SELECT a.id, a.zustand, a.geaendert, k.name, (SELECT MAX(nummer) FROM ' . academy_t( 'fassungen' ) . ' f WHERE f.abgabe_id = a.id) AS nummer
		FROM ' . academy_t( 'abgaben' ) . ' a JOIN ' . academy_t( 'konten' ) . " k ON k.id = a.konto_id WHERE a.auftrag = ? AND a.zustand <> 'neu'
		ORDER BY FIELD(a.zustand, 'eingereicht', 'ueberarbeitung', 'freigegeben'), a.geaendert LIMIT 500"
	);
	$q->execute( array( academy_auftrag()['id'] ) );
	$zeilen = '';
	foreach ( $q->fetchAll() as $a ) {
		$zeilen .= '<tr><th scope="row"><a href="' . e( academy_url( '/verwaltung/abgabe?id=' . (int) $a['id'] ) ) . '">' . e( $a['name'] ) . '</a></th><td>Version ' . (int) $a['nummer'] . '</td><td><span class="status '
			. ( array( 'eingereicht' => 'offen', 'freigegeben' => 'gut' )[ $a['zustand'] ] ?? '' ) . '">' . academy_zustaende()[ $a['zustand'] ] . '</span></td><td>' . e( academy_datum( $a['geaendert'] ) ) . '</td></tr>';
	}
	$html = '<section class="k pad st"><h2>' . e( academy_auftrag()['titel'] ) . '</h2>'
		. ( $zeilen
			? '<div class="rollt"><table class="tabelle"><thead><tr><th scope="col">Name</th><th scope="col">Version</th><th scope="col">Zustand</th><th scope="col">Zuletzt</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>'
			: '<p>Noch keine Abgaben. Sie erscheinen hier, sobald jemand die Redaktionsschicht abschließt.</p>' ) . '</section>';
	academy_verwaltung_rahmen( 'Abgaben', $html, '/verwaltung/abgaben' );
}

function academy_abgabe_laden( $id ): array {
	$q = academy_db()->prepare( 'SELECT a.id, a.zustand, k.name FROM ' . academy_t( 'abgaben' ) . ' a JOIN ' . academy_t( 'konten' ) . " k ON k.id = a.konto_id WHERE a.id = ? AND a.zustand <> 'neu'" );
	$q->execute( array( is_string( $id ) ? (int) $id : 0 ) );
	$a = $q->fetch();
	return $a ? $a : academy_fehlerseite( 404 );
}

function academy_abgabe_seite( ?string $id = null, array $eingabe = array(), int $status = 200 ): void {
	$a         = academy_abgabe_laden( $id ?? $_GET['id'] ?? null );
	$fassungen = academy_fassungen( (int) $a['id'] );
	$aktuell   = end( $fassungen );
	$html      = '<p><span class="status ' . ( 'freigegeben' === $a['zustand'] ? 'gut' : 'offen' ) . '">' . academy_zustaende()[ $a['zustand'] ] . '</span></p>';

	$spalten = array_map( 'academy_fassung_html', array_slice( $fassungen, -2 ) );
	$html   .= count( $spalten ) > 1 ? '<div class="zwei">' . implode( '', $spalten ) . '</div>' : $spalten[0];
	if ( count( $fassungen ) > 2 ) {
		$html .= '<details class="k pad"><summary>Ältere Versionen</summary><div class="st">' . implode( '', array_map( 'academy_fassung_html', array_slice( $fassungen, 0, -2 ) ) ) . '</div></details>';
	}

	$form = fn( string $was, string $felder, string $knopf, string $klasse = 'b' ) => academy_formular(
		'/verwaltung/abgabe',
		'<input type="hidden" name="id" value="' . (int) $a['id'] . '"><input type="hidden" name="fassung" value="' . (int) $aktuell['id'] . '"><input type="hidden" name="was" value="' . $was . '">' . $felder,
		$knopf,
		$klasse
	);
	if ( 'eingereicht' === $a['zustand'] ) {
		$html .= '<div class="zwei"><section class="k pad st"><h2>Kommentieren</h2><p>Markier oben eine Stelle in Version ' . (int) $aktuell['nummer'] . '. Sie erscheint dann hier.</p>'
			. $form(
				'kommentar',
				'<div class="feld"><label for="f-zitat">Stelle im Text</label><textarea id="f-zitat" name="zitat" rows="2" required maxlength="600">' . e( $eingabe['zitat'] ?? '' ) . '</textarea></div>'
				. '<div class="feld"><label for="f-text">Deine Frage oder dein Hinweis</label><textarea id="f-text" name="text" rows="3" required maxlength="1000" placeholder="Wer hat tatsächlich abgestimmt?">' . e( $eingabe['text'] ?? '' ) . '</textarea></div>',
				'Kommentar speichern'
			) . '</section><section class="k pad st"><h2>Wie geht es weiter?</h2>'
			. ( $aktuell['kommentare'] ? $form( 'zurueck', '<p>Die Person sieht deine Kommentare und kann eine neue Version einreichen.</p>', 'Zur Überarbeitung geben' ) : '<p>Zur Überarbeitung geht der Text, sobald mindestens ein Kommentar dabei ist.</p>' )
			. $form( 'frei', '<p>Die Meldung ist fertig. Danach sind keine Änderungen mehr möglich.</p>', 'Freigeben', 'b o' ) . '</section></div>';
	}

	$auto   = academy_belege_zaehlen( $aktuell['belege'] );
	$felder = '';
	foreach ( academy_auftrag()['kriterien'] as $name => $k ) {
		$zaehlt  = null === $auto[ $name ] ? 'keine Angabe' : ( $auto[ $name ] ? 'passt' : 'Unterstützung sinnvoll' );
		$felder .= '<div class="zwei"><div><h3>' . e( $k['name'] ) . '</h3><p>' . e( academy_beleg_worte( $name, $aktuell['belege'] ) ) . '</p><p class="klein mut">Fundstelle: ' . e( $k['hilfe'] ) . '</p></div>'
			. academy_auswahl( $name, 'Deine Einschätzung', array( '' => "Automatisch: $zaehlt", 'passt' => 'Passt', 'hilfe' => 'Unterstützung sinnvoll' ), $aktuell['urteile'][ $name ] ?? '' ) . '</div>';
	}
	$html .= '<section class="k pad st"><h2>Für die Redaktionssitzung</h2><p>Diese Angaben kamen mit Version ' . (int) $aktuell['nummer'] . '. Lies nach, ob der Text dazu passt, und ändere die Einschätzung, wenn nötig.</p>' . $form( 'urteile', $felder, 'Einschätzung speichern', 'b o' ) . '</section>'
		. '<p><a href="' . e( academy_url( '/verwaltung/abgaben' ) ) . '">Zurück zu allen Abgaben</a></p>';
	academy_verwaltung_rahmen( 'Meldung von ' . $a['name'], $html, '/verwaltung/abgaben', $status, array( 'redigieren.js' ) );
}

function academy_abgabe_absenden(): void {
	$id  = academy_feld( 'id' );
	$a   = academy_abgabe_laden( $id );
	$was = academy_feld( 'was' );
	try {
		$text = academy_transaktion(
			function ( PDO $db ) use ( $a, $was ) {
				$t = academy_t( 'abgaben' );
				$q = $db->prepare( "SELECT zustand FROM $t WHERE id = ? FOR UPDATE" );
				$q->execute( array( $a['id'] ) );
				$zustand   = $q->fetchColumn();
				$fassungen = academy_fassungen( (int) $a['id'] );
				$f         = end( $fassungen );
				if ( ! $f || (int) $f['id'] !== (int) academy_feld( 'fassung' ) ) {
					throw new AcademyFehler( 'Inzwischen gibt es eine neue Version. Lies zuerst diese.' );
				}
				if ( 'urteile' === $was ) {
					$urteile = array();
					foreach ( array_keys( academy_auftrag()['kriterien'] ) as $name ) {
						if ( in_array( academy_feld( $name ), array( 'passt', 'hilfe' ), true ) ) {
							$urteile[ $name ] = academy_feld( $name );
						}
					}
					$db->prepare( 'UPDATE ' . academy_t( 'fassungen' ) . ' SET urteile = ? WHERE id = ?' )->execute( array( json_encode( (object) $urteile ), $f['id'] ) );
					return 'Deine Einschätzung ist gespeichert.';
				}
				if ( 'eingereicht' !== $zustand ) {
					throw new AcademyFehler( 'Diese Meldung liegt gerade nicht bei der Redaktion.' );
				}
				if ( 'kommentar' === $was ) {
					$zitat = academy_text_pruefen( academy_feld( 'zitat' ), 600 );
					$text  = academy_text_pruefen( academy_feld( 'text' ), 1000 );
					if ( null === $zitat || null === $text ) {
						throw new AcademyFehler( 'Ein Kommentar braucht eine Stelle und einen Text.' );
					}
					if ( ! academy_zitat_finden( $f['titel'], $zitat ) && ! academy_zitat_finden( $f['text'], $zitat ) ) {
						throw new AcademyFehler( 'Diese Stelle steht so nicht in der aktuellen Version. Markier sie noch einmal.' );
					}
					if ( count( $f['kommentare'] ) >= ACADEMY_KOMMENTARE_MAX ) {
						throw new AcademyFehler( 'Mehr Kommentare zu einer Version sind nicht möglich.' );
					}
					$db->prepare( 'INSERT INTO ' . academy_t( 'kommentare' ) . ' (fassung_id, konto_id, zitat, text, erstellt) VALUES (?, ?, ?, ?, ?)' )
						->execute( array( $f['id'], academy_ich()['id'], $zitat, $text, academy_jetzt() ) );
					return 'Dein Kommentar ist gespeichert. Die Person sieht ihn, sobald du den Text zurückgibst.';
				}
				if ( 'zurueck' === $was && ! $f['kommentare'] ) {
					throw new AcademyFehler( 'Schreib zuerst mindestens einen Kommentar.' );
				}
				$neu = array( 'zurueck' => 'ueberarbeitung', 'frei' => 'freigegeben' )[ $was ] ?? throw new AcademyFehler( 'Diese Aktion gibt es nicht.' );
				$db->prepare( "UPDATE $t SET zustand = ?, geaendert = ? WHERE id = ?" )->execute( array( $neu, academy_jetzt(), $a['id'] ) );
				return 'frei' === $was ? 'Die Meldung ist freigegeben.' : 'Die Meldung ist zurück zur Überarbeitung.';
			}
		);
	} catch ( AcademyFehler $f ) {
		academy_meldung( $f->getMessage(), 'fehler' );
		academy_abgabe_seite( $id, array( 'zitat' => academy_feld( 'zitat' ), 'text' => academy_feld( 'text' ) ), 400 );
		return;
	}
	academy_meldung( $text );
	academy_weiter( '/verwaltung/abgabe?id=' . (int) $a['id'] );
}

// ---------- Redaktionssitzung ----------

/** Die neueste Version jeder Abgabe, ohne Namen. */
function academy_sitzung_fassungen(): array {
	$q = academy_db()->prepare(
		'SELECT a.id AS abgabe, a.besprechen, f.titel, f.text, f.belege, f.urteile FROM ' . academy_t( 'abgaben' ) . ' a
		JOIN ' . academy_t( 'fassungen' ) . ' f ON f.abgabe_id = a.id AND f.nummer = (SELECT MAX(n.nummer) FROM ' . academy_t( 'fassungen' ) . " n WHERE n.abgabe_id = a.id)
		WHERE a.auftrag = ? AND a.zustand <> 'neu' ORDER BY f.titel, a.id LIMIT 500"
	);
	$q->execute( array( academy_auftrag()['id'] ) );
	return array_map(
		function ( $f ) {
			$f['belege']  = json_decode( $f['belege'], true );
			$f['urteile'] = json_decode( $f['urteile'], true ) ?: array();
			return $f;
		},
		$q->fetchAll()
	);
}

function academy_sitzung_seite(): void {
	$fassungen = academy_sitzung_fassungen();
	if ( ! $fassungen ) {
		academy_verwaltung_rahmen( 'Redaktionssitzung', '<section class="k pad"><p>Noch keine Abgaben. Sobald Meldungen da sind, siehst du hier, wobei die Redaktion unterstützen kann.</p></section>', '/verwaltung/sitzung' );
		return;
	}
	$kriterien = academy_auftrag()['kriterien'];
	$zahlen    = array();
	foreach ( array_keys( $kriterien ) as $name ) {
		$werte           = array_map( fn( $f ) => academy_belege_ergebnis( $f )[ $name ], $fassungen );
		$zahlen[ $name ] = array( 'hilfe' => count( array_keys( $werte, false, true ) ), 'von' => count( array_filter( $werte, fn( $w ) => null !== $w ) ) );
	}
	uasort( $zahlen, fn( $a, $b ) => $b['hilfe'] <=> $a['hilfe'] );
	$balken = '';
	foreach ( $zahlen as $name => $z ) {
		$ohne    = count( $fassungen ) - $z['von'];
		$balken .= '<div><p><b>' . e( $kriterien[ $name ]['name'] ) . ':</b> ' . ( $z['von'] ? "{$z['hilfe']} von {$z['von']} mit offenen Fragen" : 'Niemand hat etwas angegeben' ) . ( $ohne && $z['von'] ? ", $ohne ohne Angabe" : '' )
			. '</p><div class="bar" aria-hidden="true"><i style="width:' . ( $z['von'] ? round( 100 * $z['hilfe'] / $z['von'] ) : 0 ) . '%"></i></div></div>';
	}
	$html = '<section class="k pad st"><h2>Wobei die Redaktion unterstützen kann</h2>' . $balken . '<p class="klein mut">Gezählt wird die neueste Version jeder Person. Was die Redaktion einschätzt, geht vor. Es geht um gemeinsame Fragen, Noten gibt es keine.</p></section>';

	$buchstabe = 'A';
	foreach ( array_filter( $fassungen, fn( $f ) => $f['besprechen'] ) as $f ) {
		$ergebnis = academy_belege_ergebnis( $f );
		// Zuerst zeigen, was Hilfe braucht.
		$namen  = array_keys( $kriterien );
		usort( $namen, fn( $a, $b ) => ( false === $ergebnis[ $b ] ) <=> ( false === $ergebnis[ $a ] ) );
		$paare  = '';
		foreach ( $namen as $name ) {
			if ( null === $ergebnis[ $name ] ) {
				continue;
			}
			$k      = $kriterien[ $name ];
			$paare .= '<div class="zwei paar"><div><p class="kick">' . e( $k['name'] ) . '</p><p>' . e( academy_beleg_worte( $name, $f['belege'] ) ) . '</p><p><span class="status ' . ( $ergebnis[ $name ] ? 'gut">Passt' : 'offen">Besprechen' ) . '</span></p></div>'
				. '<div><p class="kick">Fundstelle: ' . e( academy_auftrag()['fundstellen'][ $k['stelle'] ][0] ) . '</p><p>' . e( $k['hilfe'] ) . '</p></div></div>';
		}
		$html .= '<section class="k pad st"><p class="kick">Überschrift ' . $buchstabe++ . '</p><h2 class="gross">' . e( $f['titel'] ) . '</h2>' . ( $paare ?: '<p>Zu dieser Meldung gibt es keine Angaben mit Fundstelle.</p>' )
			. '<details><summary>Ganzer Text</summary><p class="wortlaut">' . e( $f['text'] ) . '</p></details></section>';
	}

	$wahl = '';
	foreach ( $fassungen as $f ) {
		$wahl .= '<div class="feld"><label><input type="checkbox" name="abgabe[]" value="' . (int) $f['abgabe'] . '"' . ( $f['besprechen'] ? ' checked' : '' ) . '> ' . e( $f['titel'] ) . '</label></div>';
	}
	$html .= '<section class="k pad st"><h2>Zwei Überschriften auswählen</h2><p>Sie erscheinen oben ohne Namen. Achte darauf, dass der Text selbst niemanden verrät.</p>' . academy_formular( '/verwaltung/sitzung', $wahl, 'Auswahl zeigen' ) . '</section>';
	academy_verwaltung_rahmen( 'Redaktionssitzung', $html, '/verwaltung/sitzung' );
}

function academy_sitzung_absenden(): void {
	$ids = is_array( $_POST['abgabe'] ?? null ) ? array_unique( array_map( 'intval', array_filter( $_POST['abgabe'], 'is_string' ) ) ) : array();
	if ( count( $ids ) > 2 ) {
		academy_meldung( 'Wähl höchstens zwei Überschriften.', 'fehler' );
		academy_weiter( '/verwaltung/sitzung' );
	}
	academy_transaktion(
		function ( PDO $db ) use ( $ids ) {
			$t = academy_t( 'abgaben' );
			$db->prepare( "UPDATE $t SET besprechen = 0 WHERE auftrag = ?" )->execute( array( academy_auftrag()['id'] ) );
			foreach ( $ids as $id ) {
				$db->prepare( "UPDATE $t SET besprechen = 1 WHERE auftrag = ? AND id = ? AND zustand <> 'neu'" )->execute( array( academy_auftrag()['id'], $id ) );
			}
		}
	);
	academy_weiter( '/verwaltung/sitzung' );
}

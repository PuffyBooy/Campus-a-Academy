<?php
/** Auskunft über gespeicherte Daten, Aufräumen, Textvorschlag für die Datenschutzseite. */

defined( 'ACADEMY' ) || exit;

/** Alles, was über ein Konto gespeichert ist. */
function academy_daten_export( int $konto_id ): array {
	$konto = academy_konto( $konto_id );
	if ( ! $konto ) {
		return array();
	}
	$q = academy_db()->prepare( 'SELECT tag, anzahl FROM ' . academy_t( 'ki_zaehler' ) . ' WHERE konto_id = ? AND anzahl > 0 ORDER BY tag' );
	$q->execute( array( $konto_id ) );
	$zaehler = $q->fetchAll();
	$q       = academy_db()->prepare( 'SELECT erstellt, gesehen FROM ' . academy_t( 'sitzungen' ) . ' WHERE konto_id = ? ORDER BY erstellt' );
	$q->execute( array( $konto_id ) );
	return array(
		'konto'       => $konto,
		'lernstand'   => academy_stand( $konto_id ),
		'abgabe'      => academy_abgabe_fuer( $konto_id, true ),
		'ki_aufrufe'  => $zaehler,
		'anmeldungen' => array_map( fn( $s ) => array( 'seit' => date( 'c', (int) $s['erstellt'] ), 'zuletzt' => date( 'c', (int) $s['gesehen'] ) ), $q->fetchAll() ),
	);
}

/** Löscht, was nicht mehr gebraucht wird. Läuft einmal am Tag nach der ersten Anfrage. */
function academy_aufraeumen(): void {
	academy_option_setzen( 'aufgeraeumt', date( 'Y-m-d' ) );
	$db = academy_db();
	$db->prepare( 'DELETE FROM ' . academy_t( 'ki_zaehler' ) . ' WHERE tag < ?' )->execute( array( date( 'Y-m-d', time() - 30 * 86400 ) ) );
	$db->prepare( 'DELETE FROM ' . academy_t( 'sitzungen' ) . ' WHERE gesehen < ? OR erstellt < ?' )->execute( array( time() - ACADEMY_SITZUNG_RUHE, time() - ACADEMY_SITZUNG_MAX ) );
	$db->prepare( 'DELETE FROM ' . academy_t( 'bremse' ) . ' WHERE ablauf < ?' )->execute( array( time() ) );
	// Selbst angelegte Konten, die niemand bestätigt hat. Eingeladene bleiben.
	$db->prepare(
		'DELETE k FROM ' . academy_t( 'konten' ) . ' k JOIN ' . academy_t( 'schluessel' ) . " s ON s.konto_id = k.id AND s.art = 'registrierung'
		WHERE s.ablauf < ? AND k.passwort IS NULL AND k.angemeldet IS NULL AND k.eingeladen IS NULL"
	)->execute( array( time() ) );
	$db->prepare( 'DELETE FROM ' . academy_t( 'schluessel' ) . ' WHERE ablauf < ?' )->execute( array( time() ) );
}

/** Vorschlag für die Datenschutzseite als Klartext mit Absätzen. */
function academy_datenschutz_vorschlag(): string {
	return 'Verantwortlich für diese Website ist: [Name, Anschrift, Mailadresse]

Rechtsgrundlage für die Verarbeitung ist: [bitte ergänzen und prüfen lassen]

Dein Konto
Wir speichern deinen Namen, deine Mailadresse, dein verschlüsselt abgelegtes Passwort und wann du dich zuletzt angemeldet hast. Unter „Dein Konto“ kannst du alle Daten herunterladen oder das Konto löschen. Dann verschwinden auch dein Lernstand und deine Texte.

Lernstand
Wir speichern, welche Lektionen du erledigt hast, deine Texte aus den Übungen und dein letztes Übungsinterview. So kannst du später weitermachen.

Abgaben in der Redaktionsschicht
Reichst du eine Meldung ein, sehen Redaktion und Leitung deinen Namen, jede eingereichte Fassung und deine Angaben zu den Quellen. In der Redaktionssitzung kann deine Überschrift samt Text ohne deinen Namen gezeigt werden.

Künstliche Intelligenz
Ist die KI eingeschaltet, gehen deine Fragen und das Gespräch aus dem Interview-Trainer an das Unternehmen Anthropic, Anbieter der KI Claude. Das gilt auch für Texte und Protokolle, für die du im Schreibtrainer eine Rückmeldung der KI anforderst. Dabei können Daten in den USA verarbeitet werden. Deinen Namen, deine Mailadresse und dein Konto senden wir nicht mit. Schreib deshalb keine privaten Angaben über dich oder andere in die Übungen. Wie lange Anthropic die Texte aufbewahrt, steht in den Bedingungen von Anthropic.

Ist die KI ausgeschaltet, gehen keine Texte an Anthropic. Der Interview-Trainer antwortet dann mit festen Texten.

Wir zählen, wie oft du die KI pro Tag nutzt, damit wir ein Tageslimit einhalten können. Diese Zahlen löschen wir nach etwa 30 Tagen.

Cookies
Wir setzen nur Cookies, die für Anmeldung, Formulare und Meldungen nötig sind. Das Cookie der Anmeldung bleibt bis zu 14 Tage nach deinem letzten Besuch.

Schutz vor Angriffen
Bei der Anmeldung merken wir uns deine IP-Adresse kurz in verschlüsselter Form, damit niemand Passwörter durchprobieren kann. Diese Angaben löschen wir nach ein bis zwei Tagen. Unser Webspace führt eigene Protokolle: [Anbieter und Dauer ergänzen]

Videos
Videos kommen von YouTube, einem Dienst von Google. Startest du ein Video, erfährt Google deine IP-Adresse.

Deine Rechte
Du kannst Auskunft, Berichtigung, Löschung und Einschränkung verlangen, der Verarbeitung widersprechen und dich bei der Datenschutzbehörde beschweren.';
}

<?php
/**
 * Der Auftrag der Redaktionsschicht. Ort, Personen und Unterlagen sind erfunden.
 * Er verbindet über seine id den Fall „Fakten prüfen“, das Interview (rolle) und die Schreibaufgabe (aufgabe).
 * Nur am Server: soll und hilfe dürfen nicht an den Browser gehen, sonst wäre die Auswertung wertlos.
 */
defined( 'ACADEMY' ) || exit;

return array(
	'id'          => 'oberwaldbach',
	'rolle'       => 'brandner',
	'aufgabe'     => 'schicht',
	'titel'       => 'Schließt das Jugendzentrum wirklich heute?',
	'text'        => 'Auf Instagram heißt es, das Haus sei schon zu und koste die Gemeinde 620.000 Euro im Jahr. Prüfe den Beitrag, befrage die Bürgermeisterin und schreib für junge Leser*innen eine Meldung mit Titel und 80 bis 120 Wörtern.',
	'fundstellen' => array(
		'kommentar'  => array( 'Kommentar unter dem Beitrag', '„Stimmt alles, mein Cousin wohnt dort.“' ),
		'budget'     => array( 'Budget der Gemeinde', 'Jugendzentrum, laufende Kosten im Jahr: 62.000 Euro' ),
		'leiterin'   => array( 'Telefonat mit der Leiterin', '„Wir haben bis 31. Dezember offen. Jede Woche kommen rund 80 Jugendliche.“' ),
		'aussendung' => array( 'Aussendung der Gemeinde', '„Aus Spargründen schließt das Jugendzentrum mit Jahresende.“' ),
		'umfrage'    => array( 'Story-Umfrage von Oberwaldbach Aktuell', '„Soll das Jugendzentrum bleiben?“ 10 Stimmen: acht Ja, zwei Nein' ),
		'interview'  => array( 'Interview mit Helga Brandner', 'Dein eigenes Gesprächsprotokoll' ),
	),
	'umfrage'     => array(
		'zehn'  => 'Zehn Menschen haben freiwillig mitgestimmt.',
		'gruppe' => 'Eine ausgewogene Auswahl der Jugendlichen wurde befragt.',
		'alle'  => 'Alle Jugendlichen im Ort wurden befragt.',
	),
	'kriterien'   => array(
		'betrag'    => array(
			'name'  => 'Betrag',
			'soll'  => '62000',
			'stelle' => 'budget',
			'hilfe' => 'Jugendzentrum, laufende Kosten im Jahr: 62.000 Euro',
		),
		'zeitpunkt' => array(
			'name'  => 'Zeitpunkt des Beschlusses',
			'soll'  => '/\b0?9\.?\s*(dezember|dez\b|12\b)/iu',
			'stelle' => 'interview',
			'hilfe' => '„Den Beschluss hat der Gemeinderat am 9. Dezember gefasst. Im Oktober haben wir nur darüber gesprochen.“',
		),
		'umfrage'   => array(
			'name'  => 'Einordnung der Umfrage',
			'soll'  => 'zehn',
			'stelle' => 'umfrage',
			'hilfe' => '„Soll das Jugendzentrum bleiben?“ 10 Stimmen: acht Ja, zwei Nein',
		),
	),
);

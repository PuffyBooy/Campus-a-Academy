<?php
/** Aufgaben des Schreibtrainers. akte null bedeutet: das Protokoll aus dem Interview-Trainer. */
defined( 'ABSPATH' ) || defined( 'ACADEMY_DEMO_BAU' ) || exit;

return array(
	array(
		'id' => 'meldung',
		'titel' => 'Eine Meldung schreiben',
		'lang' => '60 bis 100 Wörter',
		'text' => 'Mach aus der Akte eine kurze Meldung. Das Wichtigste steht im ersten Satz.',
		'akte' => array(
			'Oberwaldbach sperrt mit Jahresende sein einziges Jugendzentrum.',
			'Es kostet 62.000 Euro im Jahr, rund 80 Jugendliche nützen es jede Woche.',
			'Die Gemeinde baut 40 Parkplätze um 180.000 Euro.',
			'Bürgermeisterin Helga Brandner: „Unsere Jugend liegt mir am Herzen.“',
		),
		'v' => array(
			1,
			8,
		),
	),
	array(
		'id' => 'vorspann',
		'titel' => 'Einen Vorspann schreiben',
		'lang' => 'Höchstens 40 Wörter',
		'text' => 'Mach neugierig, ohne die Geschichte zu verraten.',
		'akte' => array(
			'Skispringer Tobias Wieser, 19, gewann sein erstes Weltcupspringen.',
			'Ein Jahr davor riss sein Kreuzband.',
			'Im Februar hatte er die Kündigung an den Verband schon geschrieben.',
			'Seine Großmutter überredete ihn zu einem letzten Sprung.',
		),
		'v' => array(
			8,
			7,
		),
	),
	array(
		'id' => 'interview',
		'titel' => 'Aus dem Interview einen Text machen',
		'lang' => '100 bis 200 Wörter',
		'text' => 'Nimm das Protokoll aus dem Interview-Trainer. Such die stärkste Aussage und beginne mit ihr.',
		'akte' => null,
		'v' => array(
			1,
			2,
		),
	),
	array(
		'id' => 'eigen',
		'titel' => 'Eigener Text',
		'lang' => 'Bis 600 Wörter',
		'text' => 'Füg deinen eigenen Beitrag ein, bevor du ihn an die Redaktion schickst.',
		'akte' => array(),
		'v' => array(
			10,
			11,
		),
	),
);

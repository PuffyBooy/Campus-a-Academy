<?php
/** Tabellen und ihre Versionen. */

defined( 'ACADEMY' ) || exit;

const ACADEMY_SCHEMA = 2;

/** Legt fehlende Tabellen an und bringt ältere auf den neuesten Stand. Mehrfaches Ausführen schadet nicht. */
function academy_schema_anlegen(): void {
	$t   = 'academy_t';
	$art = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
	$db  = academy_db();
	$db->exec( "CREATE TABLE IF NOT EXISTS {$t( 'optionen' )} (
		name VARCHAR(40) NOT NULL PRIMARY KEY,
		wert MEDIUMTEXT NOT NULL
	) $art" );
	// utf8mb4_bin: Sonst wäre müller@ dasselbe wie muller@ und ein Link ginge an fremde Leute.
	$db->exec( "CREATE TABLE IF NOT EXISTS {$t( 'konten' )} (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
		name VARCHAR(100) NOT NULL,
		email VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
		passwort VARCHAR(255) NULL,
		rolle VARCHAR(20) NOT NULL,
		aktiv TINYINT UNSIGNED NOT NULL DEFAULT 1,
		erstellt DATETIME NOT NULL,
		eingeladen DATETIME NULL,
		angemeldet DATETIME NULL,
		UNIQUE KEY email (email)
	) $art" );
	// Nur Hashes: Wer die Datenbank liest, kann sich damit nicht anmelden.
	$db->exec( "CREATE TABLE IF NOT EXISTS {$t( 'sitzungen' )} (
		id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
		konto_id INT UNSIGNED NOT NULL,
		erstellt INT UNSIGNED NOT NULL,
		gesehen INT UNSIGNED NOT NULL,
		KEY gesehen (gesehen),
		FOREIGN KEY (konto_id) REFERENCES {$t( 'konten' )} (id) ON DELETE CASCADE
	) $art" );
	$db->exec( "CREATE TABLE IF NOT EXISTS {$t( 'schluessel' )} (
		id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
		konto_id INT UNSIGNED NOT NULL,
		art VARCHAR(20) NOT NULL,
		ablauf INT UNSIGNED NOT NULL,
		FOREIGN KEY (konto_id) REFERENCES {$t( 'konten' )} (id) ON DELETE CASCADE
	) $art" );
	$db->exec( "CREATE TABLE IF NOT EXISTS {$t( 'staende' )} (
		konto_id INT UNSIGNED NOT NULL PRIMARY KEY,
		stand MEDIUMTEXT NOT NULL,
		geaendert DATETIME NOT NULL,
		FOREIGN KEY (konto_id) REFERENCES {$t( 'konten' )} (id) ON DELETE CASCADE
	) $art" );
	// Seit Version 2: Abgaben der Redaktionsschicht. Eine Fassung ändert sich nach dem Einreichen nie.
	$db->exec( "CREATE TABLE IF NOT EXISTS {$t( 'abgaben' )} (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
		konto_id INT UNSIGNED NOT NULL,
		auftrag VARCHAR(40) NOT NULL,
		zustand VARCHAR(20) NOT NULL,
		besprechen TINYINT UNSIGNED NOT NULL DEFAULT 0,
		erstellt DATETIME NOT NULL,
		geaendert DATETIME NOT NULL,
		UNIQUE KEY konto_auftrag (konto_id, auftrag),
		FOREIGN KEY (konto_id) REFERENCES {$t( 'konten' )} (id) ON DELETE CASCADE
	) $art" );
	$db->exec( "CREATE TABLE IF NOT EXISTS {$t( 'fassungen' )} (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
		abgabe_id INT UNSIGNED NOT NULL,
		nummer SMALLINT UNSIGNED NOT NULL,
		titel VARCHAR(200) NOT NULL,
		text TEXT NOT NULL,
		belege TEXT NOT NULL,
		urteile TEXT NOT NULL,
		erstellt DATETIME NOT NULL,
		UNIQUE KEY abgabe_nummer (abgabe_id, nummer),
		FOREIGN KEY (abgabe_id) REFERENCES {$t( 'abgaben' )} (id) ON DELETE CASCADE
	) $art" );
	$db->exec( "CREATE TABLE IF NOT EXISTS {$t( 'kommentare' )} (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
		fassung_id INT UNSIGNED NOT NULL,
		konto_id INT UNSIGNED NULL,
		zitat VARCHAR(600) NOT NULL,
		text VARCHAR(1000) NOT NULL,
		erstellt DATETIME NOT NULL,
		FOREIGN KEY (fassung_id) REFERENCES {$t( 'fassungen' )} (id) ON DELETE CASCADE,
		FOREIGN KEY (konto_id) REFERENCES {$t( 'konten' )} (id) ON DELETE SET NULL
	) $art" );
	// konto_id 0 ist die Summe aller, deshalb ohne Verweis auf konten.
	$db->exec( "CREATE TABLE IF NOT EXISTS {$t( 'ki_zaehler' )} (
		tag DATE NOT NULL,
		konto_id INT UNSIGNED NOT NULL,
		anzahl INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (tag, konto_id),
		KEY konto_id (konto_id)
	) $art" );
	$db->exec( "CREATE TABLE IF NOT EXISTS {$t( 'bremse' )} (
		id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
		anzahl INT UNSIGNED NOT NULL,
		ablauf INT UNSIGNED NOT NULL,
		KEY ablauf (ablauf)
	) $art" );

	academy_optionen( true );
	// Geänderte Spalten: if ( academy_option( 'schema' ) < 3 ) { ALTER TABLE … }
	academy_option_setzen( 'schema', ACADEMY_SCHEMA );
}

/** Bringt die Datenbank nach dem Hochladen einer neuen Version von selbst auf den neuesten Stand. */
function academy_schema_pruefen(): void {
	try {
		if ( academy_option( 'schema' ) >= ACADEMY_SCHEMA ) {
			return;
		}
	} catch ( PDOException $f ) {
		if ( '42S02' !== $f->getCode() ) { // Tabelle fehlt
			throw $f;
		}
	}
	academy_schema_anlegen();
}

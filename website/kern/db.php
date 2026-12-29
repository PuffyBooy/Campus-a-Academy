<?php
/** Verbindung zur Datenbank. */

defined( 'ACADEMY' ) || exit;

/** Hält die Verbindung. academy_db_zu() leert den Platz. */
function &academy_db_platz(): ?PDO {
	static $pdo = null;
	return $pdo;
}

function academy_db(): PDO {
	$pdo = &academy_db_platz();
	if ( ! $pdo ) {
		$host = (string) academy_config( 'db.host', 'localhost' );
		$dsn  = academy_config( 'db.dsn' );
		if ( ! $dsn ) {
			list( $name, $port ) = array_pad( explode( ':', $host, 2 ), 2, '' );
			$dsn                 = str_starts_with( $port, '/' ) ? "mysql:unix_socket=$port" : "mysql:host=$name" . ( '' !== $port ? ';port=' . (int) $port : '' );
			$dsn                .= ';dbname=' . academy_config( 'db.name' ) . ';charset=utf8mb4';
		}
		$pdo = new PDO(
			$dsn,
			academy_config( 'db.user' ),
			academy_config( 'db.pass' ),
			array(
				PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
				PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
				PDO::ATTR_EMULATE_PREPARES   => false,
				PDO::ATTR_TIMEOUT            => 10,
			)
		);
		// Ohne strengen Modus kürzt MySQL zu lange Werte stillschweigend.
		$pdo->exec( "SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'" );
	}
	return $pdo;
}

/** Gibt die Verbindung frei, etwa während die KI nachdenkt. academy_db() verbindet danach neu. */
function academy_db_zu(): void {
	$pdo = &academy_db_platz();
	if ( $pdo && ! $pdo->inTransaction() ) {
		$pdo = null;
	}
}

/** Tabellenname mit Präfix, zum Beispiel academy_t( 'konten' ). */
function academy_t( string $name ): string {
	$praefix = (string) academy_config( 'db.praefix', 'academy_' );
	if ( ! preg_match( '/^[A-Za-z0-9_]{0,30}$/D', $praefix ) ) {
		throw new RuntimeException( 'Der Präfix in config.php darf nur Buchstaben, Ziffern und _ enthalten' );
	}
	return '`' . $praefix . $name . '`';
}

/** Führt $was als Ganzes oder gar nicht aus. Bei einer Verklemmung mit einer anderen Anfrage noch einmal. */
function academy_transaktion( callable $was ) {
	$pdo = academy_db();
	if ( $pdo->inTransaction() ) {
		return $was( $pdo );
	}
	for ( $versuch = 1; ; $versuch++ ) {
		$pdo->beginTransaction();
		try {
			$ergebnis = $was( $pdo );
			$pdo->commit();
			return $ergebnis;
		} catch ( Throwable $f ) {
			if ( $pdo->inTransaction() ) {
				$pdo->rollBack();
			}
			if ( $versuch >= 5 || ! $f instanceof PDOException || ! in_array( (int) ( $f->errorInfo[1] ?? 0 ), array( 1205, 1213, 1020 ), true ) ) {
				throw $f;
			}
			usleep( random_int( 5000, 40000 ) );
		}
	}
}

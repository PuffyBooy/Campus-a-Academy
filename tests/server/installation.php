<?php
/** Tests rund um config.php, interne Dateien und die Adresse der Website. Wird von tests/server.php geladen. */

isset( $web ) || exit;

// ---------- Ohne config.php ----------

$p = freier_port();
starte( $p, $web, __DIR__ . '/router.php', array(), $log );
$neu = new Besuch( "http://127.0.0.1:$p" );
foreach ( array( '/', '/anmelden', '/gibt-es-nicht', '/verwaltung' ) as $weg ) {
	$a = $neu->hole( $weg );
	pruefe( "Ohne config.php führt $weg zur Installation", array( $a['status'], $a['ziel'] ), array( 302, '/installieren' ) );
}
pruefe( 'Installation ist ohne Datenbank erreichbar', $neu->hole( '/installieren' )['status'], 200 );
pruefe( 'Installation: POST ohne Token', $neu->hole( '/installieren', array( 'a' => 1 ) )['status'], 403 );

// ---------- Ein fehlendes Modul ----------

rename( "$web/kern/stand.php", "$web/kern/stand.weg" );
$a = $neu->hole( '/' );
pruefe( 'Fehlendes Modul wird klar benannt', array( $a['status'], str_contains( $a['text'], 'kern/stand.php' ) ), array( 500, true ) );
rename( "$web/kern/stand.weg", "$web/kern/stand.php" );

// ---------- Ohne .htaccess ----------

file_put_contents( "$web/config.php", '<?php return ' . var_export( $config, true ) . ';' );
$p = freier_port();
starte( $p, $web, '', array(), $log );
$offen = new Besuch( "http://127.0.0.1:$p" );
$intern = array( '/config.php' );
foreach ( array( 'kern', 'daten' ) as $d ) {
	foreach ( glob( "$web/$d/*.php" ) as $datei ) {
		$intern[] = "/$d/" . basename( $datei );
	}
}
foreach ( $intern as $weg ) {
	$a = $offen->hole( $weg );
	pruefe( "Auch ohne .htaccess verrät $weg nichts", array( $a['status'], trim( $a['text'] ) ), array( 200, '' ) );
}

// ---------- Unterordner und HTTPS ----------

$p = freier_port();
starte( $p, $web, __DIR__ . '/router.php', array( 'TEST_ORDNER' => '/lernen' ), $log );
file_put_contents( "$web/config.php", '<?php return ' . var_export( array( 'adresse' => 'https://schule.example/lernen' ) + $config, true ) . ';' );
$unter = new Besuch( "http://127.0.0.1:$p" );
$a     = $unter->hole( '/lernen/konto?x=1', null, array( 'host: boese.example' ) );
pruefe( 'HTTP führt zu HTTPS mit der Adresse aus config.php', array( $a['status'], $a['ziel'] ), array( 302, 'https://schule.example/lernen/konto?x=1' ) );
$a = $unter->hole( '/lernen/konto?x=1' );
pruefe( 'Hinter einem stummen Proxy gibt es keine Schleife', array( $a['status'], $a['ziel'] ), array( 302, '/lernen/anmelden?ziel=%2Fkonto%3Fx%3D1' ) );
$sicher = new Besuch( "http://127.0.0.1:$p", array( 'x-forwarded-proto: https' ) );
$a      = $sicher->hole( '/lernen/anmelden' );
pruefe( 'Cookie bei HTTPS', (bool) preg_match( '/set-cookie: __Host-academy_gast_[0-9a-f]{6}=[0-9a-f]{64}; path=\/; secure; HttpOnly; SameSite=Lax/i', $a['kopf'] ), true );
pruefe( 'Links im Unterordner', array( $a['status'], str_contains( $a['text'], 'action="/lernen/anmelden"' ), str_contains( $a['kopf'], 'Strict-Transport-Security' ) ), array( 200, true, true ) );

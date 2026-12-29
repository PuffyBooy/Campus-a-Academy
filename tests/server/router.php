<?php
/** Ersetzt für php -S die Regeln aus website/.htaccess. TEST_ORDNER stellt eine Installation im Unterordner nach. */
if ( 'cli-server' !== PHP_SAPI ) {
	exit;
}
$ordner = (string) getenv( 'TEST_ORDNER' );
$pfad   = rawurldecode( explode( '?', $_SERVER['REQUEST_URI'], 2 )[0] );
$innen  = str_starts_with( $pfad, "$ordner/" ) ? substr( $pfad, strlen( $ordner ) ) : $pfad;
$datei  = $_SERVER['DOCUMENT_ROOT'] . $innen;
if ( ! str_contains( $innen, '..' ) && preg_match( '#^/app/.+\.(css|js|json|svg|png|jpe?g|webp|avif|gif|ico|ttf|woff2?|mp3|mp4|vtt)$#i', $innen, $m ) && is_file( $datei ) ) {
	if ( '' === $ordner ) {
		return false;
	}
	$arten = array( 'css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'json' => 'application/json' );
	header( 'content-type: ' . ( $arten[ strtolower( $m[1] ) ] ?? mime_content_type( $datei ) ) );
	readfile( $datei );
	return;
}
$_SERVER['SCRIPT_NAME']     = "$ordner/index.php";
$_SERVER['PHP_SELF']        = "$ordner/index.php";
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/index.php';
require $_SERVER['DOCUMENT_ROOT'] . '/index.php';

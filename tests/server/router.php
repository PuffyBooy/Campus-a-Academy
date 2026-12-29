<?php
/** Startet WordPress für die Tests über php -S, mit eigener Adresse und der KI-Attrappe statt der echten KI. */
if ( 'cli-server' !== PHP_SAPI ) {
	exit;
}
define( 'WP_HOME', getenv( 'TEST_BASIS' ) );
define( 'WP_SITEURL', getenv( 'TEST_BASIS' ) );
define( 'DISABLE_WP_CRON', true );
if ( getenv( 'TEST_KI_URL' ) ) {
	define( 'ACADEMY_KI_SCHLUESSEL', 'test-schluessel-geheim' );
	define( 'ACADEMY_KI_URL', getenv( 'TEST_KI_URL' ) );
}
$academy_pfad = rtrim( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
if ( '' !== $academy_pfad && is_dir( $_SERVER['DOCUMENT_ROOT'] . $academy_pfad ) ) {
	$academy_pfad .= '/index.php';
}
if ( ! is_file( $_SERVER['DOCUMENT_ROOT'] . $academy_pfad ) ) {
	$academy_pfad = '/index.php';
} elseif ( ! str_ends_with( $academy_pfad, '.php' ) ) {
	return false;
}
$_SERVER['SCRIPT_NAME']     = $academy_pfad;
$_SERVER['PHP_SELF']        = $academy_pfad;
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . $academy_pfad;
chdir( dirname( $_SERVER['SCRIPT_FILENAME'] ) );
require $_SERVER['SCRIPT_FILENAME'];

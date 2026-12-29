<?php
/**
 * Plugin Name:       campus a academy
 * Description:       Kurse, Fälle, Interview-Trainer und Schreibtrainer für die Academy.
 * Version:           0.1.0
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Author:            Alex
 * Text Domain:       campus-a-academy
 */

defined( 'ABSPATH' ) || exit;

define( 'ACADEMY_VERSION', '0.1.0' );
define( 'ACADEMY_DATEI', __FILE__ );
define( 'ACADEMY_PFAD', plugin_dir_path( __FILE__ ) );
define( 'ACADEMY_URL', plugin_dir_url( __FILE__ ) );
define( 'ACADEMY_MAXFRAGEN', 8 );

foreach ( array( 'daten', 'einstellungen', 'zugang', 'stand', 'ki', 'trainer', 'datenschutz', 'mail', 'einladen', 'einrichtung', 'app' ) as $academy_teil ) {
	require_once ACADEMY_PFAD . 'inc/' . $academy_teil . '.php';
}

register_activation_hook(
	__FILE__,
	function () {
		academy_rollen_anlegen();   // inc/zugang.php
		academy_tabelle_anlegen();  // inc/ki.php
		academy_seiten_anlegen();   // inc/einrichtung.php
		flush_rewrite_rules();
	}
);

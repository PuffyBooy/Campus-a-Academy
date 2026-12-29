<?php
/** Zugriff auf Rollen und Aufgaben. */

defined( 'ABSPATH' ) || exit;

/** Alle Rollen samt Geheimnissen. Nur am Server verwenden. */
function academy_rollen(): array {
	static $rollen = null;
	$rollen ??= require ACADEMY_PFAD . 'daten/rollen.php';
	return $rollen;
}

function academy_rolle( string $id ): ?array {
	foreach ( academy_rollen() as $r ) {
		if ( $r['id'] === $id ) {
			return $r;
		}
	}
	return null;
}

/** Nur die Felder, die Lernende vor dem Gespräch sehen dürfen. */
function academy_rollen_oeffentlich(): array {
	$felder = array_flip( array( 'id', 'name', 'amt', 'art', 'stufe', 'ini', 'lage', 'akte', 'ziel', 'start' ) );
	return array_map( fn( $r ) => array_intersect_key( $r, $felder ), academy_rollen() );
}

function academy_aufgaben(): array {
	static $aufgaben = null;
	$aufgaben ??= require ACADEMY_PFAD . 'daten/aufgaben.php';
	return $aufgaben;
}

function academy_aufgabe( string $id ): ?array {
	foreach ( academy_aufgaben() as $a ) {
		if ( $a['id'] === $id ) {
			return $a;
		}
	}
	return null;
}

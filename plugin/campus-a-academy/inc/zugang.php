<?php
/** Sperre, Benutzerrollen, Adminleiste. */

defined( 'ABSPATH' ) || exit;

/** Legt die Rollen an oder ergänzt fehlende Rechte. Mehrfaches Ausführen schadet nicht. */
function academy_rollen_anlegen(): void {
	$redaktion = get_role( 'editor' );
	$rechte    = array(
		'academy_lernende'  => array( 'Lernende', array( 'read' => true, 'academy_lernen' => true ) ),
		'academy_redaktion' => array(
			'Academy-Redaktion',
			array( 'read' => true, 'academy_lernen' => true, 'academy_verwalten' => true ) + ( $redaktion ? $redaktion->capabilities : array() ),
		),
	);
	foreach ( $rechte as $id => list( $name, $caps ) ) {
		$rolle = get_role( $id ) ?? add_role( $id, $name, $caps );
		foreach ( $caps as $cap => $ja ) {
			if ( $rolle && ! isset( $rolle->capabilities[ $cap ] ) ) {
				$rolle->add_cap( $cap, $ja );
			}
		}
	}
	$admin = get_role( 'administrator' );
	if ( $admin ) {
		$admin->add_cap( 'academy_lernen' );
		$admin->add_cap( 'academy_verwalten' );
	}
}

/** Lernende: dürfen lernen, aber nichts im Adminbereich tun. */
function academy_ist_lernend( WP_User $user ): bool {
	return $user->exists() && $user->has_cap( 'academy_lernen' ) && ! $user->has_cap( 'edit_posts' );
}

/** Ob die Sperre diesen Besuch betrifft. */
function academy_zu(): bool {
	return ! is_user_logged_in() && academy_option( 'gesperrt' );
}

/** Impressum und Datenschutz müssen ohne Anmeldung erreichbar sein. */
function academy_seite_offen(): bool {
	$seite = get_queried_object();
	return is_page() && ! is_feed() && ! is_embed() && $seite instanceof WP_Post
		&& 'publish' === $seite->post_status
		&& in_array( $seite->post_name, array( 'impressum', 'datenschutz' ), true );
}

// ---------- Sperre ----------

add_action(
	'template_redirect',
	function () {
		if ( academy_zu() && ! is_robots() && ! is_favicon() && ! academy_seite_offen() ) {
			// Nur der eigene Host, nie der aus der Anfrage.
			$teile = wp_parse_url( home_url() );
			$ziel  = $teile['scheme'] . '://' . $teile['host'] . ( isset( $teile['port'] ) ? ':' . $teile['port'] : '' );
			$ziel .= '/' . ltrim( wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- wird in wp_login_url() kodiert.
			nocache_headers();
			wp_safe_redirect( wp_login_url( $ziel ) );
			exit;
		}
		// Adressen wie ?author=1 verraten sonst Anmeldenamen.
		if ( ! is_user_logged_in() && ( is_author() || isset( $_REQUEST['author'] ) || isset( $_REQUEST['author_name'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			remove_action( 'template_redirect', 'redirect_canonical' );
		}
	},
	0
);

add_filter(
	'wp_robots',
	fn( $robots ) => academy_option( 'gesperrt' ) ? array( 'noindex' => true, 'nofollow' => true ) : $robots,
	99
);
add_filter(
	'wp_headers',
	function ( $kopf ) {
		if ( academy_option( 'gesperrt' ) ) {
			$kopf['X-Robots-Tag'] = 'noindex, nofollow';
		}
		return $kopf;
	}
);
add_filter( 'wp_sitemaps_enabled', fn( $an ) => $an && ! academy_option( 'gesperrt' ) );
add_filter( 'feed_links_show_posts_feed', fn( $an ) => $an && ! academy_option( 'gesperrt' ) );
add_filter( 'feed_links_show_comments_feed', fn( $an ) => $an && ! academy_option( 'gesperrt' ) );

// Diese beiden Eingänge laufen an template_redirect vorbei.
add_filter( 'xmlrpc_enabled', fn( $an ) => $an && ! academy_option( 'gesperrt' ) );
add_filter( 'xmlrpc_methods', fn( $m ) => academy_option( 'gesperrt' ) ? array() : $m );
add_action(
	'pre_comment_on_post',
	function () {
		if ( academy_zu() ) {
			wp_die( 'Bitte melde dich an.', 'Anmeldung nötig', array( 'response' => 403 ) );
		}
	}
);

// ---------- REST ----------

// Nach 100: Dann hat WordPress Cookie und Nonce geprüft und kennt die Person.
add_filter(
	'rest_authentication_errors',
	function ( $ergebnis ) {
		if ( is_wp_error( $ergebnis ) ) {
			// Abgelaufene Nonce: Die App kennt dafür nur den Code aus dem Vertrag.
			$route = $GLOBALS['wp']->query_vars['rest_route'] ?? '';
			return 'rest_cookie_invalid_nonce' === $ergebnis->get_error_code() && str_starts_with( ltrim( (string) $route, '/' ), 'academy/v1/' )
				? academy_anmeldung()
				: $ergebnis;
		}
		return academy_zu() ? academy_anmeldung() : $ergebnis;
	},
	101
);

function academy_anmeldung( string $text = 'Deine Anmeldung ist abgelaufen. Lade die Seite neu und melde dich an.' ): WP_Error {
	return new WP_Error( 'academy_anmeldung', $text, array( 'status' => 401 ) );
}

function academy_eingabe( string $text ): WP_Error {
	return new WP_Error( 'academy_eingabe', $text, array( 'status' => 400 ) );
}

/** Zugang zu allen Adressen unter academy/v1. */
function academy_rest_erlaubt() {
	if ( ! is_user_logged_in() ) {
		return academy_anmeldung();
	}
	return current_user_can( 'academy_lernen' ) ? true : academy_anmeldung( 'Dein Konto hat keinen Zugang zur Academy.' );
}

// Namen und Anmeldenamen sieht nur, wer Beiträge bearbeitet. Das eigene Konto bleibt lesbar.
add_filter(
	'rest_pre_dispatch',
	function ( $ergebnis, $server, $anfrage ) {
		$route = strtolower( untrailingslashit( $anfrage->get_route() ) );
		if ( null === $ergebnis && preg_match( '#^/wp/v2/users(/|$)#', $route ) && ! current_user_can( 'edit_posts' )
			&& ! ( is_user_logged_in() && in_array( $route, array( '/wp/v2/users/me', '/wp/v2/users/' . get_current_user_id() ), true ) ) ) {
			return new WP_Error( 'rest_user_cannot_view', 'Du darfst keine Konten ansehen.', array( 'status' => rest_authorization_required_code() ) );
		}
		return $ergebnis;
	},
	10,
	3
);
add_filter( 'wp_sitemaps_add_provider', fn( $anbieter, $name ) => 'users' === $name ? false : $anbieter, 10, 2 );
add_filter(
	'oembed_response_data',
	function ( $daten ) {
		unset( $daten['author_name'], $daten['author_url'] );
		return $daten;
	}
);

// Die Anmeldung soll nicht verraten, ob es ein Konto gibt.
add_filter(
	'authenticate',
	function ( $user ) {
		if ( is_wp_error( $user ) && in_array( $user->get_error_code(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ), true ) ) {
			return new WP_Error( 'incorrect_password', 'Anmeldename oder Passwort stimmt nicht. <a href="' . esc_url( wp_lostpassword_url() ) . '">Passwort vergessen?</a>' );
		}
		return $user;
	},
	99
);

// ---------- Lernende ohne Adminbereich ----------

add_filter( 'show_admin_bar', fn( $an ) => $an && ! academy_ist_lernend( wp_get_current_user() ) );

// Fremde Menüseiten lehnt WordPress schon vor admin_init ab.
add_action( 'admin_page_access_denied', 'academy_lernende_hinaus', 1 );
add_action( 'admin_init', 'academy_lernende_hinaus', 1 );
function academy_lernende_hinaus(): void {
	// admin-ajax.php und admin-post.php laufen auch über admin_init, werden aber von Formularen gebraucht.
	if ( wp_doing_ajax() || 'admin-post.php' === ( $GLOBALS['pagenow'] ?? '' ) || ! academy_ist_lernend( wp_get_current_user() ) ) {
		return;
	}
	wp_safe_redirect( home_url( '/' ) );
	exit;
}

add_filter(
	'login_redirect',
	function ( $ziel, $gewuenscht, $user ) {
		if ( $user instanceof WP_User && academy_ist_lernend( $user ) && ( '' === (string) $gewuenscht || str_contains( (string) $ziel, '/wp-admin' ) ) ) {
			return home_url( '/' );
		}
		return $ziel;
	},
	20,
	3
);

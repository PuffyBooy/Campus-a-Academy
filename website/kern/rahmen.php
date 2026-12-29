<?php
/** Rahmen aller Seiten: Kopf, Menü, Meldungen, Inhalt, Fuß. */
defined( 'ACADEMY' ) || exit;

/** Adresse einer Datei aus app/. Der Zusatz ändert sich mit der Datei, damit der Browser nach einem Update nichts Altes zeigt. */
function academy_datei( string $pfad ): string {
	return academy_url( '/app/' . $pfad ) . '?v=' . dechex( (int) @filemtime( ACADEMY_PFAD . 'app/' . $pfad ) );
}

/** Liegen die Fotos und das Logo von campus a am Server? Im öffentlichen Repo fehlen sie. */
function academy_privat( string $datei ): bool {
	return is_file( ACADEMY_PFAD . 'app/img/privat/' . $datei );
}

/**
 * Gibt eine ganze Seite aus.
 *
 * $html ist fertiges, sicheres HTML mit eigener Überschrift.
 * $opt: 'breit' (ganze Breite statt Lesebreite), 'aktiv' (Menüpunkt), 'skripte' (Pfade in app/), 'status'.
 */
function academy_seite( string $titel, string $html, array $opt = array() ): void {
	$fertig    = (bool) academy_config_laden();
	$ich       = $fertig ? academy_ich() : null;
	$gesperrt  = ! $fertig || academy_option( 'gesperrt' );
	$meldungen = academy_meldungen();
	$aktiv     = $opt['aktiv'] ?? '';

	$link = static fn( string $pfad, string $text, string $name = '' ) =>
		'<a href="' . e( academy_url( $pfad ) ) . '"' . ( '' !== $name && $name === $aktiv ? ' aria-current="page"' : '' ) . '>' . $text . '</a>';

	$menue = '';
	if ( $fertig && ( $ich || ! $gesperrt ) ) {
		$menue = $link( '/#start', 'Start' ) . $link( '/#kurse', 'Kurse' )
			. $link( '/#trainer', 'Interview<span class="lang">-Trainer</span>' )
			. $link( '/#schreiben', '<span class="lang">Schreibtrainer</span><span class="kurz">Schreiben</span>' );
	}
	if ( $ich ) {
		$menue .= academy_darf( 'verwalten' ) ? $link( '/verwaltung', 'Verwaltung', 'verwaltung' ) : '';
		$menue .= $link( '/konto', 'Konto', 'konto' )
			. '<form method="post" action="' . e( academy_url( '/abmelden' ) ) . '">' . academy_token_feld() . '<button>Abmelden</button></form>';
	} elseif ( $fertig && ! $gesperrt ) {
		$menue .= $link( '/anmelden', 'Anmelden' );
	}

	http_response_code( $opt['status'] ?? 200 );
	?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<?php if ( $gesperrt ) : ?>
<meta name="robots" content="noindex,nofollow">
<?php endif ?>
<title><?= e( 'Academy' === $titel ? 'campus a academy' : "$titel · campus a academy" ) ?></title>
<link rel="icon" href="<?= e( academy_datei( 'img/zeichen.svg' ) ) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e( academy_datei( 'academy.css' ) ) ?>">
<link rel="stylesheet" href="<?= e( academy_datei( 'seiten.css' ) ) ?>">
</head>
<body>
<a class="sprung" href="#m">Zum Inhalt</a>
<div class="w oben">
<header><a class="logo" href="<?= e( academy_url( '/' ) ) ?>" aria-label="campus a academy, Startseite"><?= academy_privat( 'logo.svg' ) ? '<img src="' . e( academy_datei( 'img/privat/logo.svg' ) ) . '" alt="">' : 'campus a' ?> <b>academy</b></a>
<?= '' !== $menue ? "<nav aria-label=\"Hauptmenü\">$menue</nav>" : '' ?>
</header>
<?php foreach ( $meldungen as $m ) : ?>
<p class="meldung <?= 'fehler' === $m['art'] ? 'fehler' : 'gut' ?>" role="<?= 'fehler' === $m['art'] ? 'alert' : 'status' ?>"><?= e( $m['text'] ) ?></p>
<?php endforeach ?>
<main id="m"<?= empty( $opt['breit'] ) ? ' class="schmal"' : '' ?>><?= $html ?></main>
</div>
<footer><div class="w"><span>campus a academy</span><?php if ( $fertig ) : ?><span class="reihe"><?= $link( '/impressum', 'Impressum', 'impressum' ) . $link( '/datenschutz', 'Datenschutz', 'datenschutz' ) ?></span><?php endif ?></div></footer>
<?php foreach ( $opt['skripte'] ?? array() as $s ) : ?>
<script src="<?= e( academy_datei( $s ) ) ?>"></script>
<?php endforeach ?>
</body>
</html>
	<?php
}

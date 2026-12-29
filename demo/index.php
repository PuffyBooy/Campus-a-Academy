<?php
/** Seite der Demo. Kopf und Fuß folgen website/kern/rahmen.php. Wird von bauen.php geladen. */
defined( 'ACADEMY' ) || exit;
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Academy Demo</title>
<link rel="stylesheet" href="<?= e( adresse( 'app/academy.css' ) ) ?>">
<link rel="stylesheet" href="<?= e( adresse( 'app/seiten.css' ) ) ?>">
<link rel="stylesheet" href="<?= e( adresse( 'demo.css' ) ) ?>">
</head>
<body>
<p class="demo-hinweis"><b>Demo.</b> Das ist ein privater Entwurf und kein offizielles Angebot von campus a. Die Antworten kommen aus festen Texten ohne KI. Dein Fortschritt bleibt in diesem Browser.</p>
<div class="w oben">
<header><a class="logo" href="#start">campus a <b>academy</b></a>
<nav aria-label="Hauptmenü"><a href="#start">Start</a><a href="#kurse">Kurse</a><a href="#trainer">Interview<span class="lang">-Trainer</span></a><a href="#schreiben"><span class="lang">Schreibtrainer</span><span class="kurz">Schreiben</span></a></nav></header>
<main id="m"><noscript><p>Die Demo braucht JavaScript.</p></noscript></main>
</div>
<footer><div class="w">Privater Entwurf, kein offizielles Angebot von campus a. Interviewrollen und Fälle sind erfunden.</div></footer>
<script>window.ACADEMY=<?= json( $academy ) ?>;window.ACADEMY_DEMO=<?= json( $texte ) ?>;</script>
<?php foreach ( array( 'app/kurse.js', 'app/faelle.js', 'app/regeln.js', 'dienst-demo.js', 'app/academy.js' ) as $s ) : ?>
<script src="<?= e( adresse( $s ) ) ?>"></script>
<?php endforeach ?>
</body>
</html>

<?php
/** Fehlerseite der Demo. GitHub zeigt sie unter jeder falschen Adresse, deshalb die feste Basis. */
defined( 'ACADEMY' ) || exit;
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Diese Seite gibt es nicht</title>
<base href="<?= e( $pfad ) ?>">
<link rel="stylesheet" href="<?= e( adresse( 'app/academy.css' ) ) ?>">
<link rel="stylesheet" href="<?= e( adresse( 'app/seiten.css' ) ) ?>">
</head>
<body>
<div class="w"><main><div class="formular k pad st"><h1>Diese Seite gibt es nicht</h1><p>Vielleicht ist der Link alt oder die Adresse hat einen Tippfehler.</p><p><a class="b" href="./">Zur Startseite</a></p></div></main></div>
</body>
</html>

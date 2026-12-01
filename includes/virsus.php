<?php
// Puslapio viršus: logotipas ir meniu. Prieš įtraukiant nustatyti $pavadinimas ir $aktyvus.
$v = vartotojas();
$p = paimti_pranesima();

function meniu_punktas($adresas, $tekstas, $raktas, $aktyvus)
{
    $klase = $raktas === $aktyvus ? 'meniu aktyvus' : 'meniu';
    echo '<a class="' . $klase . '" href="' . $adresas . '">' . e($tekstas) . '</a>';
}
?>
<!doctype html>
<html lang="lt">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pavadinimas) ?> · Įrangos nuoma</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&family=Roboto+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/stilius.css">
</head>
<body>
<header class="antraste">
    <a class="logotipas" href="index.php">ĮRANGOS<br>NUOMA</a>
    <nav class="navigacija">
        <?php if (ar_administratorius()): ?>
            <?php meniu_punktas('admin_iranga.php', 'Įranga', 'admin_iranga', $aktyvus); ?>
            <?php meniu_punktas('admin_rezervacijos.php', 'Rezervacijos', 'admin_rezervacijos', $aktyvus); ?>
            <?php meniu_punktas('index.php', 'Katalogas', 'katalogas', $aktyvus); ?>
        <?php else: ?>
            <?php meniu_punktas('index.php', 'Katalogas', 'katalogas', $aktyvus); ?>
            <?php if ($v): ?>
                <?php meniu_punktas('rezervacijos.php', 'Mano rezervacijos', 'rezervacijos', $aktyvus); ?>
            <?php endif; ?>
        <?php endif; ?>
    </nav>
    <div class="vartotojo-meniu">
        <?php if ($v): ?>
            <span class="etikete"><?= ar_administratorius() ? 'ADMIN · ' : '' ?><?= e($v['vardas']) ?></span>
            <a class="mygtukas antrinis" href="atsijungti.php">Atsijungti →</a>
        <?php else: ?>
            <a class="mygtukas antrinis" href="prisijungti.php">Prisijungti</a>
            <a class="mygtukas" href="registruotis.php">Registruotis</a>
        <?php endif; ?>
    </div>
</header>
<main class="turinys">
<?php if ($p): ?>
    <div class="juosta juosta-<?= e($p['tipas']) ?>"><?= e($p['tekstas']) ?></div>
<?php endif; ?>

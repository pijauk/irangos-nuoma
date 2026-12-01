<?php
// Naujo kliento registracija.
require 'includes/funkcijos.php';

$laukai = ['vardas' => '', 'pavarde' => '', 'el_pastas' => '', 'telefonas' => ''];
foreach ($laukai as $raktas => $_) {
    $laukai[$raktas] = trim($_POST[$raktas] ?? '');
}
$klaidos = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $slaptazodis = $_POST['slaptazodis'] ?? '';

    if ($laukai['vardas'] === '' || mb_strlen($laukai['vardas']) > 50) {
        $klaidos['vardas'] = 'Įveskite vardą (iki 50 simbolių).';
    }
    if ($laukai['pavarde'] === '' || mb_strlen($laukai['pavarde']) > 50) {
        $klaidos['pavarde'] = 'Įveskite pavardę (iki 50 simbolių).';
    }
    if (!filter_var($laukai['el_pastas'], FILTER_VALIDATE_EMAIL)) {
        $klaidos['el_pastas'] = 'Neteisingas el. pašto adresas.';
    } else {
        $st = db()->prepare('SELECT COUNT(*) FROM vartotojai WHERE el_pastas = ?');
        $st->execute([$laukai['el_pastas']]);
        if ($st->fetchColumn() > 0) {
            $klaidos['el_pastas'] = 'Vartotojas su šiuo el. pašto adresu jau užregistruotas.';
        }
    }
    if (!preg_match('/^\+?[0-9 ]{8,15}$/', $laukai['telefonas'])) {
        $klaidos['telefonas'] = 'Neteisingas telefono numeris (pvz., +37060000000).';
    }
    if (strlen($slaptazodis) < 8) {
        $klaidos['slaptazodis'] = 'Slaptažodis per trumpas (mažiausiai 8 simboliai).';
    }
    if ($slaptazodis !== ($_POST['slaptazodis2'] ?? '')) {
        $klaidos['slaptazodis2'] = 'Slaptažodžiai nesutampa.';
    }
    if (empty($_POST['sutinku'])) {
        $klaidos['sutinku'] = 'Būtina sutikti su privatumo politika.';
    }

    if (!$klaidos) {
        db()->prepare(
            'INSERT INTO vartotojai (vardas, pavarde, el_pastas, telefonas, slaptazodzio_maisa) VALUES (?, ?, ?, ?, ?)'
        )->execute([
            $laukai['vardas'], $laukai['pavarde'], $laukai['el_pastas'], $laukai['telefonas'],
            password_hash($slaptazodis, PASSWORD_BCRYPT),
        ]);
        pranesimas('Registracija sėkminga. Dabar galite prisijungti.');
        nukreipti('prisijungti.php');
    }
}

// Įvesties laukas su klaidos pranešimu po juo.
function laukas($vardas, $etikete, $tipas, $reiksme, $klaidos)
{
    $klase = isset($klaidos[$vardas]) ? 'klaidingas' : '';
    echo '<label><span class="etikete">' . $etikete . '</span>';
    echo '<input type="' . $tipas . '" name="' . $vardas . '" value="' . e($reiksme) . '" class="' . $klase . '">';
    if (isset($klaidos[$vardas])) {
        echo '<span class="lauko-klaida">' . e($klaidos[$vardas]) . '</span>';
    }
    echo '</label>';
}

$pavadinimas = 'Registracija';
$aktyvus = '';
require 'includes/virsus.php';
require 'includes/panele.php';
?>
    <form class="forma" method="post" novalidate>
        <h1>Registracija</h1>
        <div class="eilute">
            <?php laukas('vardas', 'VARDAS', 'text', $laukai['vardas'], $klaidos); ?>
            <?php laukas('pavarde', 'PAVARDĖ', 'text', $laukai['pavarde'], $klaidos); ?>
        </div>
        <?php laukas('el_pastas', 'EL. PAŠTAS', 'email', $laukai['el_pastas'], $klaidos); ?>
        <?php laukas('telefonas', 'TELEFONO NUMERIS', 'tel', $laukai['telefonas'], $klaidos); ?>
        <?php laukas('slaptazodis', 'SLAPTAŽODIS', 'password', '', $klaidos); ?>
        <?php laukas('slaptazodis2', 'PAKARTOKITE SLAPTAŽODĮ', 'password', '', $klaidos); ?>
        <label class="zymimasis">
            <input type="checkbox" name="sutinku" value="1" <?= !empty($_POST['sutinku']) ? 'checked' : '' ?>>
            Sutinku su privatumo politika
        </label>
        <?php if (isset($klaidos['sutinku'])): ?><span class="lauko-klaida"><?= e($klaidos['sutinku']) ?></span><?php endif; ?>
        <button class="mygtukas pilnas">Registruotis</button>
        <p class="pilka">Jau turite paskyrą? <a href="prisijungti.php">Prisijungti</a></p>
    </form>
</div>
<?php require 'includes/apacia.php'; ?>

<?php
// Prisijungimas el. pašto adresu ir slaptažodžiu.
require 'includes/funkcijos.php';

$el_pastas = trim($_POST['el_pastas'] ?? '');
$klaida = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $st = db()->prepare('SELECT * FROM vartotojai WHERE el_pastas = ?');
    $st->execute([$el_pastas]);
    $v = $st->fetch();

    if ($v && password_verify($_POST['slaptazodis'] ?? '', $v['slaptazodzio_maisa'])) {
        session_regenerate_id(true);
        unset($v['slaptazodzio_maisa']);
        $_SESSION['vartotojas'] = $v;
        // Po prisijungimo klientas nukreipiamas į katalogą, administratorius – į rezervacijų valdymą.
        nukreipti($v['role'] === 'administratorius' ? 'admin_rezervacijos.php' : 'index.php');
    }
    $klaida = 'Neteisingas el. pašto adresas arba slaptažodis.';
}

$pavadinimas = 'Prisijungimas';
$aktyvus = '';
require 'includes/virsus.php';
require 'includes/panele.php';
?>
    <form class="forma" method="post">
        <h1>Prisijungimas</h1>
        <label>
            <span class="etikete">EL. PAŠTAS</span>
            <input type="email" name="el_pastas" value="<?= e($el_pastas) ?>" class="<?= $klaida ? 'klaidingas' : '' ?>">
        </label>
        <label>
            <span class="etikete">SLAPTAŽODIS <a class="desine" href="slaptazodis.php">Pamiršote slaptažodį?</a></span>
            <input type="password" name="slaptazodis" class="<?= $klaida ? 'klaidingas' : '' ?>">
        </label>
        <?php if ($klaida): ?><div class="lauko-klaida"><?= e($klaida) ?></div><?php endif; ?>
        <button class="mygtukas pilnas">Prisijungti</button>
        <p class="pilka">Neturite paskyros? <a href="registruotis.php">Registruotis</a></p>
    </form>
</div>
<?php require 'includes/apacia.php'; ?>

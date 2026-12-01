<?php
// Pamiršto slaptažodžio atkūrimas: 2 žingsnis – naujo slaptažodžio nustatymas pagal nuorodą.
require 'includes/funkcijos.php';

$el_pastas = $_GET['el'] ?? '';
$galioja_iki = (int)($_GET['iki'] ?? 0);
$zenklas = $_GET['z'] ?? '';

$st = db()->prepare('SELECT * FROM vartotojai WHERE el_pastas = ?');
$st->execute([$el_pastas]);
$v = $st->fetch();

$galioja = $v
    && $galioja_iki > time()
    && hash_equals(atkurimo_zenklas($v['el_pastas'], $v['slaptazodzio_maisa'], $galioja_iki), $zenklas);

if (!$galioja) {
    pranesimas('Nuoroda neteisinga arba nebegalioja. Paprašykite naujos nuorodos.', 'klaida');
    nukreipti('slaptazodis.php');
}

$klaida = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $slaptazodis = $_POST['slaptazodis'] ?? '';
    if (strlen($slaptazodis) < 8) {
        $klaida = 'Slaptažodis per trumpas (mažiausiai 8 simboliai).';
    } elseif ($slaptazodis !== ($_POST['slaptazodis2'] ?? '')) {
        $klaida = 'Slaptažodžiai nesutampa.';
    } else {
        db()->prepare('UPDATE vartotojai SET slaptazodzio_maisa = ? WHERE vartotojo_id = ?')
            ->execute([password_hash($slaptazodis, PASSWORD_BCRYPT), $v['vartotojo_id']]);
        pranesimas('Slaptažodis pakeistas. Prisijunkite su nauju slaptažodžiu.');
        nukreipti('prisijungti.php');
    }
}

$pavadinimas = 'Naujas slaptažodis';
$aktyvus = '';
require 'includes/virsus.php';
require 'includes/panele.php';
?>
    <form class="forma" method="post">
        <h1>Naujas slaptažodis</h1>
        <label>
            <span class="etikete">NAUJAS SLAPTAŽODIS</span>
            <input type="password" name="slaptazodis" class="<?= $klaida ? 'klaidingas' : '' ?>">
        </label>
        <label>
            <span class="etikete">PAKARTOKITE SLAPTAŽODĮ</span>
            <input type="password" name="slaptazodis2" class="<?= $klaida ? 'klaidingas' : '' ?>">
        </label>
        <?php if ($klaida): ?><span class="lauko-klaida"><?= e($klaida) ?></span><?php endif; ?>
        <button class="mygtukas pilnas">Išsaugoti</button>
    </form>
</div>
<?php require 'includes/apacia.php'; ?>

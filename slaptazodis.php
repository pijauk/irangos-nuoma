<?php
// Pamiršto slaptažodžio atkūrimas: 1 žingsnis – nuorodos išsiuntimas el. paštu.
require 'includes/funkcijos.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $el_pastas = trim($_POST['el_pastas'] ?? '');
    $st = db()->prepare('SELECT * FROM vartotojai WHERE el_pastas = ?');
    $st->execute([$el_pastas]);
    $v = $st->fetch();

    if ($v) {
        $galioja_iki = time() + 3600;
        $zenklas = atkurimo_zenklas($v['el_pastas'], $v['slaptazodzio_maisa'], $galioja_iki);
        $nuoroda = SVETAINES_ADRESAS . '/naujas_slaptazodis.php?' . http_build_query([
            'el' => $v['el_pastas'], 'iki' => $galioja_iki, 'z' => $zenklas,
        ]);
        siusti_laiska($v['el_pastas'], 'Slaptažodžio atkūrimas',
            "Norėdami nustatyti naują slaptažodį, atidarykite nuorodą (galioja 1 val.):\n$nuoroda");
    }
    // Tas pats pranešimas rodomas visada, kad nebūtų galima sužinoti, ar el. paštas registruotas.
    pranesimas('Jei šis el. pašto adresas registruotas, išsiuntėme slaptažodžio atkūrimo nuorodą.');
    nukreipti('prisijungti.php');
}

$pavadinimas = 'Slaptažodžio atkūrimas';
$aktyvus = '';
require 'includes/virsus.php';
require 'includes/panele.php';
?>
    <form class="forma" method="post">
        <h1>Slaptažodžio atkūrimas</h1>
        <p class="pilka">Įveskite el. pašto adresą – atsiųsime nuorodą naujam slaptažodžiui nustatyti.</p>
        <label>
            <span class="etikete">EL. PAŠTAS</span>
            <input type="email" name="el_pastas" required>
        </label>
        <button class="mygtukas pilnas">Siųsti nuorodą</button>
        <p class="pilka"><a href="prisijungti.php">← Grįžti į prisijungimą</a></p>
    </form>
</div>
<?php require 'includes/apacia.php'; ?>

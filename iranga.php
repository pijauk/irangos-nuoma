<?php
// Įrangos puslapis: aprašymas, laisvo kiekio tikrinimas ir rezervacijos pateikimas.
require 'includes/funkcijos.php';

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare(
    'SELECT i.*, k.pavadinimas AS kategorija FROM iranga i
     JOIN kategorijos k ON k.kategorijos_id = i.kategorijos_id WHERE i.irangos_id = ?'
);
$st->execute([$id]);
$iranga = $st->fetch();
if (!$iranga) {
    http_response_code(404);
    $pavadinimas = 'Įranga nerasta';
    $aktyvus = 'katalogas';
    require 'includes/virsus.php';
    echo '<h1>Įranga nerasta</h1><p><a href="index.php">← Grįžti į katalogą</a></p>';
    require 'includes/apacia.php';
    exit;
}

$nuotraukos = db()->prepare('SELECT failo_kelias FROM irangos_nuotraukos WHERE irangos_id = ? ORDER BY nuotraukos_id');
$nuotraukos->execute([$id]);
$nuotraukos = $nuotraukos->fetchAll(PDO::FETCH_COLUMN);

$nuo = $_REQUEST['nuo'] ?? '';
$iki = $_REQUEST['iki'] ?? '';
$kiekis = (int)($_REQUEST['kiekis'] ?? 1);

// Patikrinimas atliekamas, kai vartotojas nurodė datas (1 žingsnis) arba pateikia rezervaciją (2 žingsnis).
$klaida = null;
$laisva = null;
if ($nuo !== '' || $iki !== '') {
    $klaida = tikrinti_datas($nuo, $iki);
    if (!$klaida && $kiekis < 1) {
        $klaida = 'Kiekis turi būti ne mažesnis nei 1.';
    }
    if (!$klaida) {
        $laisva = laisvas_kiekis($id, $nuo, $iki);
        if ($kiekis > $laisva) {
            $klaida = "Prašomas kiekis viršija laisvą kiekį ($laisva iš {$iranga['bendras_kiekis']} vnt.).";
        }
    }
}

// Rezervacijos pateikimas.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$klaida && $laisva !== null) {
    reikia_prisijungti();
    if (ar_administratorius()) {
        exit('Administratorius rezervacijų nepateikia.');
    }

    // Transakcija ir įrangos eilutės užrakinimas (FOR UPDATE) neleidžia
    // dviem vienalaikėms užklausoms rezervuoti to paties laisvo kiekio.
    db()->beginTransaction();
    db()->prepare('SELECT irangos_id FROM iranga WHERE irangos_id = ? FOR UPDATE')->execute([$id]);
    $laisva = laisvas_kiekis($id, $nuo, $iki);

    // Ar ši rezervacija jau pateikta (pvz., mygtukas paspaustas du kartus)?
    $pakartota = db()->prepare(
        "SELECT r.rezervacijos_id FROM rezervacijos r
         JOIN rezervacijos_iranga ri ON ri.rezervacijos_id = r.rezervacijos_id
         WHERE r.vartotojo_id = ? AND ri.irangos_id = ? AND ri.kiekis = ?
           AND r.pradzios_data = ? AND r.pabaigos_data = ? AND r.busena = 'pateikta'"
    );
    $pakartota->execute([vartotojas()['vartotojo_id'], $id, $kiekis, $nuo, $iki]);

    if ($pakartota->fetchColumn()) {
        db()->rollBack();
        pranesimas('Tokia rezervacija jau pateikta.');
        nukreipti('rezervacijos.php');
    } elseif ($kiekis > $laisva) {
        db()->rollBack();
        $klaida = "Kol pildėte formą, dalis įrangos buvo rezervuota. Laisva tik $laisva vnt.";
    } else {
        db()->prepare('INSERT INTO rezervacijos (vartotojo_id, pradzios_data, pabaigos_data) VALUES (?, ?, ?)')
            ->execute([vartotojas()['vartotojo_id'], $nuo, $iki]);
        $rezervacijos_id = db()->lastInsertId();
        // Išsaugoma rezervavimo metu galiojusi paros kaina, kad vėliau pakeista kaina rezervacijos nepakeistų.
        db()->prepare('INSERT INTO rezervacijos_iranga (rezervacijos_id, irangos_id, kiekis, paros_kaina) VALUES (?, ?, ?, ?)')
            ->execute([$rezervacijos_id, $id, $kiekis, $iranga['paros_kaina']]);
        db()->commit();

        pranesti_apie_rezervacija($rezervacijos_id);
        pranesimas("Rezervacija Nr. $rezervacijos_id pateikta. Patvirtinimas išsiųstas el. paštu.");
        nukreipti('rezervacijos.php');
    }
}

// Techninės charakteristikos saugomos eilutėmis „Savybė: reikšmė“.
$charakteristikos = [];
foreach (preg_split('/\R/', (string)$iranga['technines_charakteristikos']) as $eilute) {
    if (strpos($eilute, ':') !== false) {
        [$savybe, $reiksme] = explode(':', $eilute, 2);
        $charakteristikos[] = [trim($savybe), trim($reiksme)];
    }
}

$pavadinimas = $iranga['pavadinimas'];
$aktyvus = 'katalogas';
require 'includes/virsus.php';
?>
<div class="etikete kelias">
    <a href="index.php">Katalogas</a> / <?= e($iranga['kategorija']) ?> / <?= e($iranga['pavadinimas']) ?>
</div>

<div class="irangos-puslapis">
    <div class="galerija">
        <div class="nuotrauka didele">
            <?php if ($nuotraukos): ?><img src="<?= e($nuotraukos[0]) ?>" alt=""><?php endif; ?>
        </div>
        <?php if (count($nuotraukos) > 1): ?>
            <div class="mazos">
                <?php foreach (array_slice($nuotraukos, 1, 4) as $n): ?>
                    <div class="nuotrauka"><img src="<?= e($n) ?>" alt=""></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div>
        <div class="etikete pilka"><?= e($iranga['kategorija']) ?></div>
        <h1><?= e($iranga['pavadinimas']) ?></h1>
        <div class="kaina didele"><?= kaina($iranga['paros_kaina']) ?> / para</div>
        <div class="etikete">Bendras kiekis: <?= $iranga['bendras_kiekis'] ?> vnt.</div>
        <p><?= nl2br(e($iranga['aprasymas'])) ?></p>

        <?php if ($charakteristikos): ?>
            <table class="charakteristikos">
                <?php foreach ($charakteristikos as [$savybe, $reiksme]): ?>
                    <tr><td><?= e($savybe) ?></td><td><?= e($reiksme) ?></td></tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>
</div>

<form class="rezervacijos-blokas" method="get">
    <input type="hidden" name="id" value="<?= $id ?>">
    <div class="eilute">
        <label>
            <span class="etikete">NUOMOS PRADŽIA</span>
            <input type="date" name="nuo" value="<?= e($nuo) ?>" min="<?= date('Y-m-d') ?>" required>
        </label>
        <label>
            <span class="etikete">NUOMOS PABAIGA</span>
            <input type="date" name="iki" value="<?= e($iki) ?>" min="<?= date('Y-m-d') ?>" required>
        </label>
        <label>
            <span class="etikete">KIEKIS</span>
            <input type="number" name="kiekis" value="<?= $kiekis ?>" min="1" max="<?= $iranga['bendras_kiekis'] ?>"
                   class="<?= $klaida && $laisva !== null ? 'klaidingas' : '' ?>" required>
        </label>
        <button class="mygtukas antrinis">Tikrinti</button>
    </div>

    <?php if ($klaida): ?>
        <div class="juosta juosta-klaida"><?= e($klaida) ?></div>
    <?php elseif ($laisva !== null): ?>
        <div class="juosta juosta-sekme">Pasirinktomis datomis laisva <?= $laisva ?> vnt.</div>
        <?php $dienos = dienu_skaicius($nuo, $iki); ?>
        <div class="pilka"><?= kaina($iranga['paros_kaina']) ?> × <?= $dienos ?> d. × <?= $kiekis ?> vnt.</div>
        <div class="kaina didziausia"><?= kaina($iranga['paros_kaina'] * $dienos * $kiekis) ?></div>
        <?php if (!vartotojas()): ?>
            <p><a href="prisijungti.php">Prisijunkite</a>, kad galėtumėte rezervuoti.</p>
        <?php elseif (!ar_administratorius()): ?>
            <button class="mygtukas pilnas" formmethod="post">Rezervuoti</button>
        <?php endif; ?>
    <?php endif; ?>
</form>
<?php require 'includes/apacia.php'; ?>

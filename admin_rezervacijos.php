<?php
// Administratorius: visų rezervacijų peržiūra, filtravimas ir būsenos keitimas.
require 'includes/funkcijos.php';
reikia_administratoriaus();

// Leidžiami būsenos pakeitimai: [dabartinė būsena => [veiksmas => nauja būsena]].
$veiksmai = [
    'pateikta' => ['patvirtinti' => 'patvirtinta', 'atmesti' => 'atmesta'],
    'patvirtinta' => ['uzbaigti' => 'uzbaigta', 'atsaukti' => 'atsaukta'],
];
$veiksmu_pavadinimai = ['patvirtinti' => 'Patvirtinti', 'atmesti' => 'Atmesti', 'uzbaigti' => 'Užbaigti', 'atsaukti' => 'Atšaukti'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $st = db()->prepare('SELECT * FROM rezervacijos WHERE rezervacijos_id = ?');
    $st->execute([(int)$_POST['rezervacijos_id']]);
    $r = $st->fetch();
    $veiksmas = $_POST['veiksmas'] ?? '';

    if ($r && isset($veiksmai[$r['busena']][$veiksmas])) {
        $nauja = $veiksmai[$r['busena']][$veiksmas];
        db()->prepare('UPDATE rezervacijos SET busena = ? WHERE rezervacijos_id = ?')->execute([$nauja, $r['rezervacijos_id']]);
        pranesti_apie_rezervacija($r['rezervacijos_id']);
        pranesimas("Rezervacijos Nr. {$r['rezervacijos_id']} būsena pakeista: " . busenos_pavadinimas($nauja) . '.');
    } else {
        pranesimas('Šio veiksmo atlikti negalima.', 'klaida');
    }
    nukreipti('admin_rezervacijos.php?' . http_build_query($_GET));
}

$busena = $_GET['busena'] ?? '';
$nuo = $_GET['nuo'] ?? '';
$iki = $_GET['iki'] ?? '';

$salygos = [];
$parametrai = [];
if ($busena !== '') {
    $salygos[] = 'r.busena = ?';
    $parametrai[] = $busena;
}
if ($nuo !== '') {
    $salygos[] = 'r.pabaigos_data >= ?';
    $parametrai[] = $nuo;
}
if ($iki !== '') {
    $salygos[] = 'r.pradzios_data <= ?';
    $parametrai[] = $iki;
}
$where = $salygos ? 'WHERE ' . implode(' AND ', $salygos) : '';

$st = db()->prepare(
    "SELECT r.*, CONCAT(v.vardas, ' ', v.pavarde) AS klientas,
            GROUP_CONCAT(CONCAT(i.pavadinimas, ' × ', ri.kiekis) SEPARATOR ', ') AS iranga
     FROM rezervacijos r
     JOIN vartotojai v ON v.vartotojo_id = r.vartotojo_id
     JOIN rezervacijos_iranga ri ON ri.rezervacijos_id = r.rezervacijos_id
     JOIN iranga i ON i.irangos_id = ri.irangos_id
     $where
     GROUP BY r.rezervacijos_id ORDER BY r.pradzios_data"
);
$st->execute($parametrai);
$rezervacijos = $st->fetchAll();

// Rezervacijų skaičius pagal būsenas skirtukams.
$kiekiai = db()->query('SELECT busena, COUNT(*) AS kiek FROM rezervacijos GROUP BY busena')->fetchAll(PDO::FETCH_KEY_PAIR);
$skirtukai = ['' => 'Visos', 'pateikta' => 'Pateiktos', 'patvirtinta' => 'Patvirtintos', 'atmesta' => 'Atmestos', 'atsaukta' => 'Atšauktos', 'uzbaigta' => 'Užbaigtos'];

$pavadinimas = 'Rezervacijų valdymas';
$aktyvus = 'admin_rezervacijos';
require 'includes/virsus.php';
?>
<h1>Rezervacijos</h1>
<div class="etikete">LAUKIA PATVIRTINIMO: <?= $kiekiai['pateikta'] ?? 0 ?></div>

<form class="filtru-eilute" method="get">
    <div class="skirtukai">
        <?php foreach ($skirtukai as $raktas => $tekstas): ?>
            <?php $kiek = $raktas === '' ? array_sum($kiekiai) : ($kiekiai[$raktas] ?? 0); ?>
            <a class="meniu <?= $busena === $raktas ? 'aktyvus' : '' ?>"
               href="?<?= e(http_build_query(['busena' => $raktas, 'nuo' => $nuo, 'iki' => $iki])) ?>"><?= $tekstas ?> (<?= $kiek ?>)</a>
        <?php endforeach; ?>
    </div>
    <input type="hidden" name="busena" value="<?= e($busena) ?>">
    <input type="date" name="nuo" value="<?= e($nuo) ?>">
    <input type="date" name="iki" value="<?= e($iki) ?>">
    <button class="mygtukas antrinis">Filtruoti</button>
</form>

<table class="lentele">
    <tr><th>Nr.</th><th>Klientas</th><th>Įranga</th><th>Datos</th><th>Kaina</th><th>Būsena</th><th>Veiksmai</th></tr>
    <?php foreach ($rezervacijos as $r): ?>
        <tr>
            <td class="etikete">#<?= $r['rezervacijos_id'] ?></td>
            <td><?= e($r['klientas']) ?></td>
            <td><?= e($r['iranga']) ?></td>
            <td class="nelauzyti"><?= $r['pradzios_data'] ?> – <?= $r['pabaigos_data'] ?></td>
            <td class="nelauzyti"><?= kaina(rezervacijos_kaina($r['rezervacijos_id'])) ?></td>
            <td><?= busenos_zyme($r['busena']) ?></td>
            <td class="veiksmai">
                <?php foreach ($veiksmai[$r['busena']] ?? [] as $veiksmas => $_): ?>
                    <form method="post">
                        <input type="hidden" name="rezervacijos_id" value="<?= $r['rezervacijos_id'] ?>">
                        <input type="hidden" name="veiksmas" value="<?= $veiksmas ?>">
                        <?php $pavojingas = in_array($veiksmas, ['atmesti', 'atsaukti']); ?>
                        <button class="mygtukas <?= $pavojingas ? 'pavojingas' : '' ?>"><?= $veiksmu_pavadinimai[$veiksmas] ?></button>
                    </form>
                <?php endforeach; ?>
                <?php if (empty($veiksmai[$r['busena']])): ?>—<?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$rezervacijos): ?>
        <tr><td colspan="7" class="tuscia">Rezervacijų nerasta.</td></tr>
    <?php endif; ?>
</table>
<?php require 'includes/apacia.php'; ?>

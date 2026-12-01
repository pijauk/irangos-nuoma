<?php
// Administratorius: įrangos sąrašas su paieška ir kategorijos filtru.
require 'includes/funkcijos.php';
reikia_administratoriaus();

$paieska = trim($_GET['q'] ?? '');
$kategorija = (int)($_GET['kat'] ?? 0);

$salygos = [];
$parametrai = [];
if ($paieska !== '') {
    $salygos[] = 'i.pavadinimas LIKE ?';
    $parametrai[] = '%' . $paieska . '%';
}
if ($kategorija) {
    $salygos[] = 'i.kategorijos_id = ?';
    $parametrai[] = $kategorija;
}
$where = $salygos ? 'WHERE ' . implode(' AND ', $salygos) : '';

$st = db()->prepare(
    "SELECT i.*, k.pavadinimas AS kategorija FROM iranga i
     JOIN kategorijos k ON k.kategorijos_id = i.kategorijos_id $where ORDER BY k.kategorijos_id, i.pavadinimas"
);
$st->execute($parametrai);
$iranga = $st->fetchAll();
$kategorijos = db()->query('SELECT * FROM kategorijos ORDER BY kategorijos_id')->fetchAll();

$pavadinimas = 'Įrangos valdymas';
$aktyvus = 'admin_iranga';
require 'includes/virsus.php';
?>
<div class="katalogo-virsus">
    <h1>Įranga</h1>
    <a class="mygtukas akcentinis" href="admin_iranga_forma.php">+ Pridėti įrangą</a>
</div>

<form class="filtru-eilute" method="get">
    <input type="search" name="q" value="<?= e($paieska) ?>" placeholder="Ieškoti pagal pavadinimą">
    <select name="kat">
        <option value="0">Visos kategorijos</option>
        <?php foreach ($kategorijos as $k): ?>
            <option value="<?= $k['kategorijos_id'] ?>" <?= $kategorija === (int)$k['kategorijos_id'] ? 'selected' : '' ?>><?= e($k['pavadinimas']) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="mygtukas antrinis">Filtruoti</button>
</form>

<table class="lentele">
    <tr><th>Pavadinimas</th><th>Kategorija</th><th>Paros kaina</th><th>Kiekis</th><th></th></tr>
    <?php foreach ($iranga as $i): ?>
        <tr>
            <td><strong><?= e($i['pavadinimas']) ?></strong></td>
            <td><?= e($i['kategorija']) ?></td>
            <td><?= kaina($i['paros_kaina']) ?></td>
            <td><?= $i['bendras_kiekis'] ?> vnt.</td>
            <td><a class="mygtukas antrinis" href="admin_iranga_forma.php?id=<?= $i['irangos_id'] ?>">Redaguoti</a></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$iranga): ?>
        <tr><td colspan="5" class="tuscia">Įrangos nerasta.</td></tr>
    <?php endif; ?>
</table>
<?php require 'includes/apacia.php'; ?>

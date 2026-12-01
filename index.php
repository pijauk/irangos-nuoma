<?php
// Įrangos katalogas: paieška, filtravimas pagal kategoriją ir kainą, rikiavimas, puslapiavimas.
require 'includes/funkcijos.php';

$paieska = trim($_GET['q'] ?? '');
$pasirinktos = array_map('intval', $_GET['kat'] ?? []);
$kaina_nuo = $_GET['nuo'] ?? '';
$kaina_iki = $_GET['iki'] ?? '';
$rikiuoti = $_GET['rikiuoti'] ?? 'pavadinimas';
$puslapis = max(1, (int)($_GET['psl'] ?? 1));
$per_puslapi = 12;

// Užklausos sąlygos sudaromos tik iš paruoštų sakinių parametrų.
$salygos = [];
$parametrai = [];
if ($paieska !== '') {
    $salygos[] = 'i.pavadinimas LIKE ?';
    $parametrai[] = '%' . $paieska . '%';
}
if ($pasirinktos) {
    $salygos[] = 'i.kategorijos_id IN (' . implode(',', array_fill(0, count($pasirinktos), '?')) . ')';
    $parametrai = array_merge($parametrai, $pasirinktos);
}
if (is_numeric($kaina_nuo)) {
    $salygos[] = 'i.paros_kaina >= ?';
    $parametrai[] = $kaina_nuo;
}
if (is_numeric($kaina_iki)) {
    $salygos[] = 'i.paros_kaina <= ?';
    $parametrai[] = $kaina_iki;
}
$where = $salygos ? 'WHERE ' . implode(' AND ', $salygos) : '';

$kainos_klaida = null;
if (is_numeric($kaina_nuo) && is_numeric($kaina_iki) && $kaina_nuo > $kaina_iki) {
    $kainos_klaida = 'Kaina „nuo“ negali būti didesnė už kainą „iki“.';
}

$rikiavimai = [
    'pavadinimas' => 'i.pavadinimas ASC',
    'kaina_didejant' => 'i.paros_kaina ASC',
    'kaina_mazejant' => 'i.paros_kaina DESC',
];
$order = $rikiavimai[$rikiuoti] ?? $rikiavimai['pavadinimas'];

$kiek = db()->prepare("SELECT COUNT(*) FROM iranga i $where");
$kiek->execute($parametrai);
$viso = (int)$kiek->fetchColumn();
$puslapiu = max(1, (int)ceil($viso / $per_puslapi));

$poslinkis = ($puslapis - 1) * $per_puslapi;
$st = db()->prepare(
    "SELECT i.*, k.pavadinimas AS kategorija FROM iranga i
     JOIN kategorijos k ON k.kategorijos_id = i.kategorijos_id
     $where ORDER BY $order LIMIT $per_puslapi OFFSET $poslinkis"
);
$st->execute($parametrai);
$iranga = $st->fetchAll();

$kategorijos = db()->query(
    'SELECT k.kategorijos_id, k.pavadinimas, COUNT(i.irangos_id) AS kiekis
     FROM kategorijos k LEFT JOIN iranga i ON i.kategorijos_id = k.kategorijos_id
     GROUP BY k.kategorijos_id ORDER BY k.kategorijos_id'
)->fetchAll();
$visos_irangos = db()->query('SELECT COUNT(*) FROM iranga')->fetchColumn();

// Nuoroda į kitą puslapį išlaikant filtrus.
function puslapio_nuoroda($nr)
{
    return 'index.php?' . http_build_query(array_merge($_GET, ['psl' => $nr]));
}

$pavadinimas = 'Katalogas';
$aktyvus = 'katalogas';
require 'includes/virsus.php';
?>
<div class="katalogo-virsus">
    <div>
        <div class="etikete"><?= $visos_irangos ?> VIENETAI · <?= count($kategorijos) ?> KATEGORIJOS</div>
        <h1>Renginių įranga nuomai</h1>
    </div>
    <form class="paieska" method="get">
        <input type="search" name="q" value="<?= e($paieska) ?>" placeholder="Ieškoti įrangos pagal pavadinimą">
    </form>
</div>

<div class="katalogas">
    <form class="filtrai" method="get">
        <input type="hidden" name="q" value="<?= e($paieska) ?>">
        <div class="etikete">KATEGORIJA</div>
        <?php foreach ($kategorijos as $k): ?>
            <label class="zymimasis">
                <input type="checkbox" name="kat[]" value="<?= $k['kategorijos_id'] ?>"
                    <?= in_array($k['kategorijos_id'], $pasirinktos) ? 'checked' : '' ?>>
                <?= e($k['pavadinimas']) ?> <span class="pilka"><?= $k['kiekis'] ?></span>
            </label>
        <?php endforeach; ?>

        <div class="etikete">PAROS KAINA, €</div>
        <div class="eilute">
            <input type="number" name="nuo" min="0" step="1" placeholder="Nuo" value="<?= e($kaina_nuo) ?>">
            <input type="number" name="iki" min="0" step="1" placeholder="Iki" value="<?= e($kaina_iki) ?>">
        </div>

        <div class="etikete">RIKIUOTI</div>
        <select name="rikiuoti">
            <option value="pavadinimas" <?= $rikiuoti === 'pavadinimas' ? 'selected' : '' ?>>Pagal pavadinimą</option>
            <option value="kaina_didejant" <?= $rikiuoti === 'kaina_didejant' ? 'selected' : '' ?>>Kaina didėjant</option>
            <option value="kaina_mazejant" <?= $rikiuoti === 'kaina_mazejant' ? 'selected' : '' ?>>Kaina mažėjant</option>
        </select>

        <button class="mygtukas pilnas">Rodyti rezultatus</button>
    </form>

    <div>
        <?php if ($kainos_klaida): ?>
            <div class="juosta juosta-klaida"><?= e($kainos_klaida) ?></div>
        <?php endif; ?>
        <?php if (!$iranga): ?>
            <p class="tuscia">Pagal pasirinktus kriterijus įrangos nerasta.</p>
        <?php endif; ?>
        <div class="korteles">
            <?php foreach ($iranga as $i): ?>
                <?php $nuotrauka = pirma_nuotrauka($i['irangos_id']); ?>
                <a class="kortele" href="iranga.php?id=<?= $i['irangos_id'] ?>">
                    <div class="nuotrauka">
                        <?php if ($nuotrauka): ?><img src="<?= e($nuotrauka) ?>" alt=""><?php endif; ?>
                    </div>
                    <div class="etikete pilka"><?= e($i['kategorija']) ?></div>
                    <div class="korteles-pavadinimas"><?= e($i['pavadinimas']) ?></div>
                    <div class="korteles-apacia">
                        <span class="kaina"><?= kaina($i['paros_kaina']) ?> / para</span>
                        <span class="etikete">Peržiūrėti →</span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($puslapiu > 1): ?>
            <div class="puslapiai">
                <?php for ($nr = 1; $nr <= $puslapiu; $nr++): ?>
                    <a class="meniu <?= $nr === $puslapis ? 'aktyvus' : '' ?>" href="<?= e(puslapio_nuoroda($nr)) ?>"><?= $nr ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require 'includes/apacia.php'; ?>

<?php
// Administratorius: įrangos pridėjimas ir redagavimas, nuotraukų įkėlimas ir šalinimas.
require 'includes/funkcijos.php';
reikia_administratoriaus();

$id = (int)($_GET['id'] ?? 0);
$iranga = ['pavadinimas' => '', 'kategorijos_id' => '', 'aprasymas' => '', 'technines_charakteristikos' => '', 'paros_kaina' => '', 'bendras_kiekis' => ''];

if ($id) {
    $st = db()->prepare('SELECT * FROM iranga WHERE irangos_id = ?');
    $st->execute([$id]);
    $iranga = $st->fetch();
    if (!$iranga) {
        exit('Įranga nerasta.');
    }
}

// Nuotraukos šalinimas.
if (isset($_POST['salinti_nuotrauka'])) {
    $st = db()->prepare('SELECT failo_kelias FROM irangos_nuotraukos WHERE nuotraukos_id = ? AND irangos_id = ?');
    $st->execute([(int)$_POST['salinti_nuotrauka'], $id]);
    $kelias = $st->fetchColumn();
    if ($kelias) {
        @unlink(__DIR__ . '/' . $kelias);
        db()->prepare('DELETE FROM irangos_nuotraukos WHERE nuotraukos_id = ?')->execute([(int)$_POST['salinti_nuotrauka']]);
        pranesimas('Nuotrauka pašalinta.');
    }
    nukreipti("admin_iranga_forma.php?id=$id");
}

$klaidos = [];

// Jei įkeltas failas viršija serverio ribą (post_max_size), PHP formos duomenų nepateikia visai.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $klaidos['nuotraukos'] = 'Leidžiamos tik JPG ir PNG nuotraukos iki 5 MB.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($iranga as $raktas => $_) {
        $iranga[$raktas] = trim($_POST[$raktas] ?? '');
    }

    if ($iranga['pavadinimas'] === '' || mb_strlen($iranga['pavadinimas']) > 100) {
        $klaidos['pavadinimas'] = 'Įveskite pavadinimą (iki 100 simbolių).';
    }
    $kategorija = db()->prepare('SELECT COUNT(*) FROM kategorijos WHERE kategorijos_id = ?');
    $kategorija->execute([(int)$iranga['kategorijos_id']]);
    if (!$kategorija->fetchColumn()) {
        $klaidos['kategorijos_id'] = 'Pasirinkite kategoriją.';
    }
    if (!is_numeric($iranga['paros_kaina']) || $iranga['paros_kaina'] <= 0) {
        $klaidos['paros_kaina'] = 'Kaina turi būti teigiamas skaičius.';
    }
    if (!ctype_digit($iranga['bendras_kiekis'])) {
        $klaidos['bendras_kiekis'] = 'Kiekis turi būti sveikasis skaičius, ne mažesnis nei 0.';
    }

    // Įkeltų nuotraukų tikrinimas: tik JPG ir PNG, iki 5 MB.
    $nuotraukos = [];
    foreach ($_FILES['nuotraukos']['tmp_name'] ?? [] as $nr => $laikinas) {
        if ($_FILES['nuotraukos']['error'][$nr] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $tipas = $laikinas ? mime_content_type($laikinas) : '';
        if (!in_array($tipas, ['image/jpeg', 'image/png']) || $_FILES['nuotraukos']['size'][$nr] > 5 * 1024 * 1024) {
            $klaidos['nuotraukos'] = 'Leidžiamos tik JPG ir PNG nuotraukos iki 5 MB.';
        } else {
            $nuotraukos[] = [$laikinas, $tipas === 'image/png' ? 'png' : 'jpg'];
        }
    }

    if (!$klaidos) {
        $reiksmes = [
            $iranga['pavadinimas'], (int)$iranga['kategorijos_id'], $iranga['aprasymas'],
            $iranga['technines_charakteristikos'], $iranga['paros_kaina'], (int)$iranga['bendras_kiekis'],
        ];
        if ($id) {
            db()->prepare(
                'UPDATE iranga SET pavadinimas = ?, kategorijos_id = ?, aprasymas = ?, technines_charakteristikos = ?,
                 paros_kaina = ?, bendras_kiekis = ? WHERE irangos_id = ?'
            )->execute(array_merge($reiksmes, [$id]));
        } else {
            db()->prepare(
                'INSERT INTO iranga (pavadinimas, kategorijos_id, aprasymas, technines_charakteristikos, paros_kaina, bendras_kiekis)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute($reiksmes);
            $id = (int)db()->lastInsertId();
        }

        foreach ($nuotraukos as [$laikinas, $pletinys]) {
            $kelias = 'nuotraukos/' . bin2hex(random_bytes(8)) . '.' . $pletinys;
            move_uploaded_file($laikinas, __DIR__ . '/' . $kelias);
            db()->prepare('INSERT INTO irangos_nuotraukos (irangos_id, failo_kelias) VALUES (?, ?)')->execute([$id, $kelias]);
        }

        pranesimas('Įrangos duomenys išsaugoti.');
        nukreipti('admin_iranga.php');
    }
}

$kategorijos = db()->query('SELECT * FROM kategorijos ORDER BY kategorijos_id')->fetchAll();
$esamos = [];
if ($id) {
    $st = db()->prepare('SELECT * FROM irangos_nuotraukos WHERE irangos_id = ? ORDER BY nuotraukos_id');
    $st->execute([$id]);
    $esamos = $st->fetchAll();
}

function klaida($raktas, $klaidos)
{
    if (isset($klaidos[$raktas])) {
        echo '<span class="lauko-klaida">' . e($klaidos[$raktas]) . '</span>';
    }
}

$pavadinimas = $id ? 'Įrangos redagavimas' : 'Nauja įranga';
$aktyvus = 'admin_iranga';
require 'includes/virsus.php';
?>
<div class="etikete kelias"><a href="admin_iranga.php">Įranga</a> / <?= $id ? 'Redaguoti' : 'Pridėti' ?></div>
<h1><?= $id ? 'Redaguoti įrangą' : 'Pridėti įrangą' ?></h1>

<form class="irangos-forma" method="post" enctype="multipart/form-data" novalidate>
    <div>
        <label><span class="etikete">PAVADINIMAS</span>
            <input name="pavadinimas" value="<?= e($iranga['pavadinimas']) ?>" class="<?= isset($klaidos['pavadinimas']) ? 'klaidingas' : '' ?>">
            <?php klaida('pavadinimas', $klaidos); ?>
        </label>
        <label><span class="etikete">KATEGORIJA</span>
            <select name="kategorijos_id" class="<?= isset($klaidos['kategorijos_id']) ? 'klaidingas' : '' ?>">
                <option value="">— Pasirinkite —</option>
                <?php foreach ($kategorijos as $k): ?>
                    <option value="<?= $k['kategorijos_id'] ?>" <?= (int)$iranga['kategorijos_id'] === (int)$k['kategorijos_id'] ? 'selected' : '' ?>><?= e($k['pavadinimas']) ?></option>
                <?php endforeach; ?>
            </select>
            <?php klaida('kategorijos_id', $klaidos); ?>
        </label>
        <div class="eilute">
            <label><span class="etikete">PAROS KAINA, €</span>
                <input name="paros_kaina" type="number" step="0.01" value="<?= e($iranga['paros_kaina']) ?>" class="<?= isset($klaidos['paros_kaina']) ? 'klaidingas' : '' ?>">
                <?php klaida('paros_kaina', $klaidos); ?>
            </label>
            <label><span class="etikete">BENDRAS KIEKIS</span>
                <input name="bendras_kiekis" type="number" min="0" value="<?= e($iranga['bendras_kiekis']) ?>" class="<?= isset($klaidos['bendras_kiekis']) ? 'klaidingas' : '' ?>">
                <?php klaida('bendras_kiekis', $klaidos); ?>
            </label>
        </div>
        <label><span class="etikete">APRAŠYMAS</span>
            <textarea name="aprasymas" rows="4"><?= e($iranga['aprasymas']) ?></textarea>
        </label>
        <label><span class="etikete">TECHNINĖS CHARAKTERISTIKOS (kiekviena eilutėje: „Savybė: reikšmė“)</span>
            <textarea name="technines_charakteristikos" rows="5"><?= e($iranga['technines_charakteristikos']) ?></textarea>
        </label>
    </div>

    <div>
        <div class="etikete">NUOTRAUKOS</div>
        <div class="miniatiuros">
            <?php foreach ($esamos as $n): ?>
                <div class="miniatiura">
                    <img src="<?= e($n['failo_kelias']) ?>" alt="">
                    <button class="mygtukas pavojingas" name="salinti_nuotrauka" value="<?= $n['nuotraukos_id'] ?>">✕</button>
                </div>
            <?php endforeach; ?>
        </div>
        <label class="ikelimas">
            <input type="file" name="nuotraukos[]" accept="image/jpeg,image/png" multiple onchange="tikrintiDydi(this)">
            <span class="etikete pilka">JPG, PNG IKI 5 MB</span>
        </label>
        <?php klaida('nuotraukos', $klaidos); ?>
    </div>

    <div class="formos-mygtukai">
        <a class="mygtukas antrinis" href="admin_iranga.php">Atšaukti</a>
        <button class="mygtukas">Išsaugoti</button>
    </div>
</form>

<script>
    // Per didelės nuotraukos atmetamos dar naršyklėje, kad nebūtų siunčiamos į serverį.
    function tikrintiDydi(laukas) {
        for (const failas of laukas.files) {
            if (failas.size > 5 * 1024 * 1024) {
                alert('Leidžiamos tik JPG ir PNG nuotraukos iki 5 MB.');
                laukas.value = '';
                return;
            }
        }
    }
</script>
<?php require 'includes/apacia.php'; ?>

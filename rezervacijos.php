<?php
// Kliento rezervacijų sąrašas ir atšaukimas.
require 'includes/funkcijos.php';
reikia_prisijungti();

$vartotojo_id = vartotojas()['vartotojo_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Imama tik šio kliento rezervacija – svetimų rezervacijų atšaukti negalima.
    $st = db()->prepare('SELECT * FROM rezervacijos WHERE rezervacijos_id = ? AND vartotojo_id = ?');
    $st->execute([(int)$_POST['rezervacijos_id'], $vartotojo_id]);
    $r = $st->fetch();

    if (!$r) {
        pranesimas('Rezervacija nerasta.', 'klaida');
    } elseif (!galima_atsaukti($r)) {
        pranesimas('Rezervacijos atšaukti nebegalima – iki nuomos pradžios liko mažiau nei 24 val.', 'klaida');
    } else {
        db()->prepare("UPDATE rezervacijos SET busena = 'atsaukta' WHERE rezervacijos_id = ?")->execute([$r['rezervacijos_id']]);
        pranesti_apie_rezervacija($r['rezervacijos_id']);
        pranesimas("Rezervacija Nr. {$r['rezervacijos_id']} atšaukta.");
    }
    nukreipti('rezervacijos.php');
}

$st = db()->prepare(
    "SELECT r.*, GROUP_CONCAT(CONCAT(i.pavadinimas, ' × ', ri.kiekis) SEPARATOR ', ') AS iranga
     FROM rezervacijos r
     JOIN rezervacijos_iranga ri ON ri.rezervacijos_id = r.rezervacijos_id
     JOIN iranga i ON i.irangos_id = ri.irangos_id
     WHERE r.vartotojo_id = ?
     GROUP BY r.rezervacijos_id ORDER BY r.rezervacijos_id DESC"
);
$st->execute([$vartotojo_id]);
$rezervacijos = $st->fetchAll();

$pavadinimas = 'Mano rezervacijos';
$aktyvus = 'rezervacijos';
require 'includes/virsus.php';
?>
<h1>Mano rezervacijos</h1>

<?php if (!$rezervacijos): ?>
    <p class="tuscia">Rezervacijų dar neturite. <a href="index.php">Peržiūrėti katalogą →</a></p>
<?php else: ?>
    <table class="lentele">
        <tr><th>Nr.</th><th>Įranga</th><th>Datos</th><th>Kaina</th><th>Būsena</th><th></th></tr>
        <?php foreach ($rezervacijos as $r): ?>
            <tr>
                <td class="etikete">#<?= $r['rezervacijos_id'] ?></td>
                <td><?= e($r['iranga']) ?></td>
                <td class="nelauzyti"><?= $r['pradzios_data'] ?> – <?= $r['pabaigos_data'] ?></td>
                <td class="nelauzyti"><?= kaina(rezervacijos_kaina($r['rezervacijos_id'])) ?></td>
                <td><?= busenos_zyme($r['busena']) ?></td>
                <td>
                    <?php if (galima_atsaukti($r)): ?>
                        <form method="post" onsubmit="return confirm('Ar tikrai atšaukti rezervaciją?')">
                            <input type="hidden" name="rezervacijos_id" value="<?= $r['rezervacijos_id'] ?>">
                            <button class="mygtukas pavojingas">Atšaukti</button>
                        </form>
                    <?php else: ?>—<?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>
<?php require 'includes/apacia.php'; ?>

<?php
// Bendros funkcijos, naudojamos visuose puslapiuose.
require_once __DIR__ . '/config.php';

session_start();

// Grąžina prisijungimą prie duomenų bazės (sukuriamas vieną kartą).
function db()
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    }
    return $pdo;
}

// Apsauga nuo XSS: tekstas išvedamas tik per šią funkciją.
function e($tekstas)
{
    return htmlspecialchars((string)$tekstas, ENT_QUOTES, 'UTF-8');
}

function nukreipti($adresas)
{
    header('Location: ' . $adresas);
    exit;
}

// ---------- Prisijungęs vartotojas ir teisės ----------

function vartotojas()
{
    return $_SESSION['vartotojas'] ?? null;
}

function ar_administratorius()
{
    return vartotojas() && vartotojas()['role'] === 'administratorius';
}

function reikia_prisijungti()
{
    if (!vartotojas()) {
        pranesimas('Prisijunkite, kad galėtumėte tęsti.', 'klaida');
        nukreipti('prisijungti.php');
    }
}

function reikia_administratoriaus()
{
    reikia_prisijungti();
    if (!ar_administratorius()) {
        http_response_code(403);
        exit('Neturite teisės matyti šio puslapio.');
    }
}

// ---------- Pranešimai puslapio viršuje ----------

function pranesimas($tekstas, $tipas = 'sekme')
{
    $_SESSION['pranesimas'] = ['tekstas' => $tekstas, 'tipas' => $tipas];
}

function paimti_pranesima()
{
    $p = $_SESSION['pranesimas'] ?? null;
    unset($_SESSION['pranesimas']);
    return $p;
}

// ---------- Rezervavimo logika ----------

// Dienų skaičius įskaitant pradžios ir pabaigos dienas.
function dienu_skaicius($nuo, $iki)
{
    return (int)((strtotime($iki) - strtotime($nuo)) / 86400) + 1;
}

// Kiek įrangos vienetų laisva nurodytu laikotarpiu.
// Užimtą kiekį sudaro pateiktos ir patvirtintos rezervacijos, kurių datos persidengia.
function laisvas_kiekis($irangos_id, $nuo, $iki)
{
    $bendras = db()->prepare('SELECT bendras_kiekis FROM iranga WHERE irangos_id = ?');
    $bendras->execute([$irangos_id]);
    $kiekis = (int)$bendras->fetchColumn();

    $uzimta = db()->prepare(
        "SELECT COALESCE(SUM(ri.kiekis), 0)
         FROM rezervacijos_iranga ri
         JOIN rezervacijos r ON r.rezervacijos_id = ri.rezervacijos_id
         WHERE ri.irangos_id = ?
           AND r.busena IN ('pateikta', 'patvirtinta')
           AND r.pradzios_data <= ? AND r.pabaigos_data >= ?"
    );
    $uzimta->execute([$irangos_id, $iki, $nuo]);

    return max(0, $kiekis - (int)$uzimta->fetchColumn());
}

// Tikrina nuomos datas. Grąžina klaidos tekstą arba null, jei datos teisingos.
function tikrinti_datas($nuo, $iki)
{
    if ($nuo === '' || $iki === '') {
        return 'Nurodykite nuomos pradžios ir pabaigos datas.';
    }
    if (!strtotime($nuo) || !strtotime($iki)) {
        return 'Neteisingas datos formatas.';
    }
    if ($nuo < date('Y-m-d')) {
        return 'Nuomos pradžia negali būti praeityje.';
    }
    if ($iki < $nuo) {
        return 'Nuomos pabaiga negali būti ankstesnė už pradžią.';
    }
    return null;
}

// Rezervacijos kaina: paros kaina (rezervavimo metu) × dienos × kiekis, sumuojama per visą įrangą.
function rezervacijos_kaina($rezervacijos_id)
{
    $st = db()->prepare(
        "SELECT SUM(ri.paros_kaina * ri.kiekis * (DATEDIFF(r.pabaigos_data, r.pradzios_data) + 1))
         FROM rezervacijos r
         JOIN rezervacijos_iranga ri ON ri.rezervacijos_id = r.rezervacijos_id
         WHERE r.rezervacijos_id = ?"
    );
    $st->execute([$rezervacijos_id]);
    return (float)$st->fetchColumn();
}

// Klientas gali atšaukti rezervaciją, jei ji aktyvi ir iki pradžios liko daugiau nei 24 val.
function galima_atsaukti($rezervacija)
{
    $aktyvi = in_array($rezervacija['busena'], ['pateikta', 'patvirtinta']);
    return $aktyvi && strtotime($rezervacija['pradzios_data']) - time() > 24 * 3600;
}

// ---------- El. laiškai ----------

// Kūrimo aplinkoje laiškai įrašomi į failą laiskai/laiskai.log.
// Serveryje šią funkciją galima pakeisti PHP mail() arba SMTP siuntimu.
function siusti_laiska($kam, $tema, $tekstas)
{
    $irasas = "----\nData: " . date('Y-m-d H:i:s') . "\nKam: $kam\nTema: $tema\n\n$tekstas\n";
    file_put_contents(__DIR__ . '/../laiskai/laiskai.log', $irasas, FILE_APPEND);
}

function pranesti_apie_rezervacija($rezervacijos_id)
{
    $st = db()->prepare(
        'SELECT r.*, v.el_pastas, v.vardas FROM rezervacijos r
         JOIN vartotojai v ON v.vartotojo_id = r.vartotojo_id WHERE r.rezervacijos_id = ?'
    );
    $st->execute([$rezervacijos_id]);
    $r = $st->fetch();

    $tekstas = "Sveiki, {$r['vardas']},\n\n"
        . "Jūsų rezervacijos Nr. {$r['rezervacijos_id']} būsena: " . busenos_pavadinimas($r['busena']) . ".\n"
        . "Nuomos laikotarpis: {$r['pradzios_data']} – {$r['pabaigos_data']}.\n"
        . 'Kaina: ' . kaina(rezervacijos_kaina($rezervacijos_id)) . "\n\nĮrangos nuoma";
    siusti_laiska($r['el_pastas'], 'Rezervacija Nr. ' . $r['rezervacijos_id'], $tekstas);
}

// ---------- Slaptažodžio atkūrimas (be atskiros lentelės) ----------
// Nuoroda pasirašoma raktu ir apima dabartinę slaptažodžio maišą,
// todėl pakeitus slaptažodį ji nebegalioja, o po 1 val. baigiasi jos laikas.

function atkurimo_zenklas($el_pastas, $maisa, $galioja_iki)
{
    return hash_hmac('sha256', $el_pastas . '|' . $maisa . '|' . $galioja_iki, SLAPTAS_RAKTAS);
}

// ---------- Rodymo pagalbinės funkcijos ----------

function kaina($suma)
{
    return number_format($suma, 2, ',', ' ') . ' €';
}

function busenos_pavadinimas($busena)
{
    $pavadinimai = [
        'pateikta' => 'Pateikta',
        'patvirtinta' => 'Patvirtinta',
        'atmesta' => 'Atmesta',
        'atsaukta' => 'Atšaukta',
        'uzbaigta' => 'Užbaigta',
    ];
    return $pavadinimai[$busena] ?? $busena;
}

function busenos_zyme($busena)
{
    return '<span class="busena busena-' . e($busena) . '">' . e(busenos_pavadinimas($busena)) . '</span>';
}

// Pirmoji įrangos nuotrauka arba null.
function pirma_nuotrauka($irangos_id)
{
    $st = db()->prepare('SELECT failo_kelias FROM irangos_nuotraukos WHERE irangos_id = ? ORDER BY nuotraukos_id LIMIT 1');
    $st->execute([$irangos_id]);
    return $st->fetchColumn() ?: null;
}

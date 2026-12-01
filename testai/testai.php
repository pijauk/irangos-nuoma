<?php
// Automatiniai funkciniai testai pagal testavimo dokumento (5 dalis) atvejus TA-01–TA-16, TA-19, TA-20.
// Paleidimas (kai veikia svetainė adresu http://localhost:8000):
//   php testai/testai.php
// Dėmesio: testai iš naujo sukuria duomenų bazę su bandomaisiais duomenimis.

const ADRESAS = 'http://localhost:8000/';

require __DIR__ . '/../includes/config.php';

$rezultatai = [];

// ---------- Pagalbinės funkcijos ----------

function db()
{
    static $pdo;
    $pdo ??= new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    return $pdo;
}

function reiksme($sql, $parametrai = [])
{
    $st = db()->prepare($sql);
    $st->execute($parametrai);
    return $st->fetchColumn();
}

// HTTP užklausa. Kiekvienas „vartotojas“ turi savo slapukų failą (sesiją).
function uzklausa($vartotojas, $kelias, $duomenys = null, $failai = null)
{
    $c = curl_init(ADRESAS . $kelias);
    $slapukai = sys_get_temp_dir() . "/testai_$vartotojas.txt";
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_COOKIEJAR => $slapukai,
        CURLOPT_COOKIEFILE => $slapukai,
    ]);
    if ($duomenys !== null || $failai !== null) {
        curl_setopt($c, CURLOPT_POST, true);
        curl_setopt($c, CURLOPT_POSTFIELDS, $failai ? array_merge($duomenys, $failai) : http_build_query($duomenys));
    }
    $atsakymas = curl_exec($c);
    $GLOBALS['paskutinis_kodas'] = curl_getinfo($c, CURLINFO_HTTP_CODE);
    $GLOBALS['paskutinis_adresas'] = curl_getinfo($c, CURLINFO_EFFECTIVE_URL);
    return $atsakymas;
}

function prisijungti($vartotojas, $el_pastas, $slaptazodis)
{
    @unlink(sys_get_temp_dir() . "/testai_$vartotojas.txt");
    return uzklausa($vartotojas, 'prisijungti.php', ['el_pastas' => $el_pastas, 'slaptazodis' => $slaptazodis]);
}

// Patikrinimas: įrašomas į rezultatų sąrašą ir išvedamas ekrane.
function tikrinti($atvejis, $aprasymas, $salyga)
{
    global $rezultatai;
    $rezultatai[$atvejis][] = $salyga;
    echo ($salyga ? '  OK    ' : '  KLAIDA') . " $atvejis: $aprasymas\n";
}

// Puslapis be techninių PHP ar duomenų bazės klaidų.
function be_klaidu($html)
{
    return $html !== false && !preg_match('/Fatal error|Warning:|Uncaught|SQLSTATE|Notice:/', $html);
}

function irangos_id($pavadinimas)
{
    return (int)reiksme('SELECT irangos_id FROM iranga WHERE pavadinimas = ?', [$pavadinimas]);
}

function vartotojo_id($el_pastas)
{
    return (int)reiksme('SELECT vartotojo_id FROM vartotojai WHERE el_pastas = ?', [$el_pastas]);
}

// Sukuria rezervaciją tiesiai duomenų bazėje (testo pradiniai duomenys).
function sukurti_rezervacija($el_pastas, $iranga, $kiekis, $nuo, $iki, $busena)
{
    db()->prepare('INSERT INTO rezervacijos (vartotojo_id, pradzios_data, pabaigos_data, busena) VALUES (?, ?, ?, ?)')
        ->execute([vartotojo_id($el_pastas), $nuo, $iki, $busena]);
    $id = (int)db()->lastInsertId();
    db()->prepare('INSERT INTO rezervacijos_iranga (rezervacijos_id, irangos_id, kiekis, paros_kaina)
                   SELECT ?, irangos_id, ?, paros_kaina FROM iranga WHERE irangos_id = ?')
        ->execute([$id, $kiekis, irangos_id($iranga)]);
    return $id;
}

// Pradiniai duomenys kiekvienam testui: rezervacijos išvalomos.
function isvalyti_rezervacijas()
{
    db()->exec('DELETE FROM rezervacijos');
}

function laisva_puslapyje($html)
{
    return preg_match('/laisva (\d+) vnt/u', $html, $m) ? (int)$m[1] : null;
}

function laisku_kiekis()
{
    $failas = __DIR__ . '/../laiskai/laiskai.log';
    return file_exists($failas) ? substr_count(file_get_contents($failas), "----\n") : 0;
}

function paskutinis_laiskas()
{
    $laiskai = explode("----\n", file_get_contents(__DIR__ . '/../laiskai/laiskai.log'));
    return end($laiskai);
}

// ---------- Duomenų bazės paruošimas ----------

echo "Kuriama duomenų bazė su bandomaisiais duomenimis...\n";
exec('mysql -u ' . DB_USER . ' < ' . escapeshellarg(__DIR__ . '/../duomenu_baze.sql'), $_, $kodas);
if ($kodas !== 0) {
    exit("Nepavyko sukurti duomenų bazės.\n");
}
@unlink(__DIR__ . '/../laiskai/laiskai.log');

$JBL = irangos_id('JBL PRX815');
$SHURE = irangos_id('Shure SLX24 belaidis mikrofonas');
$X32 = irangos_id('Behringer X32');
$PAR = irangos_id('LED PAR prožektorius');

// ---------- TA-01 Registracija ----------
echo "\nTA-01 Registracija\n";
$html = uzklausa('svecias', 'registruotis.php', [
    'vardas' => 'Jonas', 'pavarde' => 'Jonaitis', 'el_pastas' => 'jonas.test@test.lt', 'telefonas' => '+37060000001',
    'slaptazodis' => 'Testas123!', 'slaptazodis2' => 'Testas123!', 'sutinku' => '1',
]);
tikrinti('TA-01', 'teisingi duomenys – paskyra sukurta su role „klientas“',
    reiksme("SELECT role FROM vartotojai WHERE el_pastas = 'jonas.test@test.lt'") === 'klientas');
tikrinti('TA-01', 'rodomas sėkmės pranešimas ir nukreipiama į prisijungimą',
    str_contains($html, 'Registracija sėkminga') && str_contains($GLOBALS['paskutinis_adresas'], 'prisijungti.php'));
tikrinti('TA-01', 'slaptažodis saugomas bcrypt maiša',
    str_starts_with(reiksme("SELECT slaptazodzio_maisa FROM vartotojai WHERE el_pastas = 'jonas.test@test.lt'"), '$2y$'));
$html = uzklausa('svecias', 'registruotis.php', ['vardas' => 'Jonas', 'pavarde' => 'J', 'el_pastas' => 'klientas1@test.lt',
    'telefonas' => '+37060000001', 'slaptazodis' => 'Testas123!', 'slaptazodis2' => 'Testas123!', 'sutinku' => '1']);
tikrinti('TA-01', 'jau užregistruotas el. paštas atmetamas', str_contains($html, 'jau užregistruotas'));
$html = uzklausa('svecias', 'registruotis.php', ['vardas' => 'Jonas', 'pavarde' => 'J', 'el_pastas' => 'jonas.test',
    'telefonas' => '', 'slaptazodis' => 'Testas123!', 'slaptazodis2' => 'Testas123!', 'sutinku' => '1']);
tikrinti('TA-01', 'neteisingas el. paštas ir tuščias telefonas – klaidos prie laukų',
    str_contains($html, 'Neteisingas el. pašto adresas') && str_contains($html, 'Neteisingas telefono numeris'));
$html = uzklausa('svecias', 'registruotis.php', ['vardas' => str_repeat('A', 300), 'pavarde' => '', 'el_pastas' => '',
    'telefonas' => '', 'slaptazodis' => '123', 'slaptazodis2' => '123']);
tikrinti('TA-01', 'tušti laukai, trumpas slaptažodis, 300 simbolių vardas – paskyra nesukuriama',
    str_contains($html, 'Slaptažodis per trumpas') && str_contains($html, 'iki 50 simbolių') && be_klaidu($html)
    && reiksme('SELECT COUNT(*) FROM vartotojai') == 4);

// ---------- TA-02 Prisijungimas ir rolės ----------
echo "\nTA-02 Prisijungimas, atsijungimas ir rolės\n";
$html = prisijungti('klientas1', 'klientas1@test.lt', 'Blogas1');
tikrinti('TA-02', 'neteisingas slaptažodis – klaidos pranešimas', str_contains($html, 'Neteisingas el. pašto adresas arba slaptažodis'));
$html = prisijungti('klientas1', '', '');
tikrinti('TA-02', 'tušti laukai – prisijungti nepavyksta', str_contains($html, 'Neteisingas el. pašto'));
$html = prisijungti('klientas1', 'klientas1@test.lt', 'Klientas123!');
tikrinti('TA-02', 'klientas prisijungia, mato „Mano rezervacijos“, nemato administravimo meniu',
    str_contains($html, 'Mano rezervacijos') && !str_contains($html, 'admin_iranga.php'));
$html = prisijungti('admin', 'admin@test.lt', 'Admin123!');
tikrinti('TA-02', 'administratorius nukreipiamas į rezervacijų valdymą, mato administravimo meniu',
    str_contains($GLOBALS['paskutinis_adresas'], 'admin_rezervacijos.php') && str_contains($html, 'admin_iranga.php'));
$html = uzklausa('admin', 'atsijungti.php');
tikrinti('TA-02', 'atsijungus rodomas mygtukas „Prisijungti“', str_contains($html, 'prisijungti.php') && str_contains($html, 'Jūs atsijungėte'));
uzklausa('admin', 'admin_rezervacijos.php');
tikrinti('TA-02', 'atsijungus administravimo puslapis nepasiekiamas', str_contains($GLOBALS['paskutinis_adresas'], 'prisijungti.php'));

// ---------- TA-03 Slaptažodžio atkūrimas ----------
echo "\nTA-03 Slaptažodžio atkūrimas\n";
$html = uzklausa('svecias', 'slaptazodis.php', ['el_pastas' => 'klientas2@test.lt']);
tikrinti('TA-03', 'rodomas pranešimas apie išsiųstą nuorodą', str_contains($html, 'išsiuntėme slaptažodžio atkūrimo nuorodą'));
preg_match('#naujas_slaptazodis\.php\?\S+#', paskutinis_laiskas(), $m);
$nuoroda = $m[0] ?? '';
tikrinti('TA-03', 'laiške yra atkūrimo nuoroda', $nuoroda !== '');
uzklausa('svecias', $nuoroda, ['slaptazodis' => 'Naujas456!', 'slaptazodis2' => 'Naujas456!']);
tikrinti('TA-03', 'prisijungti pavyksta su nauju slaptažodžiu',
    str_contains(prisijungti('klientas2', 'klientas2@test.lt', 'Naujas456!'), 'Mano rezervacijos'));
tikrinti('TA-03', 'su senuoju slaptažodžiu prisijungti nepavyksta',
    str_contains(prisijungti('x', 'klientas2@test.lt', 'Klientas123!'), 'Neteisingas el. pašto'));
$html = uzklausa('svecias', $nuoroda);
tikrinti('TA-03', 'panaudota nuoroda nebegalioja', str_contains($html, 'nebegalioja'));
$laiskai_pries = laisku_kiekis();
$html = uzklausa('svecias', 'slaptazodis.php', ['el_pastas' => 'nera@test.lt']);
tikrinti('TA-03', 'neregistruotam el. paštui laiškas nesiunčiamas, rodomas bendras pranešimas',
    laisku_kiekis() === $laiskai_pries && str_contains($html, 'Jei šis el. pašto adresas registruotas'));
$html = uzklausa('svecias', 'naujas_slaptazodis.php?el=klientas2@test.lt&iki=9999999999&z=pakeista');
tikrinti('TA-03', 'pakeista nuoroda atmetama su klaidos pranešimu', str_contains($html, 'nebegalioja') && be_klaidu($html));
db()->prepare("UPDATE vartotojai SET slaptazodzio_maisa = ? WHERE el_pastas = 'klientas2@test.lt'")
    ->execute([password_hash('Klientas123!', PASSWORD_BCRYPT)]);

// ---------- TA-04 Katalogas ir įrangos puslapis ----------
echo "\nTA-04 Katalogas ir įrangos puslapis\n";
@unlink(sys_get_temp_dir() . '/testai_svecias.txt');
$html = uzklausa('svecias', 'index.php');
tikrinti('TA-04', 'rodomos 5 kategorijos', substr_count($html, 'name="kat[]"') === 5);
tikrinti('TA-04', 'įranga rodoma kortelėmis su kategorija, pavadinimu ir kaina',
    str_contains($html, 'class="kortele"') && str_contains($html, 'JBL PRX815') && str_contains($html, '/ para'));
$visos_tinka = true;
foreach (db()->query('SELECT kategorijos_id FROM kategorijos')->fetchAll(PDO::FETCH_COLUMN) as $kat) {
    $html = uzklausa('svecias', "index.php?kat[]=$kat");
    $tikėtina = (int)reiksme('SELECT COUNT(*) FROM iranga WHERE kategorijos_id = ?', [$kat]);
    $visos_tinka = $visos_tinka && substr_count($html, 'class="kortele"') === min(12, $tikėtina);
}
tikrinti('TA-04', 'pasirinkus kiekvieną kategoriją rodoma tik jos įranga', $visos_tinka);
$html = uzklausa('svecias', "iranga.php?id=$JBL");
tikrinti('TA-04', 'įrangos puslapyje matoma kaina 40 €, kiekis 4 ir techninės charakteristikos',
    str_contains($html, '40,00 € / para') && str_contains($html, 'Bendras kiekis: 4') && str_contains($html, 'class="charakteristikos"'));
$html = uzklausa('svecias', "iranga.php?id=$JBL&nuo=2026-12-15&iki=2026-12-16&kiekis=1", ['nuo' => '2026-12-15', 'iki' => '2026-12-16', 'kiekis' => 1]);
tikrinti('TA-04', 'neprisijungus paspaudus „Rezervuoti“ nukreipiama į prisijungimą', str_contains($GLOBALS['paskutinis_adresas'], 'prisijungti.php'));
$html = uzklausa('svecias', 'iranga.php?id=9999');
tikrinti('TA-04', 'neegzistuojanti įranga – „Įranga nerasta“ ir nuoroda į katalogą',
    str_contains($html, 'Įranga nerasta') && str_contains($html, 'href="index.php"'));

// ---------- TA-05 Paieška, filtravimas, rikiavimas ----------
echo "\nTA-05 Paieška, filtravimas ir rikiavimas\n";
$html = uzklausa('svecias', 'index.php?q=JBL');
tikrinti('TA-05', 'paieška „JBL“ rodo tik JBL įrangą', substr_count($html, 'class="kortele"') === 2);
$html = uzklausa('svecias', 'index.php?q=mikrofon');
tikrinti('TA-05', 'paieška „mikrofon“ rodo įrangą su šiuo žodžiu pavadinime', substr_count($html, 'class="kortele"') === 1);
$html = uzklausa('svecias', 'index.php?q=xyz123');
tikrinti('TA-05', 'neradus rodomas pranešimas', str_contains($html, 'įrangos nerasta'));
$html = uzklausa('svecias', 'index.php?kat[]=1&nuo=20&iki=50&rikiuoti=kaina_didejant');
preg_match_all('/([\d,]+) € \/ para/u', $html, $m);
$kainos = array_map(fn($k) => (float)str_replace(',', '.', $k), $m[1]);
$surikiuota = $kainos;
sort($surikiuota);
tikrinti('TA-05', 'kategorija + kainos intervalas 20–50 € rodo tinkamą įrangą, surikiuotą pagal kainą',
    count($kainos) === 5 && $kainos === $surikiuota && min($kainos) >= 20 && max($kainos) <= 50);
$html = uzklausa('svecias', 'index.php?kat[]=1&nuo=20&iki=50&q=JBL');
tikrinti('TA-05', 'filtrai veikia kartu su paieška', substr_count($html, 'class="kortele"') === 2);
$html = uzklausa('svecias', 'index.php?q=');
tikrinti('TA-05', 'tuščia paieška rodo visą katalogą (pirmas puslapis)', substr_count($html, 'class="kortele"') === 12);
$html1 = uzklausa('svecias', 'index.php?q=' . str_repeat('a', 255));
$html2 = uzklausa('svecias', 'index.php?q=' . urlencode('%_*&'));
tikrinti('TA-05', '255 simbolių ir specialių simbolių paieška – „nerasta“, be klaidų',
    str_contains($html1, 'įrangos nerasta') && str_contains($html2, 'įrangos nerasta') && be_klaidu($html1) && be_klaidu($html2));
$html = uzklausa('svecias', 'index.php?nuo=50&iki=20');
tikrinti('TA-05', 'neteisingam kainos intervalui (nuo 50 iki 20) rodomas pranešimas', str_contains($html, 'Kaina „nuo“ negali būti didesnė'));

// ---------- TA-06 Laisvas kiekis ----------
echo "\nTA-06 Laisvo kiekio apskaičiavimas\n";
isvalyti_rezervacijas();
sukurti_rezervacija('klientas2@test.lt', 'JBL PRX815', 2, '2026-12-10', '2026-12-12', 'patvirtinta');
sukurti_rezervacija('klientas2@test.lt', 'JBL PRX815', 1, '2026-12-11', '2026-12-14', 'pateikta');
sukurti_rezervacija('klientas2@test.lt', 'JBL PRX815', 1, '2026-12-10', '2026-12-12', 'atmesta');
prisijungti('klientas1', 'klientas1@test.lt', 'Klientas123!');
$html = uzklausa('klientas1', "iranga.php?id=$JBL&nuo=2026-12-11&iki=2026-12-11&kiekis=1");
tikrinti('TA-06', '2026-12-11 laisva 1 vnt. (atmesta neskaičiuojama)', laisva_puslapyje($html) === 1);
$html = uzklausa('klientas1', "iranga.php?id=$JBL&nuo=2026-12-15&iki=2026-12-16&kiekis=1");
tikrinti('TA-06', '2026-12-15–16 laisva 4 vnt.', laisva_puslapyje($html) === 4);
$html0 = uzklausa('klientas1', "iranga.php?id=$JBL&nuo=2026-12-15&iki=2026-12-16&kiekis=0");
$html1 = uzklausa('klientas1', "iranga.php?id=$JBL&nuo=2026-12-15&iki=2026-12-16&kiekis=-1");
tikrinti('TA-06', 'kiekiui 0 ir −1 rodoma klaida, laisvas kiekis neskaičiuojamas',
    str_contains($html0, 'Kiekis turi būti') && str_contains($html1, 'Kiekis turi būti') && laisva_puslapyje($html0) === null);

// ---------- TA-07 Rezervacijos pateikimas ----------
echo "\nTA-07 Rezervacijos pateikimas\n";
isvalyti_rezervacijas();
$laiskai_pries = laisku_kiekis();
$html = uzklausa('klientas1', "iranga.php?id=$SHURE&nuo=2026-12-18&iki=2026-12-20&kiekis=2");
tikrinti('TA-07', 'parodoma kaina 60 € (10 € × 3 d. × 2 vnt.)', str_contains($html, '60,00 €'));
$html = uzklausa('klientas1', "iranga.php?id=$SHURE", ['nuo' => '2026-12-18', 'iki' => '2026-12-20', 'kiekis' => 2]);
tikrinti('TA-07', 'rezervacija išsaugota su būsena „Pateikta“',
    reiksme("SELECT busena FROM rezervacijos ORDER BY rezervacijos_id DESC LIMIT 1") === 'pateikta');
tikrinti('TA-07', 'parodomas patvirtinimas ir „Mano rezervacijos“ sąrašas',
    str_contains($html, 'pateikta. Patvirtinimas išsiųstas') && str_contains($html, '60,00 €'));
tikrinti('TA-07', 'klientui išsiųstas el. laiškas', laisku_kiekis() === $laiskai_pries + 1 && str_contains(paskutinis_laiskas(), 'klientas1@test.lt'));
sukurti_rezervacija('klientas2@test.lt', 'JBL PRX815', 1, '2026-12-18', '2026-12-19', 'pateikta');
$html = uzklausa('klientas1', 'rezervacijos.php');
tikrinti('TA-07', 'rodomos tik šio kliento rezervacijos', !str_contains($html, 'JBL PRX815'));
$pries = reiksme('SELECT COUNT(*) FROM rezervacijos');
$mh = curl_multi_init();
$rankenos = [];
foreach ([1, 2] as $_) {
    $c = curl_init(ADRESAS . "iranga.php?id=$SHURE");
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_COOKIEFILE => sys_get_temp_dir() . '/testai_klientas1.txt',
        CURLOPT_POSTFIELDS => http_build_query(['nuo' => '2026-12-24', 'iki' => '2026-12-25', 'kiekis' => 1])]);
    curl_multi_add_handle($mh, $c);
    $rankenos[] = $c;
}
do { curl_multi_exec($mh, $vyksta); } while ($vyksta);
tikrinti('TA-07', 'dvigubas „Rezervuoti“ paspaudimas išsaugo tik vieną rezervaciją',
    reiksme('SELECT COUNT(*) FROM rezervacijos') == $pries + 1);

// ---------- TA-08 Persidengiantys laikotarpiai ----------
echo "\nTA-08 Kiekis viršija laisvą kiekį\n";
isvalyti_rezervacijas();
sukurti_rezervacija('klientas1@test.lt', 'JBL PRX815', 3, '2026-12-20', '2026-12-22', 'patvirtinta');
prisijungti('klientas2', 'klientas2@test.lt', 'Klientas123!');
$html = uzklausa('klientas2', "iranga.php?id=$JBL", ['nuo' => '2026-12-20', 'iki' => '2026-12-22', 'kiekis' => 2]);
tikrinti('TA-08', 'visiškas persidengimas, 2 vnt. – klaida (laisva 1 iš 4), neišsaugoma',
    str_contains($html, 'viršija laisvą kiekį (1 iš 4') && reiksme('SELECT COUNT(*) FROM rezervacijos') == 1);
$html = uzklausa('klientas2', "iranga.php?id=$JBL", ['nuo' => '2026-12-22', 'iki' => '2026-12-24', 'kiekis' => 2]);
tikrinti('TA-08', 'dalinis persidengimas, 2 vnt. – klaida, neišsaugoma',
    str_contains($html, 'viršija laisvą kiekį (1 iš 4') && reiksme('SELECT COUNT(*) FROM rezervacijos') == 1);
uzklausa('klientas2', "iranga.php?id=$JBL", ['nuo' => '2026-12-22', 'iki' => '2026-12-24', 'kiekis' => 1]);
tikrinti('TA-08', '1 vnt. – rezervacija išsaugoma su būsena „Pateikta“',
    reiksme("SELECT COUNT(*) FROM rezervacijos WHERE busena = 'pateikta'") == 1);

// ---------- TA-09 Gretimi laikotarpiai ----------
echo "\nTA-09 Gretimi laikotarpiai\n";
isvalyti_rezervacijas();
sukurti_rezervacija('klientas2@test.lt', 'Behringer X32', 1, '2026-12-10', '2026-12-12', 'patvirtinta');
$html = uzklausa('klientas1', "iranga.php?id=$X32&nuo=2026-12-13&iki=2026-12-14&kiekis=1");
tikrinti('TA-09', 'laisva 1 vnt., kaina 90 €', laisva_puslapyje($html) === 1 && str_contains($html, '90,00 €'));
uzklausa('klientas1', "iranga.php?id=$X32", ['nuo' => '2026-12-13', 'iki' => '2026-12-14', 'kiekis' => 1]);
tikrinti('TA-09', 'rezervacija išsaugota', reiksme('SELECT COUNT(*) FROM rezervacijos') == 2);

// ---------- TA-10 Datų tikrinimas ----------
echo "\nTA-10 Datų tikrinimas\n";
$vakar = date('Y-m-d', strtotime('-1 day'));
$h1 = uzklausa('klientas1', "iranga.php?id=$JBL", ['nuo' => '2026-12-15', 'iki' => '2026-12-12', 'kiekis' => 1]);
$h2 = uzklausa('klientas1', "iranga.php?id=$JBL", ['nuo' => $vakar, 'iki' => '2026-12-12', 'kiekis' => 1]);
$h3 = uzklausa('klientas1', "iranga.php?id=$JBL", ['nuo' => '2026-12-15', 'iki' => '', 'kiekis' => 1]);
tikrinti('TA-10', 'pabaiga ankstesnė už pradžią – klaida', str_contains($h1, 'pabaiga negali būti ankstesnė'));
tikrinti('TA-10', 'pradžia praeityje – klaida', str_contains($h2, 'negali būti praeityje'));
tikrinti('TA-10', 'neįvesta pabaigos data – klaida', str_contains($h3, 'Nurodykite nuomos pradžios ir pabaigos datas'));
tikrinti('TA-10', 'nė viena rezervacija neišsaugota', reiksme('SELECT COUNT(*) FROM rezervacijos') == 2);

// ---------- TA-11 Atšaukimas likus daugiau nei 24 val. ----------
echo "\nTA-11 Rezervacijos atšaukimas\n";
isvalyti_rezervacijas();
$po5 = date('Y-m-d', strtotime('+5 days'));
$id = sukurti_rezervacija('klientas1@test.lt', 'Behringer X32', 1, $po5, $po5, 'patvirtinta');
$laiskai_pries = laisku_kiekis();
uzklausa('klientas1', 'rezervacijos.php', ['rezervacijos_id' => $id]);
tikrinti('TA-11', 'būsena pakeista į „Atšaukta“', reiksme('SELECT busena FROM rezervacijos WHERE rezervacijos_id = ?', [$id]) === 'atsaukta');
tikrinti('TA-11', 'išsiųstas el. laiškas', laisku_kiekis() === $laiskai_pries + 1);
$html = uzklausa('klientas1', "iranga.php?id=$X32&nuo=$po5&iki=$po5&kiekis=1");
tikrinti('TA-11', 'įranga tomis datomis vėl laisva (1 vnt.)', laisva_puslapyje($html) === 1);

// ---------- TA-12 Atšaukimas likus mažiau nei 24 val. ----------
echo "\nTA-12 Atšaukimas likus mažiau nei 24 val.\n";
$rytoj = date('Y-m-d', strtotime('+1 day'));
$id = sukurti_rezervacija('klientas1@test.lt', 'Shure SLX24 belaidis mikrofonas', 2, $rytoj, $rytoj, 'patvirtinta');
$html = uzklausa('klientas1', 'rezervacijos.php', ['rezervacijos_id' => $id]);
tikrinti('TA-12', 'rodoma klaida apie 24 val. ribą', str_contains($html, 'mažiau nei 24 val'));
tikrinti('TA-12', 'būsena nepasikeitė', reiksme('SELECT busena FROM rezervacijos WHERE rezervacijos_id = ?', [$id]) === 'patvirtinta');

// ---------- TA-13 Vienalaikės rezervacijos ----------
echo "\nTA-13 Vienalaikės rezervacijos\n";
isvalyti_rezervacijas();
$mh = curl_multi_init();
foreach (['klientas1', 'klientas2'] as $k) {
    $c = curl_init(ADRESAS . "iranga.php?id=$X32");
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_COOKIEFILE => sys_get_temp_dir() . "/testai_$k.txt",
        CURLOPT_POSTFIELDS => http_build_query(['nuo' => '2026-12-27', 'iki' => '2026-12-28', 'kiekis' => 1])]);
    curl_multi_add_handle($mh, $c);
}
do { curl_multi_exec($mh, $vyksta); } while ($vyksta);
tikrinti('TA-13', 'išsaugota tik viena rezervacija, dvigubų rezervacijų – 0', reiksme('SELECT COUNT(*) FROM rezervacijos') == 1);

// ---------- TA-14 Naujos įrangos pridėjimas ----------
echo "\nTA-14 Naujos įrangos pridėjimas\n";
prisijungti('admin', 'admin@test.lt', 'Admin123!');
$jpg = __DIR__ . '/nuotrauka.jpg';
$html = uzklausa('admin', 'admin_iranga_forma.php', [
    'pavadinimas' => 'Shure SM58', 'kategorijos_id' => 4, 'aprasymas' => 'Laidinis vokalinis mikrofonas',
    'technines_charakteristikos' => 'Tipas: dinaminis', 'paros_kaina' => '6', 'bendras_kiekis' => '8',
], ['nuotraukos[0]' => new CURLFile($jpg, 'image/jpeg'), 'nuotraukos[1]' => new CURLFile($jpg, 'image/jpeg')]);
$naujas = irangos_id('Shure SM58');
tikrinti('TA-14', 'teisingi duomenys išsaugoti su 2 nuotraukomis',
    $naujas > 0 && reiksme('SELECT COUNT(*) FROM irangos_nuotraukos WHERE irangos_id = ?', [$naujas]) == 2);
$html = uzklausa('svecias', 'index.php?kat[]=4');
tikrinti('TA-14', 'nauja įranga matoma kataloge kategorijoje „Mikrofonai“', str_contains($html, 'Shure SM58') && str_contains($html, '6,00 €'));
$kiek_pries = reiksme('SELECT COUNT(*) FROM iranga');
$html = uzklausa('admin', 'admin_iranga_forma.php', ['pavadinimas' => '', 'kategorijos_id' => 4, 'paros_kaina' => '-5', 'bendras_kiekis' => '1']);
tikrinti('TA-14', 'tuščias pavadinimas ir kaina −5 – klaidos prie laukų, neišsaugoma',
    str_contains($html, 'Įveskite pavadinimą') && str_contains($html, 'Kaina turi būti teigiamas') && reiksme('SELECT COUNT(*) FROM iranga') == $kiek_pries);
$exe = tempnam(sys_get_temp_dir(), 'exe');
file_put_contents($exe, 'MZ' . str_repeat("\0", 100));
$didelis = tempnam(sys_get_temp_dir(), 'big');
file_put_contents($didelis, file_get_contents($jpg) . str_repeat("\0", 20 * 1024 * 1024));
$h1 = uzklausa('admin', 'admin_iranga_forma.php', ['pavadinimas' => 'Testas', 'kategorijos_id' => 4, 'paros_kaina' => '5', 'bendras_kiekis' => '1'],
    ['nuotraukos[0]' => new CURLFile($exe, 'application/octet-stream', 'virusas.exe')]);
$h2 = uzklausa('admin', 'admin_iranga_forma.php', ['pavadinimas' => 'Testas', 'kategorijos_id' => 4, 'paros_kaina' => '5', 'bendras_kiekis' => '1'],
    ['nuotraukos[0]' => new CURLFile($didelis, 'image/jpeg', 'didele.jpg')]);
tikrinti('TA-14', 'netinkamo formato (.exe) failas neįkeliamas, rodoma klaida',
    str_contains($h1, 'Leidžiamos tik JPG ir PNG') && reiksme('SELECT COUNT(*) FROM iranga') == $kiek_pries);
// Per didelį failą serveris atmeta (HTTP 413) arba rodo klaidą; naršyklėje jį atmeta tikrintiDydi().
tikrinti('TA-14', 'per didelis (20 MB) failas neįkeliamas',
    ($GLOBALS['paskutinis_kodas'] === 413 || str_contains($h2, 'Leidžiamos tik JPG ir PNG')) && reiksme('SELECT COUNT(*) FROM iranga') == $kiek_pries);

// ---------- TA-15 Įrangos redagavimas ----------
echo "\nTA-15 Įrangos redagavimas\n";
isvalyti_rezervacijas();
$id = sukurti_rezervacija('klientas1@test.lt', 'LED PAR prožektorius', 2, '2026-12-20', '2026-12-21', 'patvirtinta');
uzklausa('admin', "admin_iranga_forma.php?id=$PAR", ['pavadinimas' => 'LED PAR prožektorius', 'kategorijos_id' => 3,
    'aprasymas' => 'Spalvotas LED prožektorius scenai apšviesti.', 'technines_charakteristikos' => 'Galia: 180 W',
    'paros_kaina' => '9', 'bendras_kiekis' => '12']);
$html = uzklausa('svecias', "iranga.php?id=$PAR");
tikrinti('TA-15', 'kataloge rodoma nauja kaina (9 €) ir kiekis (12)', str_contains($html, '9,00 € / para') && str_contains($html, 'Bendras kiekis: 12'));
$html = uzklausa('klientas1', 'rezervacijos.php');
tikrinti('TA-15', 'patvirtintos rezervacijos kaina nepasikeitė (32 €, apskaičiuota pagal seną 8 € kainą)', str_contains($html, '32,00 €'));

// ---------- TA-16 Administratoriaus rezervacijų valdymas ----------
echo "\nTA-16 Administratoriaus rezervacijų valdymas\n";
isvalyti_rezervacijas();
$A = sukurti_rezervacija('klientas1@test.lt', 'Shure SLX24 belaidis mikrofonas', 3, '2026-12-30', '2026-12-31', 'pateikta');
$B = sukurti_rezervacija('klientas2@test.lt', 'Shure SLX24 belaidis mikrofonas', 2, '2026-12-30', '2026-12-31', 'pateikta');
$C = sukurti_rezervacija('klientas1@test.lt', 'Shure SLX24 belaidis mikrofonas', 1, '2026-12-30', '2026-12-31', 'patvirtinta');
foreach (['JBL PRX815', 'Behringer X32', 'LED ekranas 55"', 'Yamaha DXR12', 'Shure SM58', 'Bose S1 Pro', 'Rode NT1'] as $nr => $pav) {
    sukurti_rezervacija($nr % 2 ? 'klientas1@test.lt' : 'klientas2@test.lt', $pav, 1, '2027-01-0' . ($nr + 1), '2027-01-0' . ($nr + 2), $nr % 3 ? 'pateikta' : 'patvirtinta');
}
$html = uzklausa('admin', 'admin_rezervacijos.php');
tikrinti('TA-16', 'rodomos visų klientų rezervacijos (10)', substr_count($html, '<td class="etikete">#') === 10);
$html = uzklausa('admin', 'admin_rezervacijos.php?busena=pateikta&nuo=2026-12-01&iki=2026-12-31');
tikrinti('TA-16', 'filtras „Pateikta“ + gruodžio datos rodo tik A ir B', substr_count($html, '<td class="etikete">#') === 2);
$laiskai_pries = laisku_kiekis();
uzklausa('admin', 'admin_rezervacijos.php', ['rezervacijos_id' => $A, 'veiksmas' => 'patvirtinti']);
uzklausa('admin', 'admin_rezervacijos.php', ['rezervacijos_id' => $B, 'veiksmas' => 'atmesti']);
uzklausa('admin', 'admin_rezervacijos.php', ['rezervacijos_id' => $C, 'veiksmas' => 'atsaukti']);
$busenos = db()->query("SELECT busena FROM rezervacijos WHERE rezervacijos_id IN ($A, $B, $C) ORDER BY rezervacijos_id")->fetchAll(PDO::FETCH_COLUMN);
tikrinti('TA-16', 'A – patvirtinta, B – atmesta, C – atšaukta', $busenos === ['patvirtinta', 'atmesta', 'atsaukta']);
tikrinti('TA-16', 'kiekvienam klientui išsiųstas el. laiškas (3)', laisku_kiekis() === $laiskai_pries + 3);
$html = uzklausa('klientas1', "iranga.php?id=$SHURE&nuo=2026-12-30&iki=2026-12-31&kiekis=1");
tikrinti('TA-16', 'laisvas kiekis 2026-12-30–31 – 3 vnt.', laisva_puslapyje($html) === 3);

// ---------- TA-19 Našumas ----------
echo "\nTA-19 Našumas (1 000 įrangos įrašų)\n";
$st = db()->prepare('INSERT INTO iranga (kategorijos_id, pavadinimas, aprasymas, paros_kaina, bendras_kiekis) VALUES (?, ?, ?, ?, ?)');
for ($i = reiksme('SELECT COUNT(*) FROM iranga'); $i < 1000; $i++) {
    $st->execute([$i % 5 + 1, ($i % 3 ? 'LED įrenginys ' : 'Garso įrenginys ') . $i, 'Sugeneruotas įrašas', 5 + $i % 40, 1 + $i % 5]);
}
$puslapiai = ['index.php', "iranga.php?id=$JBL", 'rezervacijos.php', 'admin_rezervacijos.php', 'index.php?q=LED&kat[]=3&nuo=5&iki=20&rikiuoti=kaina_didejant'];
$vartotojai = ['svecias', 'svecias', 'klientas1', 'admin', 'svecias'];
foreach ($puslapiai as $nr => $p) {
    $laikai = [];
    for ($k = 0; $k < 5; $k++) {
        $pradzia = microtime(true);
        uzklausa($vartotojai[$nr], $p);
        $laikai[] = microtime(true) - $pradzia;
    }
    $vidurkis = array_sum($laikai) / 5;
    $riba = $nr === 4 ? 1 : 2;
    tikrinti('TA-19', sprintf('%s – vidutinis atsako laikas %.3f s (riba %d s)', $p, $vidurkis, $riba), $vidurkis < $riba);
}

// ---------- TA-20 Saugumas ----------
echo "\nTA-20 Saugumas\n";
isvalyti_rezervacijas();
$svetima = sukurti_rezervacija('klientas2@test.lt', 'JBL PRX815', 1, '2026-12-20', '2026-12-21', 'pateikta');
uzklausa('klientas1', 'admin_rezervacijos.php');
$kodas1 = $GLOBALS['paskutinis_kodas'];
uzklausa('klientas1', 'admin_iranga_forma.php');
tikrinti('TA-20', 'klientui administravimo puslapiai uždrausti (HTTP 403)', $kodas1 === 403 && $GLOBALS['paskutinis_kodas'] === 403);
uzklausa('klientas1', 'admin_rezervacijos.php', ['rezervacijos_id' => $svetima, 'veiksmas' => 'patvirtinti']);
$html = uzklausa('klientas1', 'rezervacijos.php', ['rezervacijos_id' => $svetima]);
tikrinti('TA-20', 'svetimos rezervacijos patvirtinti ar atšaukti nepavyksta',
    reiksme('SELECT busena FROM rezervacijos WHERE rezervacijos_id = ?', [$svetima]) === 'pateikta' && str_contains($html, 'Rezervacija nerasta'));
tikrinti('TA-20', 'visi slaptažodžiai saugomi bcrypt maiša ($2y$)',
    reiksme("SELECT COUNT(*) FROM vartotojai WHERE slaptazodzio_maisa NOT LIKE '$2y$%'") == 0);
$h1 = uzklausa('svecias', 'index.php?q=' . urlencode("' OR '1'='1"));
$h2 = prisijungti('x', "' OR '1'='1", "' OR '1'='1");
tikrinti('TA-20', 'SQL injekcija paieškoje ir prisijungime neveikia',
    str_contains($h1, 'įrangos nerasta') && str_contains($h2, 'Neteisingas el. pašto') && be_klaidu($h1) && be_klaidu($h2));
$xss = "<script>alert('XSS')</script>";
uzklausa('svecias', 'registruotis.php', ['vardas' => $xss, 'pavarde' => 'Testas', 'el_pastas' => 'xss@test.lt',
    'telefonas' => '+37060000009', 'slaptazodis' => 'Testas123!', 'slaptazodis2' => 'Testas123!', 'sutinku' => '1']);
uzklausa('admin', "admin_iranga_forma.php?id=$JBL", ['pavadinimas' => 'JBL PRX815', 'kategorijos_id' => 1, 'aprasymas' => $xss,
    'technines_charakteristikos' => 'Galia: 1500 W', 'paros_kaina' => '40', 'bendras_kiekis' => '4']);
$h1 = uzklausa('svecias', "iranga.php?id=$JBL");
$h2 = prisijungti('xss', 'xss@test.lt', 'Testas123!');
tikrinti('TA-20', 'XSS tekstas rodomas kaip paprastas tekstas, skriptas neįvykdomas',
    !str_contains($h1, $xss) && str_contains($h1, '&lt;script&gt;') && !str_contains($h2, $xss));

// ---------- Suvestinė ----------
echo "\n===== SUVESTINĖ =====\n";
foreach ($rezultatai as $atvejis => $patikrinimai) {
    $nepavyko = count(array_filter($patikrinimai, fn($p) => !$p));
    echo $atvejis . ': ' . ($nepavyko ? "NEPRAĖJO ($nepavyko iš " . count($patikrinimai) . ')' : 'PRAĖJO') . "\n";
}

// Grąžinami švarūs bandomieji duomenys.
exec('mysql -u ' . DB_USER . ' < ' . escapeshellarg(__DIR__ . '/../duomenu_baze.sql'));

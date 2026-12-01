# Įrangos nuoma

Renginių įrangos nuomos svetainė – Programų sistemų inžinerijos kursinis projektas
(A. Pupeikis, M. Stonys, P. Jankauskas, MKDf-23/3).

![Įrangos katalogas](ekrano_vaizdai/01_katalogas.jpg)

| Įrangos puslapis | Mano rezervacijos | Administratorius |
|---|---|---|
| ![Įrangos puslapis](ekrano_vaizdai/05_iranga_laisva.jpg) | ![Mano rezervacijos](ekrano_vaizdai/07_mano_rezervacijos.jpg) | ![Rezervacijų valdymas](ekrano_vaizdai/08_admin_rezervacijos.jpg) |

## Reikalavimai

- PHP 8.1 ar naujesnė (plėtiniai `pdo_mysql`, `fileinfo`)
- MySQL 8 (arba MariaDB 10.6+)

## Įdiegimas

1. Sukurti duomenų bazę su bandomaisiais duomenimis:
   ```
   mysql -u root < duomenu_baze.sql
   ```
2. `includes/config.php` faile nurodyti duomenų bazės prisijungimą, svetainės adresą ir pakeisti `SLAPTAS_RAKTAS`.
3. Paleisti svetainę:
   ```
   php -d upload_max_filesize=5M -d post_max_size=8M -S localhost:8000
   ```
   ir atidaryti http://localhost:8000. Serveryje (Apache / Nginx) katalogas `svetaine` nurodomas kaip svetainės šakninis katalogas.
4. Katalogams `nuotraukos/` ir `laiskai/` suteikti rašymo teises.

## Testinės paskyros

| El. paštas | Slaptažodis | Rolė |
|---|---|---|
| klientas1@test.lt | Klientas123! | klientas |
| klientas2@test.lt | Klientas123! | klientas |
| admin@test.lt | Admin123! | administratorius |

## Testai

Kai svetainė veikia, automatiniai testai paleidžiami komanda `php testai/testai.php`
(testai iš naujo sukuria duomenų bazę).

## Failai

| Failas | Paskirtis |
|---|---|
| `index.php` | Įrangos katalogas: paieška, filtrai, rikiavimas |
| `iranga.php` | Įrangos puslapis, laisvo kiekio tikrinimas, rezervavimas |
| `rezervacijos.php` | Kliento rezervacijos ir atšaukimas |
| `prisijungti.php`, `registruotis.php`, `atsijungti.php` | Paskyros |
| `slaptazodis.php`, `naujas_slaptazodis.php` | Slaptažodžio atkūrimas |
| `admin_rezervacijos.php` | Administratorius: rezervacijų valdymas |
| `admin_iranga.php`, `admin_iranga_forma.php` | Administratorius: įrangos valdymas |
| `includes/` | Nustatymai, bendros funkcijos, puslapio viršus ir apačia |
| `css/stilius.css` | Stiliai |
| `duomenu_baze.sql` | Duomenų bazės struktūra ir bandomieji duomenys |
| `laiskai/laiskai.log` | Kūrimo aplinkoje „išsiųsti“ el. laiškai |

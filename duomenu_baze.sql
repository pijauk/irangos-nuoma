-- Įrangos nuomos sistemos duomenų bazė (MySQL 8, InnoDB, utf8mb4).
-- Lentelės atitinka sistemos projektavimo dokumento (3 dalis) duomenų modelį.
-- Paleidimas: mysql -u root < duomenu_baze.sql

SET NAMES utf8mb4;

DROP DATABASE IF EXISTS irangos_nuoma;
CREATE DATABASE irangos_nuoma CHARACTER SET utf8mb4 COLLATE utf8mb4_lithuanian_ci;
USE irangos_nuoma;

CREATE TABLE vartotojai (
    vartotojo_id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vardas             VARCHAR(50)  NOT NULL,
    pavarde            VARCHAR(50)  NOT NULL,
    el_pastas          VARCHAR(100) NOT NULL UNIQUE,
    telefonas          VARCHAR(20)  NOT NULL,
    slaptazodzio_maisa VARCHAR(255) NOT NULL,
    role               ENUM('klientas', 'administratorius') NOT NULL DEFAULT 'klientas'
) ENGINE = InnoDB;

CREATE TABLE kategorijos (
    kategorijos_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pavadinimas    VARCHAR(50) NOT NULL UNIQUE
) ENGINE = InnoDB;

CREATE TABLE iranga (
    irangos_id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kategorijos_id             INT UNSIGNED NOT NULL,
    pavadinimas                VARCHAR(100) NOT NULL,
    aprasymas                  TEXT NULL,
    technines_charakteristikos TEXT NULL,
    paros_kaina                DECIMAL(8, 2) NOT NULL CHECK (paros_kaina > 0),
    bendras_kiekis             INT UNSIGNED NOT NULL,
    FOREIGN KEY (kategorijos_id) REFERENCES kategorijos (kategorijos_id) ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE irangos_nuotraukos (
    nuotraukos_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    irangos_id    INT UNSIGNED NOT NULL,
    failo_kelias  VARCHAR(255) NOT NULL,
    FOREIGN KEY (irangos_id) REFERENCES iranga (irangos_id) ON DELETE CASCADE
) ENGINE = InnoDB;

CREATE TABLE rezervacijos (
    rezervacijos_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vartotojo_id    INT UNSIGNED NOT NULL,
    pradzios_data   DATE NOT NULL,
    pabaigos_data   DATE NOT NULL,
    busena          ENUM('pateikta', 'patvirtinta', 'atmesta', 'atsaukta', 'uzbaigta') NOT NULL DEFAULT 'pateikta',
    CHECK (pabaigos_data >= pradzios_data),
    FOREIGN KEY (vartotojo_id) REFERENCES vartotojai (vartotojo_id) ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE rezervacijos_iranga (
    rezervacijos_id INT UNSIGNED NOT NULL,
    irangos_id      INT UNSIGNED NOT NULL,
    kiekis          INT UNSIGNED NOT NULL CHECK (kiekis > 0),
    paros_kaina     DECIMAL(8, 2) NOT NULL, -- kaina rezervavimo metu
    PRIMARY KEY (rezervacijos_id, irangos_id),
    FOREIGN KEY (rezervacijos_id) REFERENCES rezervacijos (rezervacijos_id) ON DELETE CASCADE,
    FOREIGN KEY (irangos_id) REFERENCES iranga (irangos_id) ON DELETE RESTRICT
) ENGINE = InnoDB;

-- ---------- Bandomieji duomenys ----------

-- Testinės paskyros. Slaptažodžiai: klientams – Klientas123!, administratoriui – Admin123!
INSERT INTO vartotojai (vardas, pavarde, el_pastas, telefonas, slaptazodzio_maisa, role) VALUES
('Tomas', 'Petraitis', 'klientas1@test.lt', '+37060000002', '$2y$12$DnxO9Jva2a1zJ.0Dv9IVFOzWZnDYPIH4H0R8Wzh9xvAU3kKaGiWf2', 'klientas'),
('Eglė', 'Kazlauskienė', 'klientas2@test.lt', '+37060000003', '$2y$12$DnxO9Jva2a1zJ.0Dv9IVFOzWZnDYPIH4H0R8Wzh9xvAU3kKaGiWf2', 'klientas'),
('Rasa', 'Adomaitė', 'admin@test.lt', '+37060000004', '$2y$12$bMf6vVLBz2wfcYd6bK0.y.6q8BO6cgv0o3qGuUoptEbkvmGappwPS', 'administratorius');

INSERT INTO kategorijos (pavadinimas) VALUES
('Garso sistemos'), ('Ekranai'), ('Apšvietimas'), ('Mikrofonai'), ('Garso pultai');

INSERT INTO iranga (kategorijos_id, pavadinimas, aprasymas, technines_charakteristikos, paros_kaina, bendras_kiekis) VALUES
(1, 'JBL PRX815', 'Aktyvi 15" garso kolonėlė koncertams, konferencijoms ir šventėms.', 'Galia: 1500 W\nMaks. garso slėgis: 137 dB\nDažnių diapazonas: 39 Hz – 20 kHz\nSvoris: 26 kg', 40.00, 4),
(1, 'JBL EON715', 'Lengva aktyvi 15" kolonėlė su Bluetooth valdymu.', 'Galia: 1300 W\nMaks. garso slėgis: 127 dB\nSvoris: 17 kg', 30.00, 6),
(1, 'Yamaha DXR12', 'Aktyvi 12" kolonėlė mažesnėms erdvėms.', 'Galia: 1100 W\nMaks. garso slėgis: 132 dB\nSvoris: 20 kg', 25.00, 4),
(1, 'Electro-Voice ELX200-18SP', 'Aktyvus žemų dažnių garsiakalbis (sabvuferis).', 'Galia: 1200 W\nDažnių diapazonas: 35 Hz – 150 Hz\nSvoris: 39 kg', 35.00, 2),
(1, 'Bose S1 Pro', 'Nešiojama garso sistema su akumuliatoriumi.', 'Veikimo laikas: 11 val.\nSvoris: 7 kg\nJungtys: Bluetooth, XLR', 20.00, 3),
(2, 'LED ekranas 55"', 'Profesionalus 55" ekranas prezentacijoms ir vaizdo transliacijai.', 'Raiška: 3840 × 2160\nRyškumas: 500 cd/m²\nJungtys: HDMI, DisplayPort', 35.00, 2),
(2, 'LED ekranas 75"', 'Didelis 75" ekranas su stovu.', 'Raiška: 3840 × 2160\nRyškumas: 450 cd/m²\nStovas: įskaičiuotas', 60.00, 2),
(2, 'Projektorius Epson EB-L630U', 'Lazerinis projektorius salėms ir konferencijoms.', 'Ryškumas: 6200 lm\nRaiška: 1920 × 1200', 55.00, 2),
(2, 'Projekcinis ekranas 3 × 2 m', 'Sulankstomas projekcinis ekranas su rėmu.', 'Dydis: 300 × 200 cm\nTvirtinimas: kojos', 18.00, 3),
(3, 'LED PAR prožektorius', 'Spalvotas LED prožektorius scenai apšviesti.', 'Galia: 180 W\nSpalvos: RGBW\nValdymas: DMX', 8.00, 10),
(3, 'Judanti galva Beam 230', 'Judantis spindulio prožektorius šviesos efektams.', 'Lempa: 230 W\nValdymas: DMX\nSvoris: 15 kg', 30.00, 4),
(3, 'LED šviesos juosta BAR 12', 'Ilga LED juosta scenos fonui apšviesti.', 'Šviesos diodai: 12 × 3 W\nIlgis: 1 m', 10.00, 8),
(3, 'Dūmų mašina 1500 W', 'Dūmų mašina su nuotoliniu valdymu.', 'Galia: 1500 W\nBako talpa: 2,5 l', 15.00, 2),
(3, 'Šviesų pultas DMX 512', 'Paprastas DMX šviesų valdymo pultas.', 'Kanalai: 192\nSceniniai atminties įrašai: 240', 12.00, 2),
(4, 'Shure SLX24 belaidis mikrofonas', 'Belaidis rankinis mikrofonas su imtuvu.', 'Tipas: dinaminis\nVeikimo atstumas: 100 m', 10.00, 6),
(4, 'Sennheiser EW 100 G4 segtukas', 'Belaidis prisegamas mikrofonas pranešėjams.', 'Tipas: kondensatorinis\nVeikimo atstumas: 100 m', 12.00, 4),
(4, 'Rode NT1', 'Studijinis kondensatorinis mikrofonas.', 'Tipas: kondensatorinis\nJungtis: XLR', 9.00, 2),
(5, 'Behringer X32', 'Skaitmeninis 32 kanalų garso pultas.', 'Kanalai: 32\nEfektų procesoriai: 8\nEkranas: 7"', 45.00, 1),
(5, 'Yamaha MG10XU', 'Kompaktiškas 10 kanalų analoginis pultas.', 'Kanalai: 10\nEfektai: 24\nUSB: yra', 15.00, 3),
(5, 'Allen & Heath QU-16', 'Skaitmeninis 16 kanalų pultas su jutikliniu ekranu.', 'Kanalai: 16\nEkranas: 5" jutiklinis', 40.00, 1),
(5, 'Soundcraft Ui24R', 'Skaitmeninis pultas, valdomas planšete.', 'Kanalai: 24\nValdymas: Wi-Fi naršyklėje', 35.00, 2);

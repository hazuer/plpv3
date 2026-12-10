-- =====================================================================
-- DESPLIEGUE A PRODUCCIÓN (2026-12-07) — todos los cambios en un solo paso
-- Base: u369447447_plp (MariaDB). Ejecutar ANTES de subir los archivos.
-- Se puede ejecutar más de una vez: usa IF NOT EXISTS (sintaxis de MariaDB).
--
-- Junta:
--   1) sql/2026-12-07_dashboard_performance.sql   (índice de dashboard)
--   2) sql/2026-12-07_users_birthday.sql          (columna users.birthday + fechas)
--   3) sql/2026-12-07_users_birthday_2.sql        (dos fechas más)
--   4) sql/2026-12-07_package_pre_qr.sql          (tabla de lecturas PRE-QR)
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1) Dashboard: índice para la gráfica "P. Rotulados"
-- ---------------------------------------------------------------------
ALTER TABLE package
    ADD INDEX IF NOT EXISTS idx_package_loc_vdate_vuser (id_location, v_date, v_user_id);

-- ---------------------------------------------------------------------
-- 2) y 3) Cumpleaños de usuarios (topbar_events.php). Formato MM-DD.
--    Sin esta columna fallan todas las páginas que muestran el topbar.
-- ---------------------------------------------------------------------
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS birthday CHAR(5) NULL DEFAULT NULL COMMENT 'Cumpleaños MM-DD' AFTER full_name;

UPDATE users SET birthday = '04-17' WHERE user = 'isidoroc';   -- Isidoro Cornelio               17/04
UPDATE users SET birthday = '09-18' WHERE user = 'karena';     -- Karen Elizabeth Aranda         18/09
UPDATE users SET birthday = '06-23' WHERE user = 'josuea';     -- Josue Aranda                   23/06
UPDATE users SET birthday = '11-19' WHERE user = 'isabelc';    -- Isabel Carreño                 19/11
UPDATE users SET birthday = '10-09' WHERE user = 'perlat';     -- Perla Terán                    09/10
UPDATE users SET birthday = '06-21' WHERE user = 'raulv';      -- Raúl Velazquez Catalán         21/06
UPDATE users SET birthday = '09-29' WHERE user = 'lenninr';    -- Lennin Reynoso Ocampo          29/09
UPDATE users SET birthday = '10-28' WHERE user = 'eisabelt';   -- Eli Isabel Terán               28/10
UPDATE users SET birthday = '12-10' WHERE user = 'jessicac';   -- Jessica Aranda                 10/12
UPDATE users SET birthday = '08-25' WHERE user = 'apatricia';  -- Ana Patricia Álvarez Ramírez   25/08

-- ---------------------------------------------------------------------
-- 4) Lecturas PRE-QR (botón amarillo del topbar y reporte pre_qr.php)
--    Registros temporales: cada guía una sola vez (índice único).
--    qr_code usa la misma intercalación que package.tracking para cruzarlas por índice.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS package_pre_qr (
    id_pre_qr      INT          NOT NULL AUTO_INCREMENT,
    qr_code        VARCHAR(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci NOT NULL COMMENT 'Guía leída del QR (mayúsculas, sin espacios)',
    id_cat_parcel  INT          NOT NULL COMMENT 'Paquetería elegida al iniciar la lectura',
    id_location_dest INT       NULL     COMMENT 'Ubicación destino elegida al iniciar la lectura',
    id_user        INT          NOT NULL COMMENT 'Usuario que escaneó',
    scan_date      DATETIME     NOT NULL COMMENT 'Fecha y hora de la lectura (hora de México)',
    PRIMARY KEY (id_pre_qr),
    UNIQUE KEY uq_package_pre_qr_code (qr_code),
    KEY idx_package_pre_qr_user_date (id_user, scan_date),
    KEY idx_package_pre_qr_date (scan_date),
    KEY idx_package_pre_qr_loc_dest (id_location_dest)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Si la tabla ya se había creado sin la ubicación destino (versión anterior de este script)
ALTER TABLE package_pre_qr
    ADD COLUMN IF NOT EXISTS id_location_dest INT NULL COMMENT 'Ubicación destino elegida al iniciar la lectura' AFTER id_cat_parcel,
    ADD INDEX IF NOT EXISTS idx_package_pre_qr_loc_dest (id_location_dest);

-- ---------------------------------------------------------------------
-- VERIFICACIÓN (debe regresar: 1 índice, 10 cumpleaños, la tabla PRE-QR y su columna destino)
-- ---------------------------------------------------------------------
SELECT 'indice dashboard' AS revision, COUNT(*) AS resultado
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'package' AND INDEX_NAME = 'idx_package_loc_vdate_vuser' AND SEQ_IN_INDEX = 1
UNION ALL
SELECT 'usuarios con cumpleaños', COUNT(*) FROM users WHERE birthday IS NOT NULL
UNION ALL
SELECT 'tabla package_pre_qr', COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'package_pre_qr'
UNION ALL
SELECT 'columna id_location_dest', COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'package_pre_qr' AND COLUMN_NAME = 'id_location_dest';

-- ---------------------------------------------------------------------
-- PARA REVERTIR (solo si hiciera falta; antes regresar los archivos anteriores)
-- ---------------------------------------------------------------------
-- DROP TABLE package_pre_qr;
-- ALTER TABLE users DROP COLUMN birthday;
-- ALTER TABLE package DROP INDEX idx_package_loc_vdate_vuser;

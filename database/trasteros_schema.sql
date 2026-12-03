-- #########################################################
-- trasteros_schema.sql — ESTRUCTURA de la base de datos
--
-- Crea la base de datos y sus tablas (vacías).
-- Los datos de prueba van aparte, en datos_prueba.sql.
--
-- Cómo ejecutarlo (desde la carpeta TRASTEROS_WEB):
--   C:/xampp/mysql/bin/mysql.exe -u root < database/trasteros_schema.sql
--
-- "IF NOT EXISTS" = si ya existe, no hace nada y no da error.
-- Así se puede ejecutar varias veces sin romper nada.
-- #########################################################



-- =========================================================
-- CODIFICACIÓN: este archivo está en UTF-8 (tildes, ñ, "·"…).
-- SET NAMES le dice a MariaDB que lo lea como UTF-8. Sin esto,
-- la consola de Windows lo lee en otra codificación y guarda
-- "Lucía" como "Luc├¡a".
-- =========================================================

SET NAMES utf8mb4;


-- =========================================================
-- 0. LA BASE DE DATOS
-- utf8mb4 = codificación que admite TODO: tildes, ñ, emojis…
--   (el "utf8" a secas de MySQL/MariaDB es incompleto, no usarlo)
-- utf8mb4_unicode_ci = cómo se comparan y ordenan los textos.
--   "ci" = case insensitive: 'Dani' y 'dani' se consideran iguales.
-- =========================================================

CREATE DATABASE IF NOT EXISTS trasteros
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

-- A partir de aquí, todo se crea DENTRO de "trasteros"
USE trasteros;



-- =========================================================
-- 1. USUARIOS
-- Clientes (rol 'usuario') y empresario (rol 'admin').
-- "Eliminar" un usuario = activo = 0. Nunca se borra la fila,
-- para no perder su historial de accesos.
-- =========================================================

CREATE TABLE IF NOT EXISTS usuarios (

    -- Identificador único. AUTO_INCREMENT = la BD pone 1, 2, 3… sola.
    -- UNSIGNED = sin negativos (un id nunca es negativo; así cabe el doble).
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,

    -- VARCHAR(n) = texto de como mucho n caracteres.
    -- NOT NULL = obligatorio (no puede quedar vacío).
    nombre          VARCHAR(100) NOT NULL,
    email           VARCHAR(150) NOT NULL,

    -- El HASH de la contraseña (password_hash), NUNCA la contraseña.
    -- 255 porque es lo que recomienda PHP: los hashes pueden crecer en el futuro.
    password_hash   VARCHAR(255) NOT NULL,

    -- ENUM = solo admite uno de estos valores. Si intentas guardar 'jefe', error.
    rol             ENUM('admin', 'usuario') NOT NULL DEFAULT 'usuario',

    -- TINYINT(1) = número pequeño; lo usamos como sí/no (1 = activo, 0 = suspendido).
    -- DEFAULT 1 = si no se indica, el usuario nace activo.
    activo          TINYINT(1) NOT NULL DEFAULT 1,

    -- DATETIME = fecha y hora. CURRENT_TIMESTAMP = "ahora mismo" al crear la fila.
    creado_en       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- NULL = puede quedar vacío (un usuario recién creado aún no ha entrado nunca).
    ultimo_acceso   DATETIME NULL DEFAULT NULL,

    -- El id del último comunicado que el usuario ha visto (al abrir la
    -- página Comunicados). Los comunicados con un id MAYOR son "no leídos"
    -- (el número de la campana). NULL = nunca los ha mirado.
    -- Se usa el id y no una fecha porque los ids siempre crecen: sin
    -- empates de "mismo segundo".
    ultimo_comunicado_visto INT UNSIGNED NULL DEFAULT NULL,

    -- RECUPERAR LA CONTRASEÑA ("¿La has olvidado?", recuperar.php)
    -- Código de 6 cifras que se manda por email. Se guarda con
    -- password_hash() (igual que una contraseña), NUNCA en claro.
    -- NULL = no hay ninguna recuperación en marcha.
    recuperar_codigo   VARCHAR(255) NULL DEFAULT NULL,
    -- Hasta cuándo vale el código (se pide + 15 minutos).
    recuperar_caduca   DATETIME NULL DEFAULT NULL,
    -- Cuántas veces se ha metido mal (al llegar a 5, se anula).
    recuperar_intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,

    -- Derecho de supresión (RGPD art. 17): cuándo se ANONIMIZÓ a este usuario.
    -- NULL = normal. Con fecha = sus datos personales ya se borraron (nombre,
    -- email, contraseña, IPs) y la fila solo queda para que el historial de
    -- accesos siga cuadrando. Ya no se puede editar ni reactivar. Ver admin/usuarios.php.
    anonimizado_en     DATETIME NULL DEFAULT NULL,

    -- CLAVE PRIMARIA: la columna que identifica cada fila sin repetirse.
    PRIMARY KEY (id),

    -- ÍNDICE ÚNICO: la BD no deja que dos usuarios tengan el mismo email.
    -- Además hace muy rápida la búsqueda por email (la que hace el login).
    UNIQUE KEY uq_usuarios_email (email)

) ENGINE = InnoDB;
-- InnoDB = el "motor" de tablas que admite claves foráneas y transacciones.



-- =========================================================
-- 2. PUERTAS
-- Cada cerradura que controla el PLC.
-- plc_id = el identificador que entiende Node-RED/el PLC
-- (el id de la puerta en Node-RED: 1, 2, 3…). La web nunca habla con el PLC por
-- nombre ("Garaje"), siempre por este código.
-- =========================================================

CREATE TABLE IF NOT EXISTS puertas (

    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,

    nombre      VARCHAR(100) NOT NULL,            -- "Trastero 28", "Garaje"…
    ubicacion   VARCHAR(150) NULL DEFAULT NULL,   -- "Planta 5 · Pasillo B" (opcional)
    plc_id      VARCHAR(50)  NOT NULL,            -- id en Node-RED: "1", "2"…

    -- 1 = en servicio, 0 = dada de baja (no se borra, por el historial)
    activa      TINYINT(1) NOT NULL DEFAULT 1,

    creada_en   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    -- Dos puertas no pueden tener el mismo código del PLC
    -- (si no, al abrir una se abriría la otra).
    UNIQUE KEY uq_puertas_plc_id (plc_id)

) ENGINE = InnoDB;



-- #########################################################
-- PARTE 2: TABLAS QUE RELACIONAN
--
-- CLAVE FORÁNEA (FOREIGN KEY) = una columna que "apunta" al id
-- de otra tabla. La BD vigila que ese id EXISTA:
--   - no deja guardar un permiso para el usuario 99 si no existe.
--   - ON DELETE RESTRICT: no deja borrar un usuario/puerta que
--     tenga filas apuntándole (protege el historial; además
--     nosotros nunca borramos, solo ponemos activo = 0).
--   - ON UPDATE CASCADE: si cambiara el id de un usuario,
--     se actualizaría solo en las filas que le apuntan.
-- #########################################################



-- =========================================================
-- 3. PERMISOS  (usuarios N ←→ N puertas)
-- Cada fila = "este usuario puede abrir esta puerta".
-- Es la tabla "del medio" que resuelve el muchos-a-muchos:
--   Javi → Trastero 28      (una fila)
--   Javi → Garaje           (otra fila)
--   Ana  → Garaje           (otra fila)
-- fecha_fin NULL = permiso indefinido.
-- Renovar = cambiar fecha_fin. Quitar = poner fecha_fin a ahora.
-- =========================================================

CREATE TABLE IF NOT EXISTS permisos (

    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,

    -- Las dos "flechas": a quién y a qué puerta.
    -- Mismo tipo que el id al que apuntan (INT UNSIGNED), si no, la BD no deja crear la relación.
    usuario_id    INT UNSIGNED NOT NULL,
    puerta_id     INT UNSIGNED NOT NULL,

    fecha_inicio  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_fin     DATETIME NULL DEFAULT NULL,

    PRIMARY KEY (id),

    -- Un usuario no puede tener DOS permisos para la misma puerta
    -- (la PAREJA usuario + puerta no se repite).
    UNIQUE KEY uq_permisos_usuario_puerta (usuario_id, puerta_id),

    -- Las claves foráneas: usuario_id apunta a usuarios.id, puerta_id a puertas.id
    CONSTRAINT fk_permisos_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    CONSTRAINT fk_permisos_puerta
        FOREIGN KEY (puerta_id) REFERENCES puertas (id)
        ON DELETE RESTRICT ON UPDATE CASCADE

) ENGINE = InnoDB;



-- =========================================================
-- 4. ACCESOS  (el historial / log)
-- Cada intento de abrir una puerta, salga bien o mal.
-- Es la fuente de datos de Grafana y de "Aperturas hoy".
-- Solo se AÑADEN filas, nunca se modifican ni se borran.
--
-- resultado:
--   ok         → se abrió
--   denegado   → no tenía permiso (o usuario/puerta inactivos)
--   caducado   → tenía permiso pero ya pasó su fecha_fin
--   error_plc  → tenía permiso, pero el PLC/Node-RED no respondió
-- =========================================================

CREATE TABLE IF NOT EXISTS accesos (

    -- BIGINT: este número crece mucho (cada apertura es una fila), INT podría quedarse corto con los años
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    usuario_id  INT UNSIGNED NOT NULL,
    puerta_id   INT UNSIGNED NOT NULL,

    fecha       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resultado   ENUM('ok', 'denegado', 'caducado', 'error_plc') NOT NULL,

    -- Desde qué IP se pidió (45 caracteres = cabe una IPv6 completa)
    ip          VARCHAR(45) NULL DEFAULT NULL,

    PRIMARY KEY (id),

    -- ÍNDICE (KEY) = como el índice de un libro: no cambia los datos,
    -- pero hace MUY rápidas las búsquedas por esa columna.
    -- Casi todas las consultas del historial filtran por fecha ("hoy", "esta semana").
    KEY idx_accesos_fecha (fecha),

    CONSTRAINT fk_accesos_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    CONSTRAINT fk_accesos_puerta
        FOREIGN KEY (puerta_id) REFERENCES puertas (id)
        ON DELETE RESTRICT ON UPDATE CASCADE

) ENGINE = InnoDB;



-- =========================================================
-- 5. COMUNICADOS  (avisos de la empresa a los clientes)
-- Los escribe el admin; salen en la portada del cliente.
-- =========================================================

CREATE TABLE IF NOT EXISTS comunicados (

    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,

    titulo             VARCHAR(150) NOT NULL,

    -- TEXT = texto largo (hasta 65.535 caracteres), para el cuerpo del aviso
    texto              TEXT NOT NULL,

    -- 1 = se muestra a los clientes, 0 = oculto/archivado
    activo             TINYINT(1) NOT NULL DEFAULT 1,

    fecha_publicacion  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Quién lo escribió (un admin)
    autor_id           INT UNSIGNED NOT NULL,

    PRIMARY KEY (id),

    CONSTRAINT fk_comunicados_autor
        FOREIGN KEY (autor_id) REFERENCES usuarios (id)
        ON DELETE RESTRICT ON UPDATE CASCADE

) ENGINE = InnoDB;



-- =========================================================
-- 6. EMPRESA  (los datos de la empresa que usa la web)
-- Lo que cambia en cada instalación: nombre, contacto, normas…
-- La web lo LEE de aquí (no va escrito en el código).
--   · nombre y datos legales (razón social, CIF…) → solo los cambiamos
--     nosotros, en la BD (no desde la web).
--   · contacto y normas → el admin los edita en Admin → Ajustes, así
--     la empresa no depende de nosotros para cambiar un teléfono.
--
-- Tiene UNA SOLA FILA (id = 1): es la "ficha" de la empresa.
-- El CHECK impide que se cree una segunda fila por error.
-- Texto vacío ('') = todavía sin rellenar (la web lo indica).
-- =========================================================

CREATE TABLE IF NOT EXISTS empresa (

    -- Siempre 1. TINYINT basta: nunca habrá más filas.
    id              TINYINT UNSIGNED NOT NULL DEFAULT 1,

    -- Sale en el login, debajo de "Control de Trasteros"
    nombre          VARCHAR(100) NOT NULL DEFAULT '',

    -- Datos del TITULAR de la web (los exige la ley: aviso legal y privacidad,
    -- página legal.php). Igual que el nombre: solo se cambian en la BD.
    razon_social    VARCHAR(150) NOT NULL DEFAULT '',   -- ej: "Trasteros García S.L."
    cif             VARCHAR(15)  NOT NULL DEFAULT '',   -- CIF / NIF
    domicilio       VARCHAR(255) NOT NULL DEFAULT '',   -- dirección postal completa
    registro        VARCHAR(255) NOT NULL DEFAULT '',   -- datos del Registro Mercantil (si es sociedad)

    -- Página "Soporte / Contacto" y enlace "Contacta con soporte" del login
    telefono        VARCHAR(30)  NOT NULL DEFAULT '',
    email           VARCHAR(150) NOT NULL DEFAULT '',
    horario         VARCHAR(150) NOT NULL DEFAULT '',   -- ej: "L-V de 9:00 a 14:00"

    -- Página "Horarios y normas". TEXT = texto largo, con saltos de línea.
    normas          TEXT NOT NULL DEFAULT '',

    -- Se pone sola cada vez que se modifica la fila
    actualizado_en  DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    -- Solo se permite id = 1
    CONSTRAINT chk_empresa_una_fila CHECK (id = 1)

) ENGINE = InnoDB;


-- La fila única se crea ya (vacía), para que la web siempre la encuentre.
-- INSERT IGNORE = si ya existe, no hace nada (el archivo se puede ejecutar varias veces).
INSERT IGNORE INTO empresa (id) VALUES (1);



-- =========================================================
-- 7. BLOQUEOS DE LOGIN  (contra probar contraseñas a lo bruto)
-- Una fila por EMAIL con el que se ha fallado al entrar.
-- 5 fallos seguidos → ese email queda bloqueado 15 minutos
-- (contados desde el último fallo). Ver index.php.
--
-- Va por email escrito (no por usuario): así funciona igual
-- aunque el email no exista, y no revela qué cuentas hay.
--
-- La web no tiene permiso para BORRAR (DELETE): por eso no se
-- borran filas, se pone el contador a 0 al entrar bien.
-- =========================================================

CREATE TABLE IF NOT EXISTS bloqueos_login (

    -- El email tal como se escribió (en minúsculas)
    email         VARCHAR(150) NOT NULL,

    -- Fallos seguidos (vuelve a 0 al entrar bien o al recuperar la contraseña)
    fallos        TINYINT UNSIGNED NOT NULL DEFAULT 0,

    -- Cuándo fue el último fallo (el bloqueo dura 15 min desde aquí)
    ultimo_fallo  DATETIME NULL DEFAULT NULL,

    PRIMARY KEY (email)

) ENGINE = InnoDB;



-- =========================================================
-- 8. BLOQUEOS POR IP  (contra probar UNA contraseña en MUCHAS cuentas)
-- Una fila por IP desde la que se ha fallado al entrar.
-- 20 fallos en 15 minutos desde una IP → esa IP no puede intentar
-- entrar (con NINGÚN email) durante 15 minutos. Ver index.php.
--
-- Complementa a bloqueos_login: aquel protege UNA cuenta de muchos
-- intentos; este frena a quien prueba "123456" en cien cuentas
-- distintas (cada una solo recibe 1 fallo y nunca se bloquearía).
--
-- Igual que bloqueos_login: la web no borra filas (no tiene DELETE).
-- =========================================================

CREATE TABLE IF NOT EXISTS bloqueos_ip (

    -- La IP (VARCHAR(45) = cabe también una IPv6 completa)
    ip            VARCHAR(45) NOT NULL,

    -- Fallos en la ventana actual de 15 minutos
    fallos        SMALLINT UNSIGNED NOT NULL DEFAULT 0,

    -- Cuándo fue el último fallo (el bloqueo dura 15 min desde aquí)
    ultimo_fallo  DATETIME NULL DEFAULT NULL,

    PRIMARY KEY (ip)

) ENGINE = InnoDB;



-- =========================================================
-- 8b. PETICIONES DE "¿LA HAS OLVIDADO?" POR IP
-- Una fila por IP que usa recuperar.php. Cuenta los códigos
-- pedidos y los códigos mal escritos: con 10 en 15 minutos,
-- esa IP espera 15 minutos. Ver recuperar.php.
--
-- Contra dos abusos:
--   · pedir códigos para MUCHOS emails distintos y usar el correo
--     de la empresa para mandar cientos de mensajes (spam);
--   · pedir código tras código para el MISMO email e ir probando
--     números (cada código solo admite 5 fallos, pero sin límite
--     se podrían pedir códigos sin parar).
-- Tabla aparte de bloqueos_ip: pedir códigos no debe bloquear el login.
-- =========================================================

CREATE TABLE IF NOT EXISTS peticiones_recuperar (

    ip            VARCHAR(45) NOT NULL,

    -- Peticiones en la ventana actual de 15 minutos
    peticiones    SMALLINT UNSIGNED NOT NULL DEFAULT 0,

    -- Cuándo fue la última (la espera dura 15 min desde aquí)
    ultima        DATETIME NULL DEFAULT NULL,

    PRIMARY KEY (ip)

) ENGINE = InnoDB;



-- =========================================================
-- 9. PURGA AUTOMÁTICA DE DATOS ANTIGUOS  (RGPD: plazo de conservación)
-- La política de privacidad (legal.php) promete cuánto se guarda cada
-- dato. Esto hace que sea VERDAD, sin depender de que alguien se acuerde:
--   · accesos (historial, con IP) → se borra lo de hace más de 1 AÑO
--   · bloqueos_login / bloqueos_ip / peticiones_recuperar → solo sirven
--     15 minutos; se borra
--     lo de hace más de 1 DÍA (son emails e IPs: mejor no acumularlos)
--
-- ¿Por qué en la BD y no en PHP? La web (usuario trasteros_web) NO tiene
-- permiso de DELETE, a propósito (ver crear_usuario_bd.sql). El evento lo
-- crea root y se ejecuta con SUS permisos, dentro de MariaDB, sin cron
-- ni scripts. La web sigue sin poder borrar nada.
--
-- Dos piezas:
--   1. PROCEDIMIENTO purgar_datos_antiguos(): el trabajo. Se puede lanzar
--      a mano para probar:  CALL trasteros.purgar_datos_antiguos();
--   2. EVENTO purga_diaria: lo lanza solo, cada día a las 4:00.
--      ⚠️ Los eventos solo funcionan con  event_scheduler = ON  (README).
--
-- DELIMITER: dentro del procedimiento hay varios ";". Se cambia el
-- separador a "//" un momento para que MariaDB no corte en el primero.
-- =========================================================

DELIMITER //

CREATE OR REPLACE PROCEDURE purgar_datos_antiguos()
BEGIN
    -- Historial de aperturas: 1 año (lo que dice legal.php, LEGAL_MESES_HISTORIAL)
    DELETE FROM accesos
     WHERE fecha < NOW() - INTERVAL 1 YEAR;

    -- Intentos fallidos de login: 1 día (el bloqueo solo dura 15 minutos)
    DELETE FROM bloqueos_login
     WHERE ultimo_fallo < NOW() - INTERVAL 1 DAY;

    DELETE FROM bloqueos_ip
     WHERE ultimo_fallo < NOW() - INTERVAL 1 DAY;

    DELETE FROM peticiones_recuperar
     WHERE ultima < NOW() - INTERVAL 1 DAY;
END //

DELIMITER ;

-- STARTS: mañana a las 4:00 (hora de poco uso). Luego, cada día.
CREATE OR REPLACE EVENT purga_diaria
    ON SCHEDULE EVERY 1 DAY
    STARTS CURRENT_DATE + INTERVAL 1 DAY + INTERVAL 4 HOUR
    COMMENT 'RGPD: borra accesos de mas de 1 ano y bloqueos de mas de 1 dia'
    DO CALL purgar_datos_antiguos();

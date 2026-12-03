<?php
/* #########################################################
   includes/config.ejemplo.php — PLANTILLA de config.php

   Este archivo SÍ va a git; config.php NO (tiene contraseñas).

   Para montar una instalación nueva:
     1. Copiar este archivo como config.php (en esta misma carpeta).
     2. Poner los datos reales de ESA instalación.
   ######################################################### */



/* =========================================================
   1. DATOS DE CONEXIÓN
   ========================================================= */

define('BD_HOST',     '127.0.0.1');
define('BD_NOMBRE',   'trasteros');
define('BD_USUARIO',  'trasteros_web');
define('BD_PASSWORD', 'PON_AQUI_LA_CONTRASEÑA');

// API de Node-RED (el puente con el PLC). Ver includes/nodered.php
//   NODERED_URL:   dónde está Node-RED (en la instalación real, el del cuadro eléctrico).
//                  En desarrollo, el simulador: simulador/arrancar_simulador (puerto 1880).
//   NODERED_TOKEN: la clave que pide Node-RED para ABRIR ("Authorization: Bearer ...").
//                  Solo la conoce el servidor: el navegador NUNCA la ve.
define('NODERED_URL',   'http://127.0.0.1:1880');
define('NODERED_TOKEN', 'PON_AQUI_EL_TOKEN_DE_NODE_RED');

// Correo de la EMPRESA (desde él se envía el código de "¿La has olvidado?").
// Se rellena el día de la instalación con el empresario. Ver README sección 11
// e includes/correo.php.
//   SMTP_SERVIDOR: servidor de correo de esa cuenta.
//                  VACÍO ('') = MODO PRUEBA: no se envía nada, se guarda en simulador/correos.txt.
//                  Gmail / Google Workspace: 'smtps://smtp.gmail.com:465'
//                  Hosting (IONOS, Hostinger…): 'smtps://smtp.SU-HOSTING.com:465' (en su panel)
//   SMTP_USUARIO:  el correo de la empresa (ej: soporte@trasterosgarcia.es).
//                  Mejor el MISMO que se pone en Admin → Ajustes como email de soporte.
//   SMTP_PASSWORD: su "contraseña de aplicación" (NO la contraseña normal del correo).
define('SMTP_SERVIDOR', '');
define('SMTP_USUARIO',  '');
define('SMTP_PASSWORD', '');

// TÚNEL / PROXY: para saber la IP REAL de quien visita la web.
// Detrás de un túnel (Cloudflare Tunnel…) TODAS las visitas llegan desde la IP
// del túnel, y la IP real viene en una cabecera que añade el túnel.
// OJO: esa cabecera la puede escribir CUALQUIERA. Solo nos la creemos si la
// petición viene de una IP de esta lista (el propio túnel). Ver SEGURIDAD.md.
//   PROXY_IPS:      IPs del túnel. Vacío [] = no hay túnel: se usa la IP de la conexión.
//                   Si cloudflared corre en el mismo servidor: ['127.0.0.1', '::1']
//   PROXY_CABECERA: dónde trae la IP real. Cloudflare: 'HTTP_CF_CONNECTING_IP'
//                   (es la cabecera "CF-Connecting-IP" tal como la ve PHP).
define('PROXY_IPS',      []);
define('PROXY_CABECERA', 'HTTP_CF_CONNECTING_IP');



/* =========================================================
   2. CONEXIÓN (PDO) — igual que en config.php
   ========================================================= */

$dsn = 'mysql:host=' . BD_HOST . ';dbname=' . BD_NOMBRE . ';charset=utf8mb4';

$opciones = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, BD_USUARIO, BD_PASSWORD, $opciones);
} catch (PDOException $e) {
    error_log('Error de conexión a la BD: ' . $e->getMessage());
    http_response_code(500);
    exit('Ahora mismo no se puede acceder al sistema. Inténtalo de nuevo en unos minutos.');
}

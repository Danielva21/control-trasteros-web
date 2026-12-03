<?php
/* #########################################################
   herramientas/probar_correo.php — COMPROBAR QUE LA WEB ENVÍA CORREOS

   Se ejecuta en la TERMINAL, desde la carpeta TRASTEROS_WEB,
   con el email al que mandar la prueba:

       php herramientas/probar_correo.php tu@email.com

   (En Windows con XAMPP, en vez de "php": C:/xampp/php/php.exe)

   Usa los MISMOS datos y la MISMA función que la web
   (config.php y correo.php): si aquí llega, a los clientes también.
   ######################################################### */


// Este archivo solo se puede usar desde la terminal
if (PHP_SAPI !== 'cli') {
    exit('Esta herramienta se ejecuta desde la terminal.');
}

require __DIR__ . '/../web/includes/config.php';
require __DIR__ . '/../web/includes/funciones.php';
require __DIR__ . '/../web/includes/correo.php';


// 1. ¿A quién se lo mandamos? ($argv = lo que se escribe detrás del comando)
$para = $argv[1] ?? '';

if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
    exit("Uso: php herramientas/probar_correo.php tu@email.com\n");
}


// 2. Enseñar la configuración (sin la contraseña)
echo "SMTP_SERVIDOR = " . (SMTP_SERVIDOR === '' ? '(vacío → MODO PRUEBA)' : SMTP_SERVIDOR) . "\n";
echo "SMTP_USUARIO  = " . SMTP_USUARIO . "\n";
echo "SMTP_PASSWORD = " . (SMTP_PASSWORD === '' ? '(vacía)' : '(puesta, ' . strlen(SMTP_PASSWORD) . ' caracteres)') . "\n\n";


// 3. Enviar el correo de prueba, con el nombre de la empresa como remitente
$empresa = empresa_datos($pdo);

$ok = enviar_correo(
    $para,
    'Prueba de correo · Control de Trasteros',
    "Si lees esto, la web ya puede enviar correos (por ejemplo, el código de \"¿La has olvidado?\").",
    $empresa['nombre']
);


// 4. Resultado
if (!$ok) {
    echo "✘ NO se ha podido enviar. El motivo exacto sale justo encima (en la terminal, el log de PHP se ve aquí).\n";
    echo "  Lo más habitual: contraseña de aplicación mal copiada, SMTP_USUARIO distinto\n";
    echo "  de la cuenta, o servidor/puerto incorrectos. Ver README sección 11.\n";
} elseif (SMTP_SERVIDOR === '') {
    echo "✔ Modo prueba: no se ha enviado; está guardado en simulador/correos.txt\n";
} else {
    echo "✔ Enviado. Mira la bandeja de $para (y la carpeta de spam).\n";
}

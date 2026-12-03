<?php
/* #########################################################
   includes/correo.php — ENVIAR EMAILS

   Es el ÚNICO archivo de la web que envía correos (por ahora,
   el código de "¿La has olvidado?").

   Sin librerías: usa cURL, la misma extensión de PHP que ya
   usamos para hablar con Node-RED. cURL no solo hace peticiones
   web: también sabe hablar SMTP, el "idioma" de los servidores
   de correo (Gmail, el correo del hosting…).

   DE QUIÉN SALE EL CORREO: del correo REAL de la empresa
   (SMTP_USUARIO en config.php, ej: soporte@trasterosgarcia.es),
   con el nombre de la empresa delante. Para poder enviar como
   esa dirección hay que entrar en su servidor de correo con una
   "contraseña de aplicación" (SMTP_PASSWORD). Ver README.

   MODO PRUEBA: si SMTP_SERVIDOR está vacío en config.php, el
   correo NO se envía: se guarda en simulador/correos.txt para
   poder leerlo en local (como el Node-RED simulado).

   NECESITA: config.php cargado antes (SMTP_SERVIDOR, SMTP_USUARIO
   y SMTP_PASSWORD).
   ######################################################### */



/* =========================================================
   enviar_correo($para, $asunto, $texto, $nombre_remitente)
   Envía un correo de texto. Devuelve true si ha ido bien.
     - $nombre_remitente: lo que verá el cliente como "De:"
       (normalmente el nombre de la empresa, de la tabla empresa).
   Si falla, el motivo va al log de errores de PHP (nunca a
   la pantalla del usuario).
   ========================================================= */

function enviar_correo($para, $asunto, $texto, $nombre_remitente = 'Control de Trasteros')
{
    // SEGURIDAD: un salto de línea en estos datos permitiría colar cabeceras
    // falsas ("Bcc: otro@…") y usar la web para mandar spam.
    if (preg_match('/[\r\n]/', $para . $asunto . $nombre_remitente)) {
        return false;
    }

    // El correo sale DE la cuenta de la empresa (en modo prueba, una inventada)
    $remitente = (SMTP_USUARIO !== '') ? SMTP_USUARIO : 'modo-prueba@localhost';

    // Nombre vacío (empresa sin nombre en la BD) → el de la app
    if ($nombre_remitente === '') {
        $nombre_remitente = 'Control de Trasteros';
    }


    // --- 1. El correo completo: cabeceras + línea en blanco + texto ---
    // El nombre y el asunto van en base64 (=?UTF-8?B?…?=) para que las tildes
    // y la ñ ("Trasteros García") lleguen bien a cualquier programa de correo.
    $correo = 'From: =?UTF-8?B?' . base64_encode($nombre_remitente) . '?= <' . $remitente . ">\r\n"
            . 'To: <' . $para . ">\r\n"
            . 'Subject: =?UTF-8?B?' . base64_encode($asunto) . "?=\r\n"
            . 'Date: ' . date('r') . "\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "\r\n"
            . $texto . "\r\n";


    // --- 2. MODO PRUEBA: guardarlo en un archivo en vez de enviarlo ---
    if (SMTP_SERVIDOR === '') {
        $archivo = __DIR__ . '/../../simulador/correos.txt';
        // Se apunta también el nombre sin codificar, para leerlo fácil
        file_put_contents($archivo, "===== De: $nombre_remitente <$remitente> · Asunto: $asunto\n" . $correo . "\n", FILE_APPEND);
        return true;
    }


    // --- 3. ENVÍO REAL por SMTP con cURL ---
    // cURL lee el correo de un ARCHIVO. tmpfile() crea uno temporal de verdad,
    // que se borra solo al cerrarlo con fclose(). (Ojo: php://memory NO sirve,
    // cURL no sabe leer de la memoria de PHP.)
    $flujo = tmpfile();
    fwrite($flujo, $correo);
    rewind($flujo);   // volver al principio para que cURL lo lea desde el inicio

    $curl = curl_init(SMTP_SERVIDOR);          // ej: smtps://smtp.gmail.com:465
    curl_setopt_array($curl, [
        CURLOPT_USERNAME  => SMTP_USUARIO,     // el correo de la empresa
        CURLOPT_PASSWORD  => SMTP_PASSWORD,    // su contraseña de aplicación
        CURLOPT_USE_SSL   => CURLUSESSL_ALL,   // todo cifrado, o no se envía
        CURLOPT_MAIL_FROM => '<' . $remitente . '>',
        CURLOPT_MAIL_RCPT => ['<' . $para . '>'],
        CURLOPT_UPLOAD    => true,             // "subir" el correo al servidor
        CURLOPT_INFILE    => $flujo,
        CURLOPT_TIMEOUT   => 15,               // si en 15 s no ha ido, se da por fallido
    ]);

    $ok = curl_exec($curl);

    if ($ok === false) {
        error_log('Envío de correo a ' . $para . ' falló: ' . curl_error($curl));
    }

    curl_close($curl);
    fclose($flujo);

    return $ok !== false;
}

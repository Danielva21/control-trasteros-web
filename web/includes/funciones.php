<?php
/* #########################################################
   includes/funciones.php — FUNCIONES PEQUEÑAS QUE SE REPITEN

   Una función = un trozo de código con nombre que se puede
   usar muchas veces. Se "llama" escribiendo su nombre:
       echo fecha_es('2026-10-14 10:46:12');   // 14/10/2026 10:46

   CÓMO SE USA:
       require_once __DIR__ . '/../includes/funciones.php';
   ######################################################### */



/* =========================================================
   fecha_es($fecha, $con_hora)
   Convierte una fecha de la BD ("2026-10-14 10:46:12") al
   formato español ("14/10/2026 10:46").
     - $fecha:    la fecha tal como viene de la BD (o null).
     - $con_hora: true = con hora (por defecto); false = solo el día.
     - $si_vacia: lo que se devuelve si la fecha es NULL.
   ========================================================= */

function fecha_es($fecha, $con_hora = true, $si_vacia = '—')
{
    if ($fecha === null) {
        return $si_vacia;
    }

    $formato = $con_hora ? 'd/m/Y H:i' : 'd/m/Y';

    // strtotime() convierte el texto de la BD en un número que PHP entiende;
    // date() lo escribe con el formato que le pidamos.
    return date($formato, strtotime($fecha));
}



/* =========================================================
   texto_resultado($resultado)
   Traduce el resultado de un acceso (como se guarda en la BD)
   al texto y la píldora de color que se enseñan en pantalla.
   Devuelve un array: ['texto' => ..., 'clase' => ...]
   ========================================================= */

function texto_resultado($resultado)
{
    // match = como un switch, pero más corto: según el valor, devuelve una cosa u otra
    return match ($resultado) {
        'ok'        => ['texto' => 'Abierta',     'clase' => 'pill-ok'],
        'denegado'  => ['texto' => 'Denegado',    'clase' => 'pill-error'],
        'caducado'  => ['texto' => 'Caducado',    'clase' => 'pill-aviso'],
        'error_plc' => ['texto' => 'Error PLC',   'clase' => 'pill-error'],
        default     => ['texto' => $resultado,    'clase' => 'pill-neutra'],
    };
}



/* #########################################################
   FUNCIONES PARA LOS FORMULARIOS (bloque A)
   ######################################################### */



/* =========================================================
   MENSAJES "FLASH": aviso que se ve UNA vez tras una acción
   ("Usuario creado", "El email ya existe"…).

   Patrón POST → guardar → REDIRIGIR → GET:
     1. El formulario se envía (POST) y PHP guarda en la BD.
     2. PHP guarda el mensaje en la SESIÓN y redirige a la página.
     3. La página se carga normal (GET), saca el mensaje y lo borra.
   Así, si el usuario pulsa F5, no se vuelve a enviar el formulario
   (no se crearía el usuario dos veces).
   ========================================================= */

// Guardar un mensaje. $tipo: 'ok' (verde) o 'error' (rojo)
function mensaje_guardar($tipo, $texto)
{
    $_SESSION['mensaje'] = ['tipo' => $tipo, 'texto' => $texto];
}

// Sacar el mensaje (y borrarlo, para que no salga otra vez). null si no hay.
function mensaje_sacar()
{
    $mensaje = $_SESSION['mensaje'] ?? null;
    unset($_SESSION['mensaje']);
    return $mensaje;
}

// Redirigir a una página y parar (paso 2 del patrón)
function volver_a($pagina)
{
    header('Location: ' . $pagina);
    exit;
}



/* =========================================================
   fecha_formulario($texto, $fin_del_dia)
   Comprueba una fecha que llega de un <input type="date">
   (formato "2026-10-14") y la prepara para la BD.
     - Devuelve "2026-10-14 00:00:00" (o "23:59:59" si $fin_del_dia,
       para que un permiso que acaba el día 14 sirva TODO el día 14).
     - Devuelve false si la fecha no es válida.
   ========================================================= */

function fecha_formulario($texto, $fin_del_dia = false)
{
    // createFromFormat: intenta leer el texto con ese formato exacto
    $fecha = DateTime::createFromFormat('Y-m-d', $texto);

    // Si no se pudo leer, o PHP la "corrigió" (ej: 31 de febrero → 3 de marzo), no vale
    if ($fecha === false || $fecha->format('Y-m-d') !== $texto) {
        return false;
    }

    return $texto . ($fin_del_dia ? ' 23:59:59' : ' 00:00:00');
}



/* =========================================================
   cambiar_password($pdo, $usuario_id, $actual, $nueva, $repetida)
   La usan Ajustes (admin) y Mi perfil (cliente).
   Devuelve '' si todo fue bien, o el texto del error.
   ========================================================= */

const PASSWORD_MINIMO = 8;   // longitud mínima de las contraseñas NUEVAS

function cambiar_password($pdo, $usuario_id, $actual, $nueva, $repetida)
{
    // 1. La contraseña actual tiene que ser la buena (por si alguien coge el móvil desbloqueado)
    $consulta = $pdo->prepare('SELECT password_hash FROM usuarios WHERE id = ?');
    $consulta->execute([$usuario_id]);
    $hash = $consulta->fetchColumn();

    if ($hash === false || !password_verify($actual, $hash)) {
        return 'La contraseña actual no es correcta.';
    }

    // 2. La nueva: mínimo de caracteres y escrita igual dos veces
    // mb_strlen = número de caracteres (cuenta bien tildes y ñ)
    if (mb_strlen($nueva) < PASSWORD_MINIMO) {
        return 'La nueva contraseña debe tener al menos ' . PASSWORD_MINIMO . ' caracteres.';
    }
    if ($nueva !== $repetida) {
        return 'Las dos contraseñas nuevas no coinciden.';
    }

    // 3. Guardar el HASH de la nueva (nunca la contraseña tal cual)
    $pdo->prepare('UPDATE usuarios SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($nueva, PASSWORD_DEFAULT), $usuario_id]);

    return '';
}



/* =========================================================
   es_duplicado($e)
   Cuando se intenta guardar un email (o un código PLC) que ya
   existe, la BD lo rechaza por el UNIQUE y PDO lanza un error
   con código 23000. Esta función dice si el error es ese.
   ========================================================= */

function es_duplicado(PDOException $e)
{
    return $e->getCode() === '23000';
}



/* =========================================================
   texto_estado_puerta($estado)
   Traduce el estado de una puerta (como lo da nodered_estados())
   al texto y la píldora de color para el panel admin.
   ========================================================= */

function texto_estado_puerta($estado)
{
    return match ($estado) {
        'cerrada'      => ['texto' => 'Cerrada',      'clase' => 'pill-ok'],
        'abierta'      => ['texto' => 'Abierta',      'clase' => 'pill-aviso'],
        'abriendo'     => ['texto' => 'Abriendo…',    'clase' => 'pill-aviso'],
        'sin_conexion' => ['texto' => 'Sin conexión', 'clase' => 'pill-error'],
        default        => ['texto' => 'Sin datos',    'clase' => 'pill-neutra'],
    };
}



/* =========================================================
   empresa_datos($pdo)
   Lee la ficha de la empresa (tabla "empresa", una sola fila
   con id = 1): nombre, teléfono, email, horario y normas.
   Así esos textos salen de la BD y no van escritos en el código.

   Si por lo que sea la fila no existe, devuelve todo vacío
   (en vez de false) para que las páginas no fallen.
   ========================================================= */

function empresa_datos($pdo)
{
    $fila = $pdo->query(
        'SELECT nombre, razon_social, cif, domicilio, registro, telefono, email, horario, normas
           FROM empresa
          WHERE id = 1'
    )->fetch();

    if ($fila === false) {
        return ['nombre' => '', 'razon_social' => '', 'cif' => '', 'domicilio' => '', 'registro' => '',
                'telefono' => '', 'email' => '', 'horario' => '', 'normas' => ''];
    }
    return $fila;
}



/* =========================================================
   enlace_telefono($telefono)
   Convierte el teléfono que se ve ("600 000 000") en lo que
   necesita un enlace "tel:" ("600000000"): quita todo lo que
   no sea número o "+". Así, en el móvil, tocarlo llama.
   ========================================================= */

function enlace_telefono($telefono)
{
    return 'tel:' . preg_replace('/[^0-9+]/', '', $telefono);
}



/* =========================================================
   icono($nombre)
   Devuelve el <svg> de un icono (Tabler Icons, trazo fino) para
   pintarlo en los menús:   <?= icono('casa') ?>

   Cada icono son solo sus "path" (los trazos). El <svg> que los
   envuelve es igual para todos, así se escribe una sola vez.
   currentColor = el icono toma el color del texto del enlace
   (gris, índigo si está activo, blanco en el sidebar…).

   Añadir un icono nuevo = añadir UNA línea al array.
   ========================================================= */

function icono($nombre)
{
    $iconos = [
        // --- Menú del cliente ---
        'casa'        => '<path d="M5 12H3l9-9 9 9h-2"/><path d="M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7"/><path d="M9 21v-6a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v6"/>',
        'puerta'      => '<path d="M14 12v.01"/><path d="M3 21h18"/><path d="M6 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16"/>',
        'historial'   => '<path d="M12 8v4l2 2"/><path d="M3.05 11a9 9 0 1 1 .5 4m-.5 5v-5h5"/>',
        'megafono'    => '<path d="M18 8a3 3 0 0 1 0 6"/><path d="M10 8v11a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1v-5"/><path d="M12 8l4.524-3.77A.9.9 0 0 1 18 4.922v12.156a.9.9 0 0 1-1.476.692L12 14H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1h8"/>',
        'normas'      => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><path d="M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-2a2 2 0 0 1-2-2z"/><path d="M9 12h.01M13 12h2M9 16h.01M13 16h2"/>',
        'soporte'     => '<path d="M4 14v-3a8 8 0 1 1 16 0v3"/><path d="M18 19c0 1.657-2.686 3-6 3"/><path d="M4 14a2 2 0 0 1 2-2h1a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-3z"/><path d="M15 14a2 2 0 0 1 2-2h1a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3z"/>',
        'usuario'     => '<path d="M8 7a4 4 0 1 0 8 0 4 4 0 0 0-8 0"/><path d="M6 21v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2"/>',
        'escudo'      => '<path d="M12 3a12 12 0 0 0 8.5 3A12 12 0 0 1 12 21 12 12 0 0 1 3.5 6 12 12 0 0 0 12 3"/>',
        'salir'       => '<path d="M14 8V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h7a2 2 0 0 0 2-2v-2"/><path d="M9 12h12l-3-3M18 15l3-3"/>',

        // --- Sidebar del admin ---
        'dashboard'   => '<path d="M5 4h4a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1"/><path d="M5 16h4a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-2a1 1 0 0 1 1-1"/><path d="M15 12h4a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1h-4a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1"/><path d="M15 4h4a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1h-4a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1"/>',
        'usuarios'    => '<path d="M5 7a4 4 0 1 0 8 0 4 4 0 1 0-8 0"/><path d="M3 21v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/><path d="M21 21v-2a4 4 0 0 0-3-3.85"/>',
        'llave'       => '<path d="M16.555 3.843l3.602 3.602a2.877 2.877 0 0 1 0 4.069l-2.643 2.643a2.877 2.877 0 0 1-4.069 0l-.301-.301-6.558 6.558a2 2 0 0 1-1.239.578L5.172 21H4a1 1 0 0 1-1-1v-1.172a2 2 0 0 1 .586-1.414L4 17h2v-2h2v-2l2.144-2.144-.301-.301a2.877 2.877 0 0 1 0-4.069l2.643-2.643a2.877 2.877 0 0 1 4.069 0z"/><path d="M15 9h.01"/>',
        'grafica'     => '<path d="M3 13a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M15 9a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1h-4a1 1 0 0 1-1-1z"/><path d="M9 5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4a1 1 0 0 1-1-1z"/><path d="M4 20h14"/>',
        'red'         => '<path d="M3 15a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M17 17v.01M13 17v.01M15 13v-2"/><path d="M11.75 8.75a4 4 0 0 1 6.5 0"/><path d="M8.5 6.5a8 8 0 0 1 13 0"/>',
        'ajustes'     => '<path d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 0 0 1.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 0 0-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 0 0-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 0 0-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 0 0-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 0 0 1.066-2.573c-.94-1.543.826-3.31 2.37-2.37 1 .608 2.296.07 2.572-1.065z"/><path d="M9 12a3 3 0 1 0 6 0 3 3 0 0 0-6 0"/>',
        'ojo'         => '<path d="M10 12a2 2 0 1 0 4 0 2 2 0 0 0-4 0"/><path d="M21 12c-2.4 4-5.4 6-9 6s-6.6-2-9-6c2.4-4 5.4-6 9-6s6.6 2 9 6"/>',
    ];

    // Si el nombre no existe, no se pinta nada (mejor que romper la página)
    if (!isset($iconos[$nombre])) {
        return '';
    }

    // aria-hidden: el lector de pantalla lo salta (el texto del enlace ya dice qué es)
    return '<svg class="icono" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" '
         . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
         . $iconos[$nombre]
         . '</svg>';
}



/* =========================================================
   ip_cliente(): LA IP REAL DE QUIEN VISITA LA WEB
   Se usa para el límite de intentos de login por IP y para
   apuntar la IP en el historial de accesos.

   REMOTE_ADDR = la IP de quien está CONECTADO al servidor. No se puede
   falsificar (la pone la conexión), pero detrás de un túnel es la del
   túnel, la misma para todos los visitantes.

   El túnel añade la IP real en una cabecera (PROXY_CABECERA). Las
   cabeceras las escribe quien hace la petición, así que cualquiera
   podría mandar "CF-Connecting-IP: 1.2.3.4" para hacerse pasar por otro
   y saltarse el límite. Por eso SOLO se lee si la conexión viene del
   túnel (PROXY_IPS, en config.php). Explicado en SEGURIDAD.md.
   ========================================================= */
function ip_cliente()
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    // defined(): por si un config.php antiguo no tiene estas dos líneas
    $proxies  = defined('PROXY_IPS') ? PROXY_IPS : [];
    $cabecera = defined('PROXY_CABECERA') ? PROXY_CABECERA : '';

    if (in_array($ip, $proxies, true) && !empty($_SERVER[$cabecera])) {
        $real = trim($_SERVER[$cabecera]);

        // Solo si de verdad es una IP (v4 o v6); si no, nos quedamos con REMOTE_ADDR
        if (filter_var($real, FILTER_VALIDATE_IP) !== false) {
            $ip = $real;
        }
    }

    return $ip;
}

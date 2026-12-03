<?php
/* #########################################################
   recuperar.php — "¿LA HAS OLVIDADO?" (recuperar la contraseña)

   Dos pasos en la misma página:
     PASO 1: el cliente escribe su email → se le envía un código
             de 6 cifras (aleatorio, nuevo cada vez).
     PASO 2: escribe el código + la contraseña nueva (dos veces)
             → se cambia y vuelve al login.

   ¿En qué paso estamos? Lo dice la sesión: si ya ha pedido el
   código, $_SESSION['recuperar_email'] guarda el email → paso 2.

   Mismo diseño que el login (login.css).

   SEGURIDAD (resumen):
     · El código es aleatorio (random_int), NUEVO cada vez, y se
       guarda con hash. Caduca en 15 min y solo sirve una vez.
     · Máximo 5 fallos por código; después hay que pedir otro.
     · No se puede pedir otro código antes de 1 minuto (anti-spam).
     · Siempre el mismo mensaje, exista el email o no (no revela
       qué emails están dados de alta).
     · CSRF en los dos formularios y consultas preparadas.
   ######################################################### */



/* =========================================================
   0. SESIÓN, CONEXIÓN Y FUNCIONES
   ========================================================= */

require_once __DIR__ . '/includes/sesion.php';      // sesión con cookie segura
require      __DIR__ . '/includes/config.php';      // $pdo y datos SMTP
require_once __DIR__ . '/includes/csrf.php';        // token CSRF
require_once __DIR__ . '/includes/funciones.php';   // mensajes, empresa_datos, PASSWORD_MINIMO…
require_once __DIR__ . '/includes/correo.php';      // enviar_correo()

const PAGINA_ACTUAL = 'recuperar.php';

// LÍMITE POR IP (tabla peticiones_recuperar): 10 peticiones en 15 minutos
// desde una misma IP (códigos pedidos + códigos mal escritos) → esa IP
// espera 15 minutos. Ver la tabla en database/trasteros_schema.sql (8b).
const RECUPERAR_IP_MAXIMO  = 10;
const RECUPERAR_IP_MINUTOS = 15;


/* =========================================================
   recuperar_contar_ip($pdo, $ip): apuntar UNA petición de esta IP.
   Misma consulta que el bloqueo por IP del login (index.php):
   si la última fue hace menos de 15 min → +1; si no → vuelve a 1.
   ========================================================= */
function recuperar_contar_ip($pdo, $ip)
{
    $pdo->prepare(
        'INSERT INTO peticiones_recuperar (ip, peticiones, ultima)
              VALUES (?, 1, NOW())
         ON DUPLICATE KEY UPDATE
              peticiones = IF(ultima > NOW() - INTERVAL ? MINUTE, peticiones + 1, 1),
              ultima     = NOW()'
    )->execute([$ip, RECUPERAR_IP_MINUTOS]);
}

$empresa = empresa_datos($pdo);   // para el nombre de la empresa en la marca



/* =========================================================
   1. "PEDIR OTRO CÓDIGO / USAR OTRO EMAIL"
   El enlace del paso 2 lleva ?otro=1 → se olvida el email
   y se vuelve al paso 1.
   ========================================================= */

if (isset($_GET['otro'])) {
    unset($_SESSION['recuperar_email']);
    volver_a(PAGINA_ACTUAL);
}



/* #########################################################
   2. ACCIONES (POST)
   Patrón de siempre: csrf_comprobar → validar → BD → mensaje → volver_a
   ######################################################### */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_comprobar();

    $accion = $_POST['accion'] ?? '';


    // ¿Esta IP ha usado ya demasiado esta página? (vale para los dos pasos)
    // "minutos" = cuántos le quedan de espera (CEIL redondea hacia arriba).
    $ip = ip_cliente();

    $consulta = $pdo->prepare(
        'SELECT CEIL(TIMESTAMPDIFF(SECOND, NOW(), ultima + INTERVAL ? MINUTE) / 60) AS minutos
           FROM peticiones_recuperar
          WHERE ip = ?
            AND peticiones >= ?
            AND ultima > NOW() - INTERVAL ? MINUTE'
    );
    $consulta->execute([RECUPERAR_IP_MINUTOS, $ip, RECUPERAR_IP_MAXIMO, RECUPERAR_IP_MINUTOS]);
    $espera = $consulta->fetch();

    if ($espera !== false) {
        // ⛔ No se pide código ni se comprueba nada. El mensaje no revela
        // ningún email: es igual para todos los que vengan de esta IP.
        $minutos = max(1, (int) $espera['minutos']);
        mensaje_guardar('error', 'Demasiadas peticiones desde tu conexión. Espera ' . $minutos . ' '
                               . ($minutos === 1 ? 'minuto' : 'minutos') . ' y vuelve a intentarlo.');
        volver_a(PAGINA_ACTUAL);
    }


    // Máximo de fallos al meter un código (después hay que pedir otro)
    $intentos_maximos = 5;


    /* =====================================================
       PARTE A — PASO 1: PEDIR EL CÓDIGO
       ===================================================== */

    if ($accion === 'pedir_codigo') {

        // A1. El email, igual que en el login: sin espacios y en minúsculas
        $email = strtolower(trim($_POST['email'] ?? ''));

        // Si no tiene forma de email, se dice (esto no revela nada: es solo el formato)
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            mensaje_guardar('error', 'Escribe un email válido.');
            volver_a(PAGINA_ACTUAL);
        }


        // Cuenta como una petición de esta IP (exista el email o no:
        // si solo contaran los que existen, se notaría qué emails hay)
        recuperar_contar_ip($pdo, $ip);


        // A2. Buscar al usuario (SENTENCIA PREPARADA).
        // "pedido_hace_poco": si al código que ya tiene le quedan MÁS de 14 de sus
        // 15 minutos, es que lo pidió hace menos de 1 minuto → no se manda otro
        // (así nadie puede usar la web para llenar de correos a un cliente).
        // Si no tiene código (NULL), la comparación da NULL → cuenta como "no".
        $consulta = $pdo->prepare(
            'SELECT id, activo,
                    recuperar_caduca > NOW() + INTERVAL 14 MINUTE AS pedido_hace_poco
               FROM usuarios
              WHERE email = ?
              LIMIT 1'
        );
        $consulta->execute([$email]);
        $usuario = $consulta->fetch();


        // A3. Solo si existe, está activo y no lo ha pedido hace menos de 1 minuto
        if ($usuario !== false
            && (int) $usuario['activo'] === 1
            && (int) $usuario['pedido_hace_poco'] !== 1) {

            // Código NUEVO cada vez: random_int() = aleatorio seguro (no se puede predecir)
            $codigo = (string) random_int(100000, 999999);

            // Se guarda con HASH (como una contraseña): si alguien viera la BD,
            // no podría leer el código. Caduca en 15 min y los fallos vuelven a 0.
            // Si ya tenía un código anterior, este lo SUSTITUYE (el viejo deja de valer).
            $pdo->prepare(
                'UPDATE usuarios
                    SET recuperar_codigo   = ?,
                        recuperar_caduca   = NOW() + INTERVAL 15 MINUTE,
                        recuperar_intentos = 0
                  WHERE id = ?'
            )->execute([password_hash($codigo, PASSWORD_DEFAULT), $usuario['id']]);

            // El correo (sale de la cuenta de la empresa, con su nombre)
            $texto = "Hola:\n\n"
                   . "Has pedido crear una contraseña nueva para entrar en tu trastero.\n\n"
                   . "Tu código es:   $codigo\n\n"
                   . "Escríbelo en la web. Caduca en 15 minutos y solo sirve una vez.\n\n"
                   . "Si no lo has pedido tú, ignora este correo: tu contraseña no cambia.\n";

            enviar_correo($email, 'Tu código para cambiar la contraseña', $texto, $empresa['nombre']);
        }


        // A4. SIEMPRE lo mismo, exista el email o no: así nadie puede
        // averiguar qué emails están dados de alta.
        $_SESSION['recuperar_email'] = $email;   // → la página pasa al paso 2
        mensaje_guardar('ok', 'Si ese email está registrado, te hemos enviado un código. Revisa también la carpeta de spam.');
        volver_a(PAGINA_ACTUAL);
    }


    /* =====================================================
       PARTE B — PASO 2: CAMBIAR LA CONTRASEÑA
       ===================================================== */

    if ($accion === 'cambiar_password') {

        // B1. El email viene de la SESIÓN (no del formulario: así no se puede
        // cambiar a mano para probar códigos contra otra cuenta)
        $email = $_SESSION['recuperar_email'] ?? null;
        if ($email === null) {
            volver_a(PAGINA_ACTUAL);   // no ha pedido código → al paso 1
        }

        $codigo   = trim($_POST['codigo'] ?? '');
        $nueva    = $_POST['nueva'] ?? '';
        $repetida = $_POST['repetida'] ?? '';


        // B2. PRIMERO las contraseñas: un despiste al escribirlas no gasta intentos del código
        if (mb_strlen($nueva) < PASSWORD_MINIMO) {
            mensaje_guardar('error', 'La contraseña nueva debe tener al menos ' . PASSWORD_MINIMO . ' caracteres.');
            volver_a(PAGINA_ACTUAL);
        }
        if ($nueva !== $repetida) {
            mensaje_guardar('error', 'Las dos contraseñas no coinciden.');
            volver_a(PAGINA_ACTUAL);
        }


        // B3. Buscar al usuario y su código (SENTENCIA PREPARADA).
        // "vigente" = 1 si el código aún no ha caducado (lo calcula MariaDB con su hora).
        $consulta = $pdo->prepare(
            'SELECT id, recuperar_codigo, recuperar_intentos,
                    recuperar_caduca > NOW() AS vigente
               FROM usuarios
              WHERE email = ? AND activo = 1
              LIMIT 1'
        );
        $consulta->execute([$email]);
        $usuario = $consulta->fetch();


        // B4. ¿Hay un código que se pueda usar? Mismo mensaje para todos los
        // casos (no existe, sin código, caducado, sin intentos): no se da pistas.
        if ($usuario === false
            || $usuario['recuperar_codigo'] === null
            || (int) $usuario['vigente'] !== 1
            || (int) $usuario['recuperar_intentos'] >= $intentos_maximos) {

            recuperar_contar_ip($pdo, $ip);   // intento fallido → cuenta para la IP
            mensaje_guardar('error', 'El código no es válido o ha caducado. Pide uno nuevo.');
            volver_a(PAGINA_ACTUAL);
        }


        // B5. ¿Coincide el código? password_verify() compara con el hash guardado
        if (!password_verify($codigo, $usuario['recuperar_codigo'])) {

            // Fallo → sumar un intento (al código y a la IP)
            recuperar_contar_ip($pdo, $ip);
            $pdo->prepare('UPDATE usuarios SET recuperar_intentos = recuperar_intentos + 1 WHERE id = ?')
                ->execute([$usuario['id']]);

            $quedan = $intentos_maximos - ((int) $usuario['recuperar_intentos'] + 1);

            if ($quedan > 0) {
                // "1 intento" / "2 intentos" (singular o plural)
                $palabra = ($quedan === 1) ? 'intento' : 'intentos';
                mensaje_guardar('error', 'Código incorrecto. Te quedan ' . $quedan . ' ' . $palabra . '.');
            } else {
                mensaje_guardar('error', 'Código incorrecto. Has agotado los intentos: pide un código nuevo.');
            }
            volver_a(PAGINA_ACTUAL);
        }


        // B6. TODO BIEN → contraseña nueva (con hash) y el código BORRADO
        // (ya no se puede volver a usar)
        $pdo->prepare(
            'UPDATE usuarios
                SET password_hash      = ?,
                    recuperar_codigo   = NULL,
                    recuperar_caduca   = NULL,
                    recuperar_intentos = 0
              WHERE id = ?'
        )->execute([password_hash($nueva, PASSWORD_DEFAULT), $usuario['id']]);

        // Si el login estaba BLOQUEADO por fallos (index.php), se desbloquea:
        // ya ha demostrado que es el dueño del correo.
        $pdo->prepare('UPDATE bloqueos_login SET fallos = 0 WHERE email = ?')
            ->execute([$email]);

        unset($_SESSION['recuperar_email']);
        mensaje_guardar('ok', 'Contraseña cambiada. Ya puedes entrar.');
        volver_a('index.php');   // el login enseña el mensaje
    }


    // Si nada ha redirigido antes, volvemos a esta misma página (GET)
    volver_a(PAGINA_ACTUAL);
}



/* =========================================================
   3. DATOS PARA EL HTML
   ========================================================= */

// ¿Paso 1 o paso 2? (ver explicación arriba)
$email_pedido = $_SESSION['recuperar_email'] ?? null;
$paso         = ($email_pedido === null) ? 1 : 2;

// Mensaje de la última acción ("te hemos enviado un código", errores…)
$mensaje = mensaje_sacar();

?>



<!-- #########################################################
     HTML (mismo esqueleto que el login, index.php)
     ######################################################### -->

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar contraseña · Control de Trasteros</title>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">   <!-- icono de la pestaña -->


    <!-- Modo claro/oscuro -->
    <script src="assets/js/tema.js"></script>

    <!-- Los mismos estilos que el login -->
    <link rel="stylesheet" href="assets/css/base.css">
    <link rel="stylesheet" href="assets/css/login.css">
</head>

<body>

<div class="login">


    <!-- ===== COLUMNA IZQUIERDA: marca + formulario ===== -->
    <div class="login-panel">

        <div class="login-fondo"></div>


        <!-- Marca (igual que en el login) -->
        <div class="marca">
            <div class="marca-icono">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                </svg>
            </div>
            <div class="marca-texto">
                <span class="marca-nombre">Control de Trasteros</span>
                <?php if ($empresa['nombre'] !== ''): ?>
                    <span class="marca-cliente"><?= htmlspecialchars($empresa['nombre']) ?></span>
                <?php endif; ?>
            </div>
        </div>


        <?php if ($paso === 1): ?>

            <!-- ========== PASO 1: pedir el código ========== -->
            <form class="login-form" method="post" action="recuperar.php">
                <?php csrf_campo(); ?>
                <input type="hidden" name="accion" value="pedir_codigo">

                <div class="login-cabecera">
                    <h1>¿Has olvidado tu contraseña?</h1>
                    <p>Escribe tu email y te enviaremos un código para crear una nueva.</p>
                </div>

                <?php if ($mensaje !== null): ?>
                    <p class="flash flash-<?= $mensaje['tipo'] ?>" role="status"><?= htmlspecialchars($mensaje['texto']) ?></p>
                <?php endif; ?>

                <div class="campo">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" placeholder="tu@email.com" autocomplete="username" required>
                </div>

                <button type="submit" class="btn btn-primario">Enviarme el código</button>
            </form>

        <?php else: ?>

            <!-- ========== PASO 2: código + contraseña nueva ========== -->
            <form class="login-form" method="post" action="recuperar.php">
                <?php csrf_campo(); ?>
                <input type="hidden" name="accion" value="cambiar_password">

                <div class="login-cabecera">
                    <h1>Crea una contraseña nueva</h1>
                    <p>Escribe el código que hemos enviado a <strong><?= htmlspecialchars($email_pedido) ?></strong>. Caduca en 15 minutos.</p>
                </div>

                <?php if ($mensaje !== null): ?>
                    <p class="flash flash-<?= $mensaje['tipo'] ?>" role="status"><?= htmlspecialchars($mensaje['texto']) ?></p>
                <?php endif; ?>

                <!-- inputmode="numeric" = en el móvil sale el teclado de números.
                     autocomplete="one-time-code" = algunos móviles lo rellenan solos. -->
                <div class="campo">
                    <label for="codigo">Código de 6 cifras</label>
                    <input id="codigo" name="codigo" type="text" inputmode="numeric" autocomplete="one-time-code"
                           pattern="[0-9]{6}" maxlength="6" placeholder="000000" required>
                </div>

                <div class="campo">
                    <label for="nueva">Contraseña nueva</label>
                    <input id="nueva" name="nueva" type="password" minlength="<?= PASSWORD_MINIMO ?>" autocomplete="new-password" required>
                </div>

                <div class="campo">
                    <label for="repetida">Repite la contraseña nueva</label>
                    <input id="repetida" name="repetida" type="password" minlength="<?= PASSWORD_MINIMO ?>" autocomplete="new-password" required>
                </div>

                <button type="submit" class="btn btn-primario">Cambiar contraseña</button>

                <p class="login-ayuda">¿No te ha llegado? <a href="recuperar.php?otro=1">Pedir otro código</a></p>
            </form>

        <?php endif; ?>


        <p class="login-ayuda"><a href="index.php">← Volver al inicio de sesión</a></p>

        <!-- Aviso legal, privacidad y cookies (legal.php): la ley pide que se puedan
             consultar ANTES de dar ningún dato, por eso están ya en esta pantalla -->
        <nav class="enlaces-legales" aria-label="Información legal">
            <a href="legal.php#aviso-legal">Aviso legal</a>
            <a href="legal.php#privacidad">Privacidad</a>
            <a href="legal.php#cookies">Cookies</a>
        </nav>

    </div>


    <!-- ===== COLUMNA DERECHA: foto (solo en PC), igual que el login ===== -->
    <div class="login-foto">
        <img src="assets/img/producto.svg" alt="Cuadro eléctrico con el PLC y la cerradura del trastero">
        <div class="login-eslogan">
            <span class="eslogan-titulo">Abre tu trastero desde el móvil. Sin llaves.</span>
            <span class="eslogan-texto">Acceso 24 h, historial de aperturas y avisos al momento.</span>
        </div>
    </div>


</div>

</body>
</html>

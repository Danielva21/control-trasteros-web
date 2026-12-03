<?php
/* #########################################################
index.php — PANTALLA DE LOGIN

Este archivo tiene dos partes:
PARTE 1 (PHP): sesión, usuarios de prueba y lógica del login.
PARTE 2 (HTML): lo que se ve en pantalla.
   ######################################################### */



/* =========================================================
1.1 SESIÓN
Arranca (o recupera) la sesión. Tiene que ir ANTES de
cualquier HTML, porque usa una cookie y las cookies se
envían antes que el contenido.
   ========================================================= */

require_once __DIR__ . '/includes/sesion.php';   // arranca la sesión con cookie segura



/* =========================================================
1.2 CONEXIÓN A LA BASE DE DATOS
Los usuarios ya NO están en un array: están en la tabla
"usuarios" de MariaDB. config.php crea la variable $pdo
(la conexión). Contraseña de prueba de todos: 1234.
   ========================================================= */

require __DIR__ . '/includes/config.php';

// Token CSRF (protección de formularios, ver includes/csrf.php)
require_once __DIR__ . '/includes/csrf.php';

// Funciones comunes (aquí se usa empresa_datos)
require_once __DIR__ . '/includes/funciones.php';

// enviar_correo(): para avisar al dueño de una cuenta cuando se bloquea
require_once __DIR__ . '/includes/correo.php';

// Ficha de la empresa (tabla "empresa"): su nombre y cómo contactar
// con soporte salen de la BD, no van escritos en el código.
$empresa = empresa_datos($pdo);

// Enlace de "Contacta con soporte": teléfono si hay; si no, email; si no, nada.
if ($empresa['telefono'] !== '') {
    $enlace_soporte = enlace_telefono($empresa['telefono']);
} elseif ($empresa['email'] !== '') {
    $enlace_soporte = 'mailto:' . $empresa['email'];
} else {
    $enlace_soporte = '';
}



/* =========================================================
1.3 LÓGICA DEL LOGIN
Si ya hay sesión (p. ej. "Mantener la sesión iniciada"), se
entra directo a su zona sin ver el login.
"Recordar la contraseña" lo hace el gestor de contraseñas
del navegador (gracias a los autocomplete del formulario).
   ========================================================= */

$error = '';   // mensaje de error para el HTML (vacío = no hay error)
$email = '';   // para volver a rellenar el campo si falla

// BLOQUEO POR INTENTOS (tabla bloqueos_login): 5 fallos seguidos con un
// email → ese email no puede entrar durante 15 minutos.
// Así nadie puede probar miles de contraseñas contra una cuenta.
const LOGIN_FALLOS_MAXIMOS  = 5;
const LOGIN_MINUTOS_BLOQUEO = 15;

// BLOQUEO POR IP (tabla bloqueos_ip): 20 fallos en 15 minutos desde una misma
// IP (con el email que sea) → esa IP no puede intentar entrar durante 15 minutos.
// Así nadie puede probar UNA contraseña típica en MUCHAS cuentas (cada cuenta
// solo tendría 1 fallo y el bloqueo por email nunca saltaría).
// 20 y no 5: detrás de una misma IP puede haber varias personas (una oficina,
// un móvil con datos), y no queremos bloquear a gente que solo se equivoca.
const IP_FALLOS_MAXIMOS  = 20;
const IP_MINUTOS_BLOQUEO = 15;

// ¿Ya ha entrado antes y la sesión sigue viva? (p. ej. marcó "Mantener la
// sesión iniciada") → directo a su zona, sin volver a escribir la contraseña.
// Si su cuenta ya no está activa, solo_usuario.php le echa en esa página.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_SESSION['usuario_id'])) {
    header('Location: ' . ($_SESSION['rol'] === 'admin' ? 'admin/' : 'usuario/'));
    exit;
}

// ¿Se ha pulsado "Entrar"? (el formulario envía por POST; abrir la página normal es GET)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Lo primero: comprobar que el formulario viene de NUESTRA página
    csrf_comprobar();

    // Lo que ha escrito el usuario. "?? ''" = si no llega, cadena vacía.
    // trim() quita espacios al principio y al final del email.
    // strtolower() lo pasa a minúsculas: "Dani@Gmail.com" = "dani@gmail.com"
    // (los emails no distinguen mayúsculas; en el array/BD se guardan en minúsculas).
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    // La columna email de bloqueos_login admite 150 caracteres (como usuarios.email).
    // Un "email" más largo no puede existir: se corta para poder contar sus fallos igual.
    $email = mb_substr($email, 0, 150);

    // IP real de quien intenta entrar (detrás del túnel, ver ip_cliente())
    $ip = ip_cliente();


    // --- Paso 0a: ¿esta IP está BLOQUEADA? ---
    // Misma idea que el bloqueo por email (paso 0b), pero contando por IP.
    $consulta = $pdo->prepare(
        'SELECT CEIL(TIMESTAMPDIFF(SECOND, NOW(), ultimo_fallo + INTERVAL ? MINUTE) / 60) AS minutos
           FROM bloqueos_ip
          WHERE ip = ?
            AND fallos >= ?
            AND ultimo_fallo > NOW() - INTERVAL ? MINUTE'
    );
    $consulta->execute([IP_MINUTOS_BLOQUEO, $ip, IP_FALLOS_MAXIMOS, IP_MINUTOS_BLOQUEO]);
    $bloqueo_ip = $consulta->fetch();   // false = no está bloqueada


    // --- Paso 0b: ¿este email está BLOQUEADO? ---
    // Bloqueado = tiene 5 fallos o más Y el último fue hace menos de 15 minutos.
    // "minutos" = cuántos minutos le quedan (CEIL redondea hacia arriba: 4,2 → 5).
    $consulta = $pdo->prepare(
        'SELECT CEIL(TIMESTAMPDIFF(SECOND, NOW(), ultimo_fallo + INTERVAL ? MINUTE) / 60) AS minutos
           FROM bloqueos_login
          WHERE email = ?
            AND fallos >= ?
            AND ultimo_fallo > NOW() - INTERVAL ? MINUTE'
    );
    $consulta->execute([LOGIN_MINUTOS_BLOQUEO, $email, LOGIN_FALLOS_MAXIMOS, LOGIN_MINUTOS_BLOQUEO]);
    $bloqueo = $consulta->fetch();   // false = no está bloqueado


    // --- Paso A: buscar el usuario por email en la BD ---
    // SENTENCIA PREPARADA (obligatorio, ver CLAUDE.md):
    //   1. prepare(): mandamos la consulta con un HUECO "?" en vez del email.
    //   2. execute([...]): mandamos el email APARTE, para rellenar el hueco.
    // Así, aunque alguien escriba algo malicioso en el campo email
    // (ej: ' OR 1=1 --), la BD lo trata como un texto a buscar,
    // NUNCA como parte de la consulta. Esto evita la "inyección SQL".
    $consulta = $pdo->prepare(
        'SELECT id, nombre, email, password_hash, rol, activo
           FROM usuarios
          WHERE email = ?
          LIMIT 1'
    );
    $consulta->execute([$email]);

    // fetch() = dame UNA fila. Si no hay ninguna, devuelve false.
    $encontrado = $consulta->fetch();


    // --- Paso B: comprobar bloqueo, que existe, está activo y la contraseña coincide ---
    // (int) convierte a número: la BD devuelve "activo" como texto "1".
    if ($bloqueo_ip !== false) {

        // ⛔ IP bloqueada: tampoco se mira la contraseña, sea cual sea el email.
        $minutos = max(1, (int) $bloqueo_ip['minutos']);
        $error = 'Demasiados intentos fallidos desde tu conexión. Espera ' . $minutos . ' '
               . ($minutos === 1 ? 'minuto' : 'minutos') . ' y vuelve a intentarlo.';

    } elseif ($bloqueo !== false) {

        // ⛔ Bloqueado: NI SIQUIERA se mira la contraseña (aunque sea la buena).
        // El mensaje es el mismo exista el email o no.
        $minutos = max(1, (int) $bloqueo['minutos']);
        $error = 'Demasiados intentos fallidos. Espera ' . $minutos . ' '
               . ($minutos === 1 ? 'minuto' : 'minutos')
               . ' o recupera tu contraseña con "¿La has olvidado?".';

    } elseif ($encontrado !== false
        && (int) $encontrado['activo'] === 1
        && password_verify($password, $encontrado['password_hash'])) {

        // ✅ Login correcto
        session_regenerate_id(true);   // ID de sesión NUEVO al entrar (evita "fijación de sesión")

        // Contador de fallos a 0 (si no tenía fila, este UPDATE no hace nada)
        $pdo->prepare('UPDATE bloqueos_login SET fallos = 0 WHERE email = ?')
            ->execute([$email]);

        // OJO: el contador de la IP (bloqueos_ip) NO se pone a 0 al entrar bien.
        // Si se hiciera, un atacante con una cuenta propia podría ir alternando:
        // 19 intentos contra otras cuentas → entra con la suya (contador a 0) →
        // otros 19... y nunca se bloquearía. Se deja que caduque solo (15 min).

        // Apuntamos en la BD cuándo ha entrado (columna ultimo_acceso).
        // NOW() = fecha y hora actuales, las pone MariaDB.
        $pdo->prepare('UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?')
            ->execute([$encontrado['id']]);

        // Guardamos en la sesión QUIÉN es. Nunca la contraseña.
        $_SESSION['usuario_id'] = $encontrado['id'];
        $_SESSION['nombre']     = $encontrado['nombre'];
        $_SESSION['email']      = $encontrado['email'];
        $_SESSION['rol']        = $encontrado['rol'];

        // Para la caducidad por inactividad (includes/sesion.php)
        $_SESSION['ultima_actividad'] = time();

        // "Mantener la sesión iniciada": una casilla marcada llega en el POST;
        // sin marcar, NO llega (por eso isset).
        $_SESSION['recordar'] = isset($_POST['recordar']);

        if ($_SESSION['recordar']) {
            // La cookie de sesión pasa a durar 30 días (normalmente se borra al
            // cerrar el navegador). Mismas opciones de seguridad que en sesion.php.
            $p = session_get_cookie_params();
            setcookie(session_name(), session_id(), [
                'expires'  => time() + SESION_DIAS_RECORDAR * 24 * 60 * 60,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'],
            ]);
        }


        // --- Paso C: redirigir según el rol ---
        if ($encontrado['rol'] === 'admin') {
            header('Location: admin/');     // empresario → panel de administración
        } else {
            header('Location: usuario/');   // cliente → sus puertas
        }
        exit;   // imprescindible: si no, PHP seguiría pintando el login

    } else {
        // ❌ Algo ha fallado. Mismo mensaje para email o contraseña:
        // así nadie puede averiguar qué emails existen.
        $error = 'Email o contraseña incorrectos.';

        // Apuntar el fallo (exista el email o no).
        //   · Primera vez con este email → se crea su fila con 1 fallo.
        //   · Ya tenía fila (ON DUPLICATE KEY = el email ya está) →
        //       si su último fallo fue hace MENOS de 15 min → fallos + 1
        //       si fue hace más (fallos "viejos")            → vuelve a empezar en 1
        // OJO: "fallos" se calcula ANTES de cambiar "ultimo_fallo" (MariaDB
        // aplica los SET en orden), por eso fallos va primero.
        $pdo->prepare(
            'INSERT INTO bloqueos_login (email, fallos, ultimo_fallo)
                  VALUES (?, 1, NOW())
             ON DUPLICATE KEY UPDATE
                  fallos       = IF(ultimo_fallo > NOW() - INTERVAL ? MINUTE, fallos + 1, 1),
                  ultimo_fallo = NOW()'
        )->execute([$email, LOGIN_MINUTOS_BLOQUEO]);

        // Y lo mismo para la IP (misma consulta, otra tabla)
        $pdo->prepare(
            'INSERT INTO bloqueos_ip (ip, fallos, ultimo_fallo)
                  VALUES (?, 1, NOW())
             ON DUPLICATE KEY UPDATE
                  fallos       = IF(ultimo_fallo > NOW() - INTERVAL ? MINUTE, fallos + 1, 1),
                  ultimo_fallo = NOW()'
        )->execute([$ip, IP_MINUTOS_BLOQUEO]);


        // ¿Este fallo ha BLOQUEADO la cuenta? (justo ahora ha llegado a 5)
        // Entonces se avisa por correo al DUEÑO de la cuenta.
        //   · Solo si el email existe y está activo (no se manda a emails inventados).
        //   · Solo en el 5º fallo exacto: mientras está bloqueada no se cuentan más
        //     fallos, así que el aviso sale UNA vez por bloqueo (no llena la bandeja).
        $consulta = $pdo->prepare('SELECT fallos FROM bloqueos_login WHERE email = ?');
        $consulta->execute([$email]);
        $fallos = (int) $consulta->fetchColumn();

        if ($fallos === LOGIN_FALLOS_MAXIMOS
            && $encontrado !== false
            && (int) $encontrado['activo'] === 1) {

            $texto = 'Hola, ' . $encontrado['nombre'] . ":\n\n"
                   . 'Alguien ha intentado entrar en tu cuenta con una contraseña incorrecta '
                   . LOGIN_FALLOS_MAXIMOS . " veces seguidas.\n\n"
                   . 'Por seguridad, hemos bloqueado el acceso durante ' . LOGIN_MINUTOS_BLOQUEO . " minutos.\n\n"
                   . "· Si has sido tú y no recuerdas la contraseña, usa \"¿La has olvidado?\" en la pantalla de acceso: al cambiarla se desbloquea al momento.\n"
                   . "· Si NO has sido tú, tu cuenta sigue protegida. Te recomendamos cambiar la contraseña desde \"Mi perfil\" y, si se repite, avisar a soporte.\n";

            enviar_correo($encontrado['email'], 'Aviso de seguridad: acceso bloqueado', $texto, $empresa['nombre']);
        }
    }
}

?>



<!-- #########################################################
    PARTE 2: HTML
    ######################################################### -->

<!DOCTYPE html>
<html lang="es">

<!-- =========================================================
    CABECERA (no se ve: título, fuente y estilos)
    ========================================================= -->
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso · Control de Trasteros</title>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">   <!-- icono de la pestaña -->


    <!-- Modo claro/oscuro (el que el usuario eligió dentro de la web, o el del sistema) -->
    <script src="assets/js/tema.js"></script>

    <!-- Estilos: base.css (comunes a toda la web) y login.css (solo esta pantalla) -->
    <link rel="stylesheet" href="assets/css/base.css">
    <link rel="stylesheet" href="assets/css/login.css">
</head>



<!-- =========================================================
    CUERPO (lo que se ve)
    ========================================================= -->
<body>

<!-- Contenedor general: dos columnas en PC, una en móvil -->
<div class="login">


    <!-- ===== BLOQUE 1: COLUMNA IZQUIERDA (marca + formulario + ayuda) ===== -->
    <div class="login-panel">

        <!-- Foto del producto muy difuminada detrás del formulario (se pinta con CSS) -->
        <div class="login-fondo"></div>


        <!-- 1.1 Marca: icono + nombre de la app + nombre del cliente -->
        <div class="marca">
            <div class="marca-icono">
                <!-- Icono candado (Tabler Icons, trazo fino) -->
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


        <!-- 1.2 Tarjeta con el formulario de acceso -->
        <form class="login-form" method="post" action="index.php">

            <!-- Token CSRF oculto (ver includes/csrf.php) -->
            <?php csrf_campo(); ?>

            <!-- Título y subtítulo -->
            <div class="login-cabecera">
                <h1>Accede a tu trastero</h1>
                <p>Entra con el usuario que te ha dado la instalación.</p>
            </div>

            <!-- Mensaje que viene de otra página (ej: "Contraseña cambiada" desde recuperar.php).
                 mensaje_sacar() lo devuelve UNA vez y lo borra. -->
            <?php $mensaje = mensaje_sacar(); ?>
            <?php if ($mensaje !== null): ?>
                <p class="flash flash-<?= $mensaje['tipo'] ?>" role="status"><?= htmlspecialchars($mensaje['texto']) ?></p>
            <?php endif; ?>

            <!-- Mensaje de error: solo se pinta si $error tiene texto -->
            <?php if ($error !== ''): ?>
                <p class="login-error"><?= htmlspecialchars($error) ?></p>
            <?php endif; ?>

            <!-- Campo email (si el login falla, se vuelve a rellenar con lo escrito) -->
            <div class="campo">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" placeholder="tu@email.com" autocomplete="username" required
                    value="<?= htmlspecialchars($email) ?>">
            </div>

            <!-- Campo contraseña + enlace "¿La has olvidado?" en la misma línea que la etiqueta -->
            <div class="campo">
                <div class="campo-fila">
                    <label for="password">Contraseña</label>
                    <a href="recuperar.php" class="enlace-olvido">¿La has olvidado?</a>
                </div>
                <input id="password" name="password" type="password" placeholder="••••••••" autocomplete="current-password" required>
            </div>

            <!-- Mantener sesión iniciada: 30 días en vez de hasta cerrar el navegador
                 (ver includes/sesion.php). Si el login falla, se queda como estaba. -->
            <div class="campo-check">
                <input id="recordar" name="recordar" type="checkbox"<?= isset($_POST['recordar']) ? ' checked' : '' ?>>
                <label for="recordar">Mantener la sesión iniciada</label>
            </div>

            <!-- Botón de entrar: envía el formulario (POST) a esta misma página -->
            <button type="submit" class="btn btn-primario">Entrar</button>

        </form>


        <!-- 1.3 Ayuda al pie -->
        <!-- Solo si la empresa tiene teléfono o email (si no, no hay a quién contactar) -->
        <?php if ($enlace_soporte !== ''): ?>
            <p class="login-ayuda">¿Problemas para entrar? <a href="<?= htmlspecialchars($enlace_soporte) ?>">Contacta con soporte</a></p>
        <?php endif; ?>

        <!-- Aviso legal, privacidad y cookies (legal.php): la ley pide que se puedan
             consultar ANTES de dar ningún dato, por eso están ya en esta pantalla -->
        <nav class="enlaces-legales" aria-label="Información legal">
            <a href="legal.php#aviso-legal">Aviso legal</a>
            <a href="legal.php#privacidad">Privacidad</a>
            <a href="legal.php#cookies">Cookies</a>
        </nav>

    </div>


    <!-- ===== BLOQUE 2: COLUMNA DERECHA (foto del producto) — solo en PC ===== -->
    <div class="login-foto">

        <!-- 2.1 Foto del producto (de momento la imagen de prueba .svg) -->
        <img src="assets/img/producto.svg" alt="Cuadro eléctrico con el PLC y la cerradura del trastero">

        <!-- 2.2 Eslogan sobre la foto -->
        <div class="login-eslogan">
            <span class="eslogan-titulo">Abre tu trastero desde el móvil. Sin llaves.</span>
            <span class="eslogan-texto">Acceso 24 h, historial de aperturas y avisos al momento.</span>
        </div>

    </div>


</div>

</body>
</html>

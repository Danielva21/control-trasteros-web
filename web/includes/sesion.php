<?php
/* #########################################################
   includes/sesion.php — ARRANCAR LA SESIÓN DE FORMA SEGURA

   Sustituye al "session_start()" suelto. TODAS las páginas
   (y la api/) pasan por aquí. Hace dos cosas:

   1. Configura la COOKIE de sesión (la que guarda el navegador
      para que el servidor sepa quién eres):
        httponly = true  → el JavaScript de la página NO puede leer
                           la cookie. Si alguien consiguiera colar un
                           script, no podría robar la sesión.
        samesite = 'Lax' → el navegador no manda la cookie en
                           peticiones que vienen de OTRAS webs (ayuda
                           contra ataques CSRF).
        secure   = true  → la cookie solo viaja por HTTPS. En local
                           vamos por http, así que solo se activa si
                           la página se está viendo por HTTPS (en el
                           servidor real, con el túnel).

   2. CADUCIDAD por inactividad:
        · Normal: si pasan 2 HORAS sin usar la web, hay que volver
          a entrar (y al cerrar el navegador, también).
        · "Mantener la sesión iniciada" (casilla del login):
          30 DÍAS, aunque se cierre el navegador.
      El login (index.php) apunta en la sesión si se marcó la casilla.

   CÓMO SE USA:  require_once __DIR__ . '/sesion.php';
   ######################################################### */


// Tiempos de la sesión (cambiarlos aquí si hace falta)
const SESION_MINUTOS_NORMAL = 120;   // sin marcar la casilla: 2 horas sin usar la web
const SESION_DIAS_RECORDAR  = 30;    // marcando "Mantener la sesión iniciada"


// --- 0. CABECERAS DE SEGURIDAD (se mandan en TODAS las páginas) ---
// Son instrucciones para el NAVEGADOR: le dicen qué puede y qué no
// puede hacer con nuestra página. Explicación completa en SEGURIDAD.md.
if (!headers_sent()) {

    // No decir qué versión de PHP usamos (un atacante la usaría para buscar fallos conocidos)
    header_remove('X-Powered-By');

    // CSP = lista de lo que la página puede cargar. Todo lo que no esté aquí,
    // el navegador lo BLOQUEA. Así, aunque alguien colara un <script> en la
    // página (XSS), no se ejecutaría: solo valen nuestros propios .js.
    //   'self' = nuestro propio dominio.
    //   La fuente está en assets/fonts/: no se carga NADA de otros dominios.
    //   frame-ancestors 'none' = nadie puede meter nuestra web en un iframe.
    //   (Para Grafana habrá que añadir  frame-src https://grafana...  aquí.)
    header("Content-Security-Policy: "
        . "default-src 'self'; "
        . "script-src 'self'; "
        . "style-src 'self'; "
        . "font-src 'self'; "
        . "img-src 'self'; "
        . "connect-src 'self'; "
        . "form-action 'self'; "
        . "frame-ancestors 'none'; "
        . "base-uri 'self'; "
        . "object-src 'none'");

    // Lo mismo que frame-ancestors, para navegadores antiguos que no entienden CSP
    header('X-Frame-Options: DENY');

    // El navegador debe creerse el tipo de archivo que le decimos y no "adivinarlo"
    // (si no, un .txt con código podría acabar ejecutándose como script)
    header('X-Content-Type-Options: nosniff');

    // Al pinchar un enlace a otra web, no le decimos de qué página venimos
    header('Referrer-Policy: same-origin');

    // La web no usa cámara, micrófono ni ubicación: se prohíben
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

    // No guardar las páginas en caché: en un ordenador compartido, tras cerrar
    // sesión, el botón "Atrás" no debe enseñar las puertas o el panel del anterior
    header('Cache-Control: no-store');
}


// session_status() dice si la sesión ya está arrancada; así no se arranca dos veces
if (session_status() === PHP_SESSION_NONE) {

    $es_https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    // Los datos de cada sesión se guardan en el SERVIDOR. PHP borra los que
    // llevan más de "gc_maxlifetime" segundos sin usarse (por defecto, 24 min:
    // con eso "recordar 30 días" no funcionaría). Lo subimos a 30 días;
    // quién caduca ANTES lo decidimos nosotros en el punto 2.
    ini_set('session.gc_maxlifetime', (string) (SESION_DIAS_RECORDAR * 24 * 60 * 60));

    session_set_cookie_params([
        'lifetime' => 0,          // 0 = la cookie se borra al cerrar el navegador (el login la alarga si se marca "recordar")
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $es_https,
    ]);

    session_start();


    // --- 2. CADUCIDAD POR INACTIVIDAD (solo si hay alguien dentro) ---
    if (isset($_SESSION['usuario_id'])) {

        // ¿Cuánto puede estar sin usar la web? (en segundos)
        if (!empty($_SESSION['recordar'])) {
            $limite = SESION_DIAS_RECORDAR * 24 * 60 * 60;
        } else {
            $limite = SESION_MINUTOS_NORMAL * 60;
        }

        // time() = ahora, en segundos. "ultima_actividad" la pone el login y se
        // actualiza en cada página que visita.
        $ultima = $_SESSION['ultima_actividad'] ?? time();

        if (time() - $ultima > $limite) {
            // Caducada → se vacía la sesión. Las páginas protegidas
            // (solo_usuario.php, solo_admin.php) verán que no hay nadie y
            // mandarán al login. ID nuevo para no reutilizar el viejo.
            $_SESSION = [];
            session_regenerate_id(true);
        } else {
            $_SESSION['ultima_actividad'] = time();
        }
    }
}


/* =========================================================
   sesion_cerrar(): CERRAR LA SESIÓN DEL TODO
   La usan logout.php (el botón "Cerrar sesión") y solo_usuario.php
   (cuando el admin ha suspendido al usuario y hay que echarlo).
   ========================================================= */
function sesion_cerrar()
{
    // 1. Vaciar todos los datos guardados (usuario_id, nombre, rol, csrf...)
    $_SESSION = [];

    // 2. Borrar la cookie de sesión del navegador.
    //    Se "borra" enviándola otra vez con fecha ya pasada (hace una hora),
    //    con los mismos parámetros con los que se creó.
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);

    // 3. Destruir la sesión en el servidor
    session_destroy();
}

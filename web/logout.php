<?php
/* #########################################################
   logout.php — CERRAR SESIÓN
   No tiene HTML: cierra la sesión y manda al login.

   Solo acepta POST con token CSRF (el botón "Cerrar sesión"
   de los menús es un pequeño formulario). Si fuera un enlace
   normal (GET), cualquier otra web podría cerrarte la sesión
   con solo poner <img src="https://.../logout.php">.
   Explicado en SEGURIDAD.md (apartado 8 y paso 3).
   ######################################################### */

require_once __DIR__ . '/includes/sesion.php';   // arranca la sesión (y trae sesion_cerrar)
require_once __DIR__ . '/includes/csrf.php';


// Si ya no hay nadie dentro (p. ej. la sesión caducó con la página abierta),
// no hay nada que cerrar: directamente al login, sin error de token.
if (!isset($_SESSION['usuario_id'])) {
    header('Location: index.php');
    exit;
}


// Solo se cierra con POST y token válido.
// Un GET (enlace, <img>, escribir la URL) NO cierra nada: el login ve que
// sigue habiendo sesión y lo devuelve a su panel.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_comprobar();   // token incorrecto → 400 y se para aquí
    sesion_cerrar();
}

header('Location: index.php');
exit;

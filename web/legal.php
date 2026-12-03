<?php
/* #########################################################
   legal.php — AVISO LEGAL, PRIVACIDAD Y COOKIES

   Página PÚBLICA (no hace falta haber entrado): la ley exige
   que esta información se pueda consultar siempre, antes de
   dar ningún dato. Tiene tres apartados con ancla (#):
     legal.php#aviso-legal   → LSSI (Ley 34/2002), art. 10
     legal.php#privacidad    → RGPD (UE 2016/679) y LOPDGDD (LO 3/2018)
     legal.php#cookies       → LSSI, art. 22.2

   Los datos del titular (razón social, CIF, domicilio…) salen
   de la tabla "empresa": no van escritos aquí.

   ⚠️ IMPORTANTE: estos textos son una PLANTILLA razonable para
   esta web, no asesoramiento legal. Antes de entregarla a una
   empresa, que los revise su asesor/gestoría (ver README).
   ######################################################### */

require_once __DIR__ . '/includes/sesion.php';     // cabeceras de seguridad (aunque no haga falta login)
require      __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/funciones.php';

$empresa = empresa_datos($pdo);

// Fecha de la última revisión de estos textos (cambiarla si se modifican)
const LEGAL_ACTUALIZADO = '3 de diciembre de 2026';

// Plazo de conservación del historial de accesos (decidido: 1 año).
// ⚠️ Lo que BORRA de verdad es el evento "purga_diaria" de la BD
// (database/trasteros_schema.sql, apartado 9). Si se cambia aquí, cambiarlo allí.
const LEGAL_MESES_HISTORIAL = 12;

// "Volver": a su zona si ha entrado; si no, al login
if (isset($_SESSION['usuario_id'])) {
    $volver = ($_SESSION['rol'] === 'admin') ? 'admin/' : 'usuario/';
} else {
    $volver = 'index.php';
}


/* =========================================================
   legal_dato($texto): pinta un dato de la empresa escapado.
   Si todavía no se ha rellenado en la BD, lo dice en vez de
   dejar un hueco (así se ve enseguida qué falta).
   ========================================================= */
function legal_dato($texto)
{
    if ($texto === '') {
        return '<span class="legal-falta">(pendiente de completar)</span>';
    }
    return htmlspecialchars($texto);
}

// El titular: razón social si está; si no, el nombre comercial
$titular = $empresa['razon_social'] !== '' ? $empresa['razon_social'] : $empresa['nombre'];

?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aviso legal y privacidad · Control de Trasteros</title>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">   <!-- icono de la pestaña -->


    <script src="assets/js/tema.js"></script>
    <link rel="stylesheet" href="assets/css/base.css">
    <link rel="stylesheet" href="assets/css/legal.css">
</head>

<body>

<main class="legal">

    <a href="<?= htmlspecialchars($volver) ?>" class="legal-volver">← Volver</a>

    <h1>Aviso legal y privacidad</h1>
    <p class="legal-fecha">Última actualización: <?= LEGAL_ACTUALIZADO ?></p>

    <!-- Índice: saltos a cada apartado de esta misma página -->
    <nav class="legal-indice" aria-label="Apartados">
        <a href="#aviso-legal">Aviso legal</a>
        <a href="#privacidad">Política de privacidad</a>
        <a href="#cookies">Política de cookies</a>
    </nav>


    <!-- =====================================================
         1. AVISO LEGAL (LSSI art. 10: quién está detrás de la web)
         ===================================================== -->
    <section id="aviso-legal" class="legal-seccion">
        <h2>1. Aviso legal</h2>

        <h3>Titular de la web</h3>
        <dl class="legal-datos">
            <dt>Titular</dt>         <dd><?= legal_dato($titular) ?></dd>
            <dt>CIF / NIF</dt>       <dd><?= legal_dato($empresa['cif']) ?></dd>
            <dt>Domicilio</dt>       <dd><?= legal_dato($empresa['domicilio']) ?></dd>
            <dt>Email</dt>           <dd><?= legal_dato($empresa['email']) ?></dd>
            <dt>Teléfono</dt>        <dd><?= legal_dato($empresa['telefono']) ?></dd>
            <?php if ($empresa['registro'] !== ''): ?>
                <dt>Registro</dt>    <dd><?= htmlspecialchars($empresa['registro']) ?></dd>
            <?php endif; ?>
        </dl>

        <h3>Para qué sirve esta web</h3>
        <p>Esta web permite a los clientes de <?= legal_dato($titular) ?> abrir las puertas de sus trasteros
           y consultar su historial de accesos, y al personal de la empresa gestionar usuarios y permisos.
           Solo pueden usarla las personas a las que la empresa ha dado un usuario.</p>

        <h3>Condiciones de uso</h3>
        <ul>
            <li>Tu usuario y tu contraseña son personales: no los compartas con nadie. Eres responsable de lo que se haga con tu cuenta.</li>
            <li>Solo puedes abrir los trasteros para los que tienes permiso. Cada apertura, y cada intento, queda registrado.</li>
            <li>Está prohibido intentar acceder a cuentas o trasteros ajenos, o dañar o sobrecargar el sistema.</li>
            <li>La empresa puede suspender el acceso de quien incumpla estas condiciones.</li>
        </ul>

        <h3>Responsabilidad</h3>
        <p>La empresa pone los medios razonables para que la web funcione y sea segura, pero no puede garantizar
           que esté siempre disponible (cortes de luz, de internet o mantenimiento). Si no puedes abrir tu trastero,
           contacta con la empresa con los datos de arriba.</p>

        <h3>Propiedad intelectual</h3>
        <p>Los textos, el diseño y el código de esta web pertenecen a su titular o a quien le ha cedido su uso.
           No se pueden copiar ni reutilizar sin permiso.</p>

        <h3>Ley aplicable</h3>
        <p>Esta web se rige por la ley española.</p>
    </section>


    <!-- =====================================================
         2. POLÍTICA DE PRIVACIDAD (RGPD art. 13: qué datos, para qué,
            cuánto tiempo y qué derechos tienes)
         ===================================================== -->
    <section id="privacidad" class="legal-seccion">
        <h2>2. Política de privacidad</h2>

        <h3>Responsable del tratamiento</h3>
        <p><?= legal_dato($titular) ?> (datos completos en el <a href="#aviso-legal">aviso legal</a>).
           Para cualquier cuestión sobre tus datos: <?= legal_dato($empresa['email']) ?>.</p>

        <h3>Qué datos tratamos y para qué</h3>
        <!-- Tabla: cada fila = un tipo de dato, su finalidad, la base legal (RGPD art. 6)
             y cuánto se guarda. Debe coincidir con lo que guarda de verdad la BD. -->
        <div class="legal-tabla-caja">
            <table class="legal-tabla">
                <thead>
                    <tr><th>Datos</th><th>Para qué</th><th>Base legal</th><th>Cuánto tiempo</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Nombre, email y contraseña (guardada cifrada, nadie puede leerla)</td>
                        <td>Crear tu cuenta y que puedas entrar</td>
                        <td>Contrato de alquiler del trastero (art. 6.1.b)</td>
                        <td>Mientras tengas cuenta; después, lo que exija la ley</td>
                    </tr>
                    <tr>
                        <td>Trasteros a los que tienes acceso y hasta cuándo</td>
                        <td>Saber qué puertas puedes abrir</td>
                        <td>Contrato (art. 6.1.b)</td>
                        <td>Mientras tengas cuenta</td>
                    </tr>
                    <tr>
                        <td>Historial de accesos: fecha y hora, trastero, resultado y dirección IP</td>
                        <td>Seguridad de las instalaciones y resolver incidencias (por ejemplo, saber quién abrió una puerta)</td>
                        <td>Interés legítimo de la empresa en proteger los trasteros (art. 6.1.f)</td>
                        <td><?= LEGAL_MESES_HISTORIAL ?> meses</td>
                    </tr>
                    <tr>
                        <td>Intentos fallidos de entrar y peticiones para recuperar la contraseña (email escrito y dirección IP)</td>
                        <td>Bloquear temporalmente a quien intenta adivinar contraseñas o abusar del envío de códigos</td>
                        <td>Interés legítimo (seguridad, art. 6.1.f)</td>
                        <td>El bloqueo dura 15 minutos; el registro se borra al día siguiente</td>
                    </tr>
                    <tr>
                        <td>Código para recuperar la contraseña (guardado cifrado)</td>
                        <td>Comprobar que el correo es tuyo</td>
                        <td>Contrato (art. 6.1.b)</td>
                        <td>15 minutos o hasta que se usa</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p>No usamos tus datos para publicidad, no hacemos perfiles y no se toman decisiones automáticas sobre ti.</p>

        <h3>Quién más puede ver tus datos</h3>
        <p>No se ceden a nadie, salvo obligación legal (por ejemplo, a la policía o a un juzgado si lo piden).
           Para que la web funcione intervienen algunos proveedores, que solo tratan los datos por encargo de la
           empresa y con un contrato que lo regula: el proveedor de correo (para enviarte avisos y códigos) y,
           en su caso, el proveedor de la conexión a internet de la web. El servidor está en las propias instalaciones.</p>

        <h3>Tus derechos</h3>
        <p>Puedes pedir en cualquier momento, escribiendo a <?= legal_dato($empresa['email']) ?>:</p>
        <ul>
            <li><strong>Acceso:</strong> saber qué datos tuyos tenemos.</li>
            <li><strong>Rectificación:</strong> corregir los que estén mal.</li>
            <li><strong>Supresión</strong> («derecho al olvido»): que borremos tus datos. Los que haya que guardar por ley
                se bloquean; el historial de accesos se conserva <strong>sin nada que te identifique</strong>.</li>
            <li><strong>Oposición</strong> y <strong>limitación</strong> del tratamiento.</li>
            <li><strong>Portabilidad:</strong> recibir tus datos en un formato que se pueda leer con un ordenador.</li>
        </ul>
        <p>Te responderemos en un plazo máximo de un mes. Si crees que no hemos atendido bien tu petición, puedes
           reclamar ante la Agencia Española de Protección de Datos
           (<a href="https://www.aepd.es" rel="noopener">www.aepd.es</a>).</p>

        <h3>Seguridad</h3>
        <p>Las contraseñas se guardan cifradas, la conexión va cifrada (HTTPS), las sesiones caducan y los intentos
           de entrar a la fuerza se bloquean. Solo el personal autorizado de la empresa accede al panel de gestión.</p>
    </section>


    <!-- =====================================================
         3. COOKIES (LSSI art. 22.2: las técnicas no necesitan
            consentimiento, pero hay que informar de ellas)
         ===================================================== -->
    <section id="cookies" class="legal-seccion">
        <h2>3. Política de cookies</h2>

        <p>Esta web <strong>solo usa lo imprescindible para funcionar</strong>. No hay cookies de publicidad,
           de análisis ni de terceros, y por eso no te pedimos que las aceptes.</p>

        <div class="legal-tabla-caja">
            <table class="legal-tabla">
                <thead>
                    <tr><th>Nombre</th><th>Tipo</th><th>Para qué</th><th>Duración</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code><?= htmlspecialchars(session_name()) ?></code></td>
                        <td>Cookie técnica, propia</td>
                        <td>Mantener tu sesión abierta mientras usas la web</td>
                        <td>Hasta cerrar el navegador, o 30 días si marcas «Mantener la sesión iniciada»</td>
                    </tr>
                    <tr>
                        <td><code>tema</code></td>
                        <td>Almacenamiento local del navegador, propio</td>
                        <td>Recordar si prefieres el modo claro u oscuro</td>
                        <td>Hasta que lo borres desde el navegador</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p>Puedes borrarlas cuando quieras desde la configuración de tu navegador. Si bloqueas la cookie de sesión,
           no podrás entrar en la web.</p>
    </section>

</main>

</body>
</html>

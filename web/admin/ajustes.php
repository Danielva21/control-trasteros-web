<?php
/* #########################################################
   admin/ajustes.php — PANEL DE ADMINISTRACIÓN: AJUSTES

   1. Mi cuenta: datos del admin + cambiar contraseña.
   2. Instalación: versiones y totales (solo para mirar).
   3. Datos de la empresa: teléfono, email, horario y normas
      (tabla "empresa"). El NOMBRE se ve pero no se edita aquí.
   ######################################################### */



/* =========================================================
   0. SEGURIDAD, CONEXIÓN Y FUNCIONES
   ========================================================= */

require_once __DIR__ . '/../includes/solo_admin.php';
require      __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/funciones.php';
require_once __DIR__ . '/../includes/csrf.php';

const PAGINA_ACTUAL = 'ajustes.php';   // a dónde volver tras la acción



/* #########################################################
   1. ACCIÓN: CAMBIAR CONTRASEÑA
   Toda la lógica está en cambiar_password() (includes/funciones.php),
   que comparten esta página y la de Mi perfil del cliente.
   ######################################################### */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_comprobar();

    if (($_POST['accion'] ?? '') === 'cambiar_password') {

        $error = cambiar_password(
            $pdo,
            $_SESSION['usuario_id'],
            $_POST['actual']   ?? '',
            $_POST['nueva']    ?? '',
            $_POST['repetida'] ?? ''
        );

        // Si no hay error ('' vacío), todo bien
        if ($error === '') {
            mensaje_guardar('ok', 'Contraseña cambiada.');
        } else {
            mensaje_guardar('error', $error);
        }
    }


    /* ---------------------------------------------------------
       ACCIÓN: GUARDAR LOS DATOS DE LA EMPRESA
       Contacto (teléfono, email, horario) y normas.
       El NOMBRE no se toca aquí a propósito: solo se cambia en la BD.
       Todos pueden ir vacíos (= "Sin indicar" para el cliente).
       --------------------------------------------------------- */

    if (($_POST['accion'] ?? '') === 'empresa') {

        $telefono = trim($_POST['telefono'] ?? '');
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $horario  = trim($_POST['horario'] ?? '');
        $normas   = trim($_POST['normas'] ?? '');

        // Validar: los máximos son los de las columnas de la tabla "empresa".
        // El email solo se comprueba si se ha escrito algo.
        if (mb_strlen($telefono) > 30) {
            mensaje_guardar('error', 'El teléfono es demasiado largo (máximo 30 caracteres).');
        } elseif ($telefono !== '' && !preg_match('/^[0-9 +()-]+$/', $telefono)) {
            // Solo números, espacios, +, guiones y paréntesis: "+34 600 00 00 00"
            mensaje_guardar('error', 'El teléfono solo puede llevar números, espacios, +, - y paréntesis.');
        } elseif (mb_strlen($email) > 150 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            mensaje_guardar('error', 'El email no es válido.');
        } elseif (mb_strlen($horario) > 150) {
            mensaje_guardar('error', 'El horario es demasiado largo (máximo 150 caracteres).');
        } elseif (mb_strlen($normas) > 5000) {
            mensaje_guardar('error', 'Las normas son demasiado largas (máximo 5000 caracteres).');
        } else {
            // Todo correcto → guardar (sentencia preparada, como siempre)
            $pdo->prepare(
                'UPDATE empresa
                    SET telefono = ?, email = ?, horario = ?, normas = ?
                  WHERE id = 1'
            )->execute([$telefono, $email, $horario, $normas]);

            mensaje_guardar('ok', 'Datos de la empresa guardados.');
        }
    }

    volver_a(PAGINA_ACTUAL);
}



/* =========================================================
   2. LA CUENTA DEL ADMIN QUE ESTÁ DENTRO
   Lleva "?" porque usa el id de la sesión.
   ========================================================= */

$consulta = $pdo->prepare(
    'SELECT nombre, email, creado_en, ultimo_acceso
       FROM usuarios
      WHERE id = ?'
);
$consulta->execute([$_SESSION['usuario_id']]);
$cuenta = $consulta->fetch();


// Ficha de la empresa (tabla "empresa"), para enseñarla y rellenar el formulario
$empresa = empresa_datos($pdo);

// Normas en líneas, para enseñarlas como lista (igual que en la página del cliente)
$normas = array_filter(array_map('trim', explode("\n", $empresa['normas'])));



/* =========================================================
   3. DATOS DE LA INSTALACIÓN
   VERSION()  = versión de MariaDB.
   PHP_VERSION = constante de PHP con su versión.
   ========================================================= */

$instalacion = [
    'Base de datos'      => BD_NOMBRE,                                     // constante de config.php
    'Versión de MariaDB' => $pdo->query('SELECT VERSION()')->fetchColumn(),
    'Versión de PHP'     => PHP_VERSION,
    'Trasteros'          => $pdo->query('SELECT COUNT(*) FROM puertas')->fetchColumn(),
    'Usuarios'           => $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn(),
];



/* =========================================================
   4. CABECERA COMÚN DEL PANEL
   ========================================================= */

$titulo        = 'Ajustes';
$pagina_activa = 'ajustes';

require __DIR__ . '/../includes/admin_cabecera.php';

?>



<!-- #########################################################
     CONTENIDO DE LA PÁGINA
     ######################################################### -->


            <div class="admin-fila">

                <!-- --- 1. Mi cuenta --- -->
                <section class="panel">
                    <div class="panel-cabecera">
                        <h2>Mi cuenta</h2>
                        <button type="button" class="btn-tabla" data-dialogo="dlg-password">Cambiar contraseña</button>
                    </div>

                    <!-- <dl> = lista de "término → definición" (perfecta para "Nombre: Dani") -->
                    <dl class="datos">
                        <dt>Nombre</dt>          <dd><?= htmlspecialchars($cuenta['nombre']) ?></dd>
                        <dt>Email</dt>           <dd><?= htmlspecialchars($cuenta['email']) ?></dd>
                        <dt>Rol</dt>             <dd><span class="pill pill-admin">Admin</span></dd>
                        <dt>Cuenta creada</dt>   <dd><?= fecha_es($cuenta['creado_en'], false) ?></dd>
                        <dt>Último acceso</dt>   <dd><?= fecha_es($cuenta['ultimo_acceso']) ?></dd>
                    </dl>
                </section>


                <!-- --- 2. Instalación --- -->
                <section class="panel">
                    <div class="panel-cabecera">
                        <h2>Instalación</h2>
                    </div>

                    <dl class="datos">
                        <!-- foreach con "clave => valor": la clave es el texto ("Versión de PHP"), el valor el dato -->
                        <?php foreach ($instalacion as $nombre => $valor): ?>
                            <dt><?= htmlspecialchars($nombre) ?></dt>
                            <dd><?= htmlspecialchars((string) $valor) ?></dd>
                        <?php endforeach; ?>
                    </dl>
                </section>

            </div>


            <!-- --- 3. Empresa: lo que ven los clientes en Soporte y en Normas --- -->
            <section class="panel">
                <div class="panel-cabecera">
                    <h2>Datos de la empresa</h2>
                    <button type="button" class="btn-tabla" data-dialogo="dlg-empresa">Editar</button>
                </div>

                <dl class="datos">
                    <!-- El nombre se enseña pero NO se edita desde la web -->
                    <dt>Nombre</dt>
                    <dd><?= $empresa['nombre'] !== '' ? htmlspecialchars($empresa['nombre']) : '<span class="texto-sec">Sin indicar</span>' ?></dd>

                    <dt>Teléfono</dt>
                    <dd><?= $empresa['telefono'] !== '' ? htmlspecialchars($empresa['telefono']) : '<span class="texto-sec">Sin indicar</span>' ?></dd>

                    <dt>Email</dt>
                    <dd><?= $empresa['email'] !== '' ? htmlspecialchars($empresa['email']) : '<span class="texto-sec">Sin indicar</span>' ?></dd>

                    <dt>Horario de atención</dt>
                    <dd><?= $empresa['horario'] !== '' ? htmlspecialchars($empresa['horario']) : '<span class="texto-sec">Sin indicar</span>' ?></dd>

                    <dt>Normas</dt>
                    <dd>
                        <?php if (count($normas) > 0): ?>
                            <!-- Una norma por línea. implode('<br>') las une con saltos de línea;
                                 cada una pasa antes por htmlspecialchars (array_map). -->
                            <?= implode('<br>', array_map('htmlspecialchars', $normas)) ?>
                        <?php else: ?>
                            <span class="texto-sec">Sin normas</span>
                        <?php endif; ?>
                    </dd>
                </dl>
            </section>


            <!-- --- Ventana: editar datos de la empresa ---
                 Los value="" llevan lo que hay ahora en la BD, para editar sobre ello. -->
            <dialog id="dlg-empresa" class="ventana">
                <form method="post" class="formulario">
                    <?php csrf_campo(); ?>
                    <input type="hidden" name="accion" value="empresa">

                    <h2>Datos de la empresa</h2>
                    <p class="ayuda">Es lo que ven los clientes en <strong>Soporte</strong> y en <strong>Horarios y normas</strong>, y el enlace "Contacta con soporte" del login.</p>

                    <div class="campo">
                        <label for="emp-telefono">Teléfono</label>
                        <input id="emp-telefono" name="telefono" type="tel" maxlength="30" placeholder="600 000 000"
                               value="<?= htmlspecialchars($empresa['telefono']) ?>">
                    </div>

                    <div class="campo">
                        <label for="emp-email">Email de contacto</label>
                        <input id="emp-email" name="email" type="email" maxlength="150" placeholder="soporte@empresa.com"
                               value="<?= htmlspecialchars($empresa['email']) ?>">
                    </div>

                    <div class="campo">
                        <label for="emp-horario">Horario de atención</label>
                        <input id="emp-horario" name="horario" type="text" maxlength="150" placeholder="Lunes a viernes de 9:00 a 14:00"
                               value="<?= htmlspecialchars($empresa['horario']) ?>">
                    </div>

                    <div class="campo">
                        <label for="emp-normas">Normas de la instalación</label>
                        <!-- En un <textarea> el valor va ENTRE las etiquetas, no en value="" -->
                        <textarea id="emp-normas" name="normas" maxlength="5000"><?= htmlspecialchars($empresa['normas']) ?></textarea>
                        <span class="ayuda">Una norma por línea (pulsa Intro para pasar a la siguiente).</span>
                    </div>

                    <p class="ayuda">El nombre de la empresa no se cambia desde aquí. Los campos vacíos salen como "Sin indicar".</p>

                    <div class="formulario-botones">
                        <button type="button" class="btn btn-secundario btn-pequeno" data-cerrar>Cancelar</button>
                        <button type="submit" class="btn btn-primario btn-pequeno">Guardar cambios</button>
                    </div>
                </form>
            </dialog>


            <!-- --- Ventana: cambiar contraseña --- -->
            <dialog id="dlg-password" class="ventana">
                <form method="post" class="formulario">
                    <?php csrf_campo(); ?>
                    <input type="hidden" name="accion" value="cambiar_password">

                    <h2>Cambiar contraseña</h2>

                    <div class="campo">
                        <label for="pass-actual">Contraseña actual</label>
                        <input id="pass-actual" name="actual" type="password" autocomplete="current-password" required>
                    </div>

                    <div class="campo">
                        <label for="pass-nueva">Nueva contraseña</label>
                        <input id="pass-nueva" name="nueva" type="password" minlength="<?= PASSWORD_MINIMO ?>" autocomplete="new-password" required>
                        <span class="ayuda">Mínimo <?= PASSWORD_MINIMO ?> caracteres.</span>
                    </div>

                    <div class="campo">
                        <label for="pass-repetida">Repite la nueva contraseña</label>
                        <input id="pass-repetida" name="repetida" type="password" minlength="<?= PASSWORD_MINIMO ?>" autocomplete="new-password" required>
                    </div>

                    <div class="formulario-botones">
                        <button type="button" class="btn btn-secundario btn-pequeno" data-cerrar>Cancelar</button>
                        <button type="submit" class="btn btn-primario btn-pequeno">Cambiar contraseña</button>
                    </div>
                </form>
            </dialog>

<?php require __DIR__ . '/../includes/admin_pie.php'; ?>

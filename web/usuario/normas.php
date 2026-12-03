<?php
/* #########################################################
   usuario/normas.php — HORARIOS Y NORMAS

   El horario y el uso del acceso son iguales en todas las
   instalaciones (van aquí). Las NORMAS de cada instalación
   salen de la tabla "empresa" (las edita el admin en Ajustes).
   ######################################################### */



// 0. Protección + conexión + datos del usuario
require_once __DIR__ . '/../includes/solo_usuario.php';
require_once __DIR__ . '/../includes/funciones.php';


// 1. Normas de la empresa: el admin escribe una norma por línea.
//    explode("\n") parte el texto en líneas; trim() quita espacios
//    (y el "\r" de Windows); array_filter() quita las líneas vacías.
$empresa = empresa_datos($pdo);
$normas  = array_filter(array_map('trim', explode("\n", $empresa['normas'])));



// 2. Cabecera común
$titulo        = 'Horarios y normas';
$pagina_activa = 'normas';
require __DIR__ . '/../includes/usuario_cabecera.php';

?>

    <h1 class="pagina-titulo">Horarios y normas</h1>

    <section class="bloque">
        <h2>Horario</h2>
        <p>Puedes acceder a tu trastero <strong>las 24 horas, todos los días del año</strong>.</p>
    </section>

    <section class="bloque">
        <h2>Uso del acceso</h2>
        <ul class="filas">
            <li><span>El acceso es <strong>personal</strong>: no compartas tu usuario ni tu contraseña.</span></li>
            <li><span>Cada apertura queda registrada en tu historial de accesos.</span></li>
            <li><span>Si la puerta no se abre o ves "Sin conexión", contacta con soporte.</span></li>
        </ul>
    </section>

    <section class="bloque">
        <h2>Normas de la instalación</h2>
        <?php if (count($normas) > 0): ?>
            <ul class="filas">
                <?php foreach ($normas as $norma): ?>
                    <li><span><?= htmlspecialchars($norma) ?></span></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="texto-sec">La empresa todavía no ha publicado normas.</p>
        <?php endif; ?>
    </section>

<?php require __DIR__ . '/../includes/usuario_pie.php'; ?>

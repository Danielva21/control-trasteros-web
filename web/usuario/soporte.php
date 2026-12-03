<?php
/* #########################################################
   usuario/soporte.php — SOPORTE / CONTACTO

   Datos de contacto de la empresa. Salen de la tabla "empresa"
   (los edita el admin en Ajustes), no van escritos aquí.
   Si alguno está vacío, sale "Sin indicar".
   ######################################################### */



// 0. Protección + conexión + datos del usuario
require_once __DIR__ . '/../includes/solo_usuario.php';
require_once __DIR__ . '/../includes/funciones.php';



// 1. Ficha de la empresa (teléfono, email, horario…)
$empresa = empresa_datos($pdo);



// 2. Cabecera común
$titulo        = 'Soporte';
$pagina_activa = 'soporte';
require __DIR__ . '/../includes/usuario_cabecera.php';

?>

    <h1 class="pagina-titulo">Soporte / Contacto</h1>

    <section class="bloque">
        <h2>Contacta con nosotros</h2>
        <ul class="filas">
            <li>
                <span class="fila-sec">Teléfono</span>
                <?php if ($empresa['telefono'] !== ''): ?>
                    <!-- tel: = en el móvil, tocarlo llama -->
                    <a class="fila-principal" href="<?= htmlspecialchars(enlace_telefono($empresa['telefono'])) ?>"><?= htmlspecialchars($empresa['telefono']) ?></a>
                <?php else: ?>
                    <span class="texto-sec">Sin indicar</span>
                <?php endif; ?>
            </li>
            <li>
                <span class="fila-sec">Email</span>
                <?php if ($empresa['email'] !== ''): ?>
                    <!-- mailto: = abre la app de correo con la dirección puesta (en el móvil
                         funciona; en un PC sin programa de correo configurado no hace nada).
                         Por eso al lado va el botón Copiar (inicio.js, data-copiar). -->
                    <span class="fila-acciones">
                        <a class="fila-principal" href="mailto:<?= htmlspecialchars($empresa['email']) ?>"><?= htmlspecialchars($empresa['email']) ?></a>
                        <button type="button" class="btn-copiar" data-copiar="<?= htmlspecialchars($empresa['email']) ?>">Copiar</button>
                    </span>
                <?php else: ?>
                    <span class="texto-sec">Sin indicar</span>
                <?php endif; ?>
            </li>
            <li>
                <span class="fila-sec">Horario de atención</span>
                <?php if ($empresa['horario'] !== ''): ?>
                    <span class="fila-principal"><?= htmlspecialchars($empresa['horario']) ?></span>
                <?php else: ?>
                    <span class="texto-sec">Sin indicar</span>
                <?php endif; ?>
            </li>
        </ul>
    </section>

    <section class="bloque">
        <h2>Si tu puerta no se abre</h2>
        <ul class="filas">
            <li><span>Comprueba que tienes conexión a internet en el móvil.</span></li>
            <li><span>Recarga la página e inténtalo de nuevo.</span></li>
            <li><span>Si aparece "Sin conexión", el problema es de la instalación: llámanos.</span></li>
        </ul>
    </section>

<?php require __DIR__ . '/../includes/usuario_pie.php'; ?>

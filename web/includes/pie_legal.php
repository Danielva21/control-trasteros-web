<?php
/* #####################################################
   includes/pie_legal.php — PIE DE PÁGINA LEGAL
   "© 2026 Empresa · Aviso legal · Privacidad · Cookies"

   La ley (LSSI, art. 10) pide que los datos de quién está
   detrás de la web se puedan consultar de forma "permanente,
   fácil y directa": por eso va abajo en TODAS las páginas.

   Lo incluyen usuario_pie.php y admin_pie.php (páginas que
   están una carpeta por debajo: de ahí el "../").
   Necesita $pdo (lo crea config.php) y funciones.php.
   ##################################################### */

$pie_empresa = empresa_datos($pdo);
?>
<footer class="pie-legal">
    <!-- date('Y') = el año actual: no hay que cambiarlo a mano cada enero -->
    <span>© <?= date('Y') ?> <?= htmlspecialchars($pie_empresa['nombre']) ?></span>
    <nav class="enlaces-legales" aria-label="Información legal">
        <a href="../legal.php#aviso-legal">Aviso legal</a>
        <a href="../legal.php#privacidad">Privacidad</a>
        <a href="../legal.php#cookies">Cookies</a>
    </nav>
</footer>

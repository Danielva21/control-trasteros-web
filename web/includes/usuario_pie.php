<?php
/* #####################################################
   includes/usuario_pie.php — PARTE DE ABAJO de TODAS las
   páginas del cliente. Cierra el <main> que abrió
   usuario_cabecera.php y carga el JS.
   ##################################################### */
?>
</main>

<?php require __DIR__ . '/pie_legal.php'; // © y enlaces legales ?>

<!-- JavaScript de la zona del cliente (botón abrir + menú lateral).
     Va al final para que el HTML ya esté cargado cuando se ejecute. -->
<script src="../assets/js/inicio.js"></script>

</body>
</html>

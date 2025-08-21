    </main>
    </div>

    <script src="<?= BASE_URL ?>Assets/js/usuario/utils.js?v=<?= time() ?>" defer></script>
    <script src="<?= BASE_URL ?>Assets/js/usuario/layout.js?v=<?= time() ?>" defer></script>
    <script src="<?= BASE_URL ?>Assets/js/usuario/app.js?v=<?= time() ?>" defer></script>
    <script src="<?= BASE_URL ?>Assets/js/usuario/mis-cursos.js?v=<?= time() ?>" defer></script>
    <script src="<?= BASE_URL ?>Assets/js/usuario/progresos.js?v=<?= time() ?>" defer></script>
    <script src="<?= BASE_URL ?>Assets/js/usuario/leccion.js?v=<?= time() ?>" defer></script>
    <script src="<?= BASE_URL ?>Assets/js/usuario/preguntas.js?v=<?= time() ?>" defer></script>
    <script src="<?= BASE_URL ?>Assets/js/usuario/perfil.js?v=<?= time() ?>" defer></script>
    <?php if (!empty($page_functions_js)): ?>
        <script src="<?= BASE_URL ?>Assets/js/<?= htmlspecialchars($page_functions_js) ?>?v=<?= time() ?>"></script>
    <?php endif; ?>


    </body>

    </html>
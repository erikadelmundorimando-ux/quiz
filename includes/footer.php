    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- Custom JS -->
    <script src="<?= BASE_URL ?>/assets/js/main.js?v=<?= @filemtime(__DIR__ . '/../assets/js/main.js') ?: 1 ?>"></script>
    <?php if (!empty($extraJs)): ?>
        <?php $extraJsFile = __DIR__ . '/../assets/js/' . basename((string) $extraJs) . '.js'; ?>
        <script src="<?= BASE_URL ?>/assets/js/<?= htmlspecialchars($extraJs) ?>.js?v=<?= @filemtime($extraJsFile) ?: 1 ?>"></script>
    <?php endif; ?>
    <?php if (!empty($pageScripts)): ?>
        <?= $pageScripts ?>
    <?php endif; ?>
</body>
</html>

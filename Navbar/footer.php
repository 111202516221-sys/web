<?php
// =====================================================================
// footer.php — bagian BAWAH semua halaman.
// Halaman lain meng-include file ini paling akhir:
//     include __DIR__ . '/footer.php';
// =====================================================================
?>
</main>

<footer class="border-top py-4 mt-auto bg-white shadow-sm">
  <div class="container text-center text-muted small">
    Kitchen Station &copy; <?= date('Y') ?>
  </div>
</footer>

<?php if (!empty($extraJs)): ?>
  <script src="<?= htmlspecialchars((string)$extraJs, ENT_QUOTES, 'UTF-8') ?>"></script>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

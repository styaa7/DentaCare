</main>

<footer class="bg-white border-top py-3 mt-auto no-print">
  <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center text-muted small">
    <span>&copy; <?= date('Y') ?> <strong>DentaCare</strong> &mdash; Sistem Informasi Manajemen Klinik Gigi</span>
    <span>Kelompok 5 &bull; Informatika FTI UII</span>
  </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($extraScripts) && is_array($extraScripts)): ?>
  <?php foreach ($extraScripts as $scriptPath): ?>
    <script src="<?= e(url($scriptPath)) ?>"></script>
  <?php endforeach; ?>
<?php endif; ?>
</body>
</html>

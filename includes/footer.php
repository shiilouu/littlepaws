<?php
// Bottom of every page: closes the layout, shows flash messages, loads scripts.
$layout = $layout ?? 'plain';
if ($layout === 'owner') { echo "</main>\n"; }
if ($layout === 'admin') { echo "  </main>\n</div>\n"; }
$flashes = $_SESSION['flash'] ?? [];
unset($_SESSION['flash']);
?>
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="lp-toasts">
<?php foreach ($flashes as [$message, $type]): ?>
  <div class="toast lp-toast lp-toast-<?= e($type) ?>" role="status" aria-live="polite" data-bs-delay="<?= $type === 'danger' ? 6000 : 3500 ?>">
    <div class="d-flex align-items-start gap-2 p-3"><i class="bi <?= $type === 'danger' ? 'bi-exclamation-circle' : ($type === 'warning' ? 'bi-exclamation-triangle' : 'bi-check-circle') ?> fs-5"></i>
      <div class="flex-grow-1"><?= e($message) ?></div><button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button></div>
  </div>
<?php endforeach; ?>
</div>
<script src="<?= base_url('assets/vendor/jquery/jquery.min.js') ?>"></script>
<script src="<?= base_url('assets/vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= base_url('assets/js/app.js') ?>"></script>
</body>
</html>

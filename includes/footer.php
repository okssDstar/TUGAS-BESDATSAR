<?php
/**
 * File        : includes/footer.php
 * Sistem      : MInjemPA — Manajemen & Peminjaman Ruangan FPMIPA UPI
 * Deskripsi   : Penutup struktur HTML modular serta helper toast interaktif.
 */

declare(strict_types=1);

$useSidebar = $useSidebar ?? is_logged_in();
$customBody = $customBody ?? false;
?>
<?php if ($useSidebar): ?>
        </main>
        <footer class="site-footer">
            &copy; <?= date('Y') ?> <strong>MInjemPA</strong> &mdash; Fakultas Pendidikan Matematika dan Ilmu Pengetahuan Alam (FPMIPA) UPI.
        </footer>
    </div>
</div>
<?php else: ?>
<?php if (!$customBody): ?>
</div>
<?php endif; ?>
<footer class="site-footer">
    &copy; <?= date('Y') ?> <strong>MInjemPA</strong> &mdash; FPMIPA Universitas Pendidikan Indonesia &middot; Sistem Reservasi &amp; Manajemen Ruangan.
</footer>
<?php endif; ?>

<script>
window.showToast = function (message, type) {
    const container = document.getElementById('toastContainer');
    if (!container || !message) return;

    const toast = document.createElement('div');
    toast.className = 'toast toast-' + (type || 'info');
    toast.textContent = message;
    container.appendChild(toast);

    requestAnimationFrame(function () {
        toast.classList.add('show');
    });

    setTimeout(function () {
        toast.classList.remove('show');
        setTimeout(function () {
            if (toast.parentNode) toast.parentNode.removeChild(toast);
        }, 200);
    }, 3200);
};
</script>
</body>
</html>

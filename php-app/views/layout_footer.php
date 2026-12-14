</main>

<footer class="border-top bg-white py-3 mt-auto">
    <div class="container-xl d-flex flex-wrap justify-content-between align-items-center small text-muted gap-2">
        <span>Bài tập lớn Phát triển Phần mềm Mã nguồn mở — Hệ thống ABSA đa ngành hàng (PHP 8.5 + MySQL 8.4 + Python FastAPI)</span>
        <span>Chỉ các nhãn <strong>Đã xác nhận (is_confirmed = 1)</strong> mới được tính vào báo cáo tổng hợp.</span>
    </div>
</footer>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form[data-busy-text]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var banner = document.getElementById('global-busy-banner');
            var msg = form.getAttribute('data-busy-text');
            if (banner) {
                if (msg) {
                    banner.innerHTML = '<strong>Đang xử lý:</strong> ' + msg;
                }
                banner.classList.add('is-active');
            }
            form.querySelectorAll('button[type="submit"]').forEach(function (btn) {
                if (document.activeElement === btn) {
                    setTimeout(function () { btn.disabled = true; }, 20);
                }
            });
        });
    });
});
</script>
</body>
</html>

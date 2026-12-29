<?php
$initTabPayload = session()->getFlashdata('init_tab_payload');
$expectedTabId  = (string) (session()->get('tab_id') ?? '');
?>
<style id="simrsTabHide">html { visibility: hidden !important; }</style>
<script>
(function () {
    var currentPath = window.location.pathname.replace(/^\/index\.php(?=\/|$)/, '').replace(/\/+$/, '');
    if (currentPath === '/display-tv' || currentPath.startsWith('/display-tv/')) {
        var exemptHideStyle = document.getElementById('simrsTabHide');
        if (exemptHideStyle) exemptHideStyle.remove();
        return;
    }

    var TAB_ID_KEY    = 'simrs_tab_id';
    var TAB_TOKEN_KEY = 'simrs_tab_token';
    var initPayload   = <?= json_encode($initTabPayload ?: null) ?>;
    var expectedTabId = <?= json_encode($expectedTabId) ?>;

    // 1. Jika ini adalah redirect pertama tepat setelah login -> ikat tab ini
    if (initPayload && initPayload.tab_id && initPayload.tab_token) {
        sessionStorage.setItem(TAB_ID_KEY, initPayload.tab_id);
        sessionStorage.setItem(TAB_TOKEN_KEY, initPayload.tab_token);
    }

    // 2. Cek apakah tab ini benar-benar tab yang melakukan login
    var storedTabId = sessionStorage.getItem(TAB_ID_KEY) || '';
    if (!expectedTabId || storedTabId !== expectedTabId) {
        sessionStorage.removeItem(TAB_ID_KEY);
        sessionStorage.removeItem(TAB_TOKEN_KEY);
        window.location.replace('<?= base_url('auth/tab-reset') ?>');
        return;
    }

    // 3. Lolos verifikasi tab -> tampilkan halaman segera
    var hideStyle = document.getElementById('simrsTabHide');
    if (hideStyle) hideStyle.remove();

    // 4. Cegah Back-Forward Cache (tombol Back setelah logout tidak boleh menampilkan layar lama)
    window.addEventListener('pageshow', function (event) {
        if (event.persisted || !sessionStorage.getItem(TAB_ID_KEY)) {
            window.location.replace('<?= base_url('login') ?>');
        }
    });
})();
</script>

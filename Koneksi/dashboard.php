<?php

require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/../functions.php';

require_login(); // belum login -> dilempar ke login.php

switch ($_SESSION['user']['role']) {
    case 'admin':
        redirect('../Admin/admin_dashboard.php');
        break;
    case 'penjual':
        redirect('../Saller/penjual_pesanan.php');
        break;
    default: // pembeli
        redirect('../Index/index.php');
}

<?php
// logout.php
session_start();
require_once 'config.php';

// Hapus semua data session
$_SESSION = array();

// Hapus cookie session
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Hapus remember me cookie
setcookie('movieflix_remember', '', time() - 3600, '/');

// Hancurkan session
session_destroy();

// Redirect ke halaman login
header('Location: index.php');
exit;
?>
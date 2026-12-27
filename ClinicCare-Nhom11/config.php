<?php
// ClinicCare: cau hinh MySQL tren WAMP.
date_default_timezone_set('Asia/Ho_Chi_Minh');
// WAMP MySQL thuong dung 3306; MariaDB co the dung 3307.
$host = '127.0.0.1';
$port = 3306; // Neu dang su dung MariaDB tren cong 3307, sua thanh 3307.
$dbname = 'quan_ly_phong_kham';
$username = 'root';
$password = ''; // Neu MySQL co mat khau, dien vao day.

try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
    $pdo->exec("SET time_zone = '+07:00'");
} catch (PDOException $e) {
    // Ghi loi ky thuat vao PHP error log; khong hien mat khau/chi tiet noi bo ra ngoai.
    error_log('[ClinicCare] MySQL connection failed: ' . $e->getMessage());
    $number = (int)($e->errorInfo[1] ?? 0);
    $detail = $e->getMessage();
    if (stripos($detail, 'could not find driver') !== false) {
        $message = 'PHP chưa bật extension pdo_mysql. Kiểm tra PHP extensions trong WAMP.';
    } elseif ($number === 1049 || stripos($detail, 'Unknown database') !== false) {
        $message = 'Chưa có database quan_ly_phong_kham. Mở phpMyAdmin và Import file database.sql.';
    } elseif ($number === 1045 || stripos($detail, 'Access denied') !== false) {
        $message = 'MySQL từ chối đăng nhập. Kiểm tra tài khoản và mật khẩu trong config.php.';
    } elseif (in_array($number, [2002, 2003, 2006], true) || stripos($detail, 'Connection refused') !== false) {
        $message = 'Không thể kết nối MySQL. Kiểm tra dịch vụ MySQL trong WAMP và cổng ' . $port . ' (thử 3306 hoặc 3307).';
    } else {
        $message = 'Lỗi kết nối MySQL. Kiểm tra WAMP, tên database, tài khoản và config.php.';
    }
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

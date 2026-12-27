<?php
// Chỉ người dùng đã đăng nhập mới được gửi tin nhắn hỗ trợ.
declare(strict_types=1);
ini_set('display_errors','0');
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function answer(array $data, int $code=200): void {
    http_response_code($code);
    echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if ($_SERVER['REQUEST_METHOD']!=='POST') answer(['success'=>false,'message'=>'Phương thức không hợp lệ.'],405);
if (empty($_SESSION['user']['id'])) answer(['success'=>false,'message'=>'Bạn cần đăng nhập trước khi gửi tin nhắn.'],401);
require_once __DIR__.'/config.php';
$body=json_decode(file_get_contents('php://input') ?: '{}',true);
if (!is_array($body)) $body=[];
$message=trim((string)($body['message']??''));
$length=function_exists('mb_strlen')?mb_strlen($message,'UTF-8'):preg_match_all('/./us',$message);
if ($message==='' || $length>1000) answer(['success'=>false,'message'=>'Tin nhắn phải có 1–1000 ký tự.'],422);
try {
    // Không nhận tên người gửi từ trình duyệt để tránh giả mạo.
    $stmt=$pdo->prepare('SELECT HoTen,VaiTro FROM Users WHERE UserID=? LIMIT 1');
    $stmt->execute([(int)$_SESSION['user']['id']]);
    $user=$stmt->fetch();
    if (!$user || !in_array($user['VaiTro'],['BenhNhan','BacSi','TiepTan','QuanTri','DuocSi'],true)) answer(['success'=>false,'message'=>'Tài khoản không còn hợp lệ.'],401);
    $stmt=$pdo->prepare('INSERT INTO chat_messages (sender,message) VALUES (?,?)');
    $stmt->execute([$user['HoTen'],$message]);
    answer(['success'=>true,'message'=>'Đã lưu tin nhắn.']);
} catch (Throwable $e) {
    error_log('[ClinicCare] chat: '.$e->getMessage());
    answer(['success'=>false,'message'=>'Không lưu được tin nhắn. Kiểm tra database.'],500);
}

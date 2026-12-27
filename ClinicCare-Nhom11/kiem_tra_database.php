<?php
// File hỗ trợ chẩn đoán CHỈ TRÊN LOCALHOST. Xóa khi đưa lên hosting.
declare(strict_types=1);
if (!in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)) {
    http_response_code(403); exit('Chỉ được kiểm tra trên localhost.');
}
require_once __DIR__.'/config.php';
header('Content-Type: text/html; charset=utf-8');
$tables=['Users','BacSi','ChuyenKhoa','LichHen','LichLamViec','ThongBao','HangDoi','HoSoKham','DichVu','chat_messages','Thuoc','DonThuoc','ChiTietDonThuoc','HoaDon','PhieuXuatThuoc','ThongTinBenhNhan','TiepNhan','NhatKyKho','CauHinhThuoc','DichVuBoSung','HoanTien','NhatKyNghiepVu'];
$missing=[];
foreach ($tables as $table) {
    try {$pdo->query('SELECT 1 FROM `'.$table.'` LIMIT 1');}
    catch(Throwable $e){$missing[]=$table;}
}
$issues=[];
if($missing){$issues[]='Thiếu bảng: '.implode(', ',$missing);}
else {
    $hasColumn=$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='LichHen' AND COLUMN_NAME='LyDoKham'")->fetchColumn();
    if(!$hasColumn)$issues[]='Bảng LichHen thiếu cột LyDoKham.';
    $rooms=$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('BacSi','LichHen') AND COLUMN_NAME='PhongKham'")->fetchColumn();
    if((int)$rooms!==2)$issues[]='Thiếu cột PhongKham. Hãy chạy database.sql.';
    $stmt=$pdo->prepare('SELECT u.UserID,u.HoTen,u.VaiTro,b.BacSiID FROM Users u LEFT JOIN BacSi b ON b.UserID=u.UserID WHERE u.Email=? LIMIT 1');
    $stmt->execute(['huy@gmail.com']);
    $huy=$stmt->fetch();
    if(!$huy)$issues[]='Không tìm thấy tài khoản bác sĩ mẫu huy@gmail.com.';
    elseif($huy['VaiTro']!=='BacSi' || !$huy['BacSiID'])$issues[]='Tài khoản huy@gmail.com hiện là '.($huy['VaiTro']?:'không rõ').' và BacSiID='.($huy['BacSiID']?:'NULL').'. Hãy chạy database.sql.';
}
$ok=!$issues;
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
?>
<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ClinicCare - Kiểm tra database</title>
<style>body{font:15px/1.65 Arial,sans-serif;background:#eef4fa;color:#173453;padding:30px}.box{max-width:800px;margin:30px auto;background:#fff;padding:25px 30px;border-radius:16px;box-shadow:0 12px 32px #1235}h1{font-size:24px}.status{padding:12px 16px;border-radius:9px;background:<?= $ok?'#e6f7e9':'#fff1d9' ?>}code{background:#eef2f7;padding:2px 5px;border-radius:5px}li{margin:6px 0}</style></head><body><main class="box"><h1>Kiểm tra database ClinicCare</h1><p class="status"><?= $ok?'✅ Database, bảng chính và quyền bác sĩ mẫu hợp lệ.':'⚠️ Có vấn đề cần xử lý.' ?></p>
<?php if($issues):?><ul><?php foreach($issues as $issue):?><li><?= e($issue) ?></li><?php endforeach;?></ul><?php endif;?>
<p>Database đang sử dụng: <code><?= e($dbname) ?></code>. Cổng MySQL: <code><?= (int)$port ?></code>.</p><p><b>Đang nâng cấp từ phiên bản cũ?</b> Sao lưu database, vào phpMyAdmin → chọn <code>quan_ly_phong_kham</code> → Import → chọn <code>database.sql</code>.</p>
<p>Nếu cài mới hoàn toàn, Import <code>database.sql</code>.</p><p><a href="index.html">Quay lại ClinicCare</a></p></main></body></html>

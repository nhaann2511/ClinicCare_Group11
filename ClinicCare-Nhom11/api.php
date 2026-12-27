<?php
// ClinicCare (WAMP/MySQL). Quyền được xác minh lại từ database ở từng request.
declare(strict_types=1);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
session_start();
header('Cache-Control: no-store, private');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
require_once __DIR__ . '/config.php';

function respond(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function fail(string $message, int $status = 422): void { respond(['success'=>false, 'message'=>$message], $status); }
function text_length(string $value): int {
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : preg_match_all('/./us', $value);
}
function safe_user(array $row): array {
    return ['id'=>(int)$row['UserID'], 'name'=>$row['HoTen'], 'email'=>$row['Email'],
        'phone'=>$row['SoDienThoai'], 'role'=>$row['VaiTro']];
}
function current_user(): ?array {
    global $pdo;
    $id = (int)($_SESSION['user']['id'] ?? 0);
    if ($id < 1) return null;
    $stmt = $pdo->prepare('SELECT UserID,HoTen,Email,SoDienThoai,VaiTro FROM Users WHERE UserID=? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    $valid = ['BenhNhan', 'BacSi', 'TiepTan', 'QuanTri','DuocSi'];
    if (!$row || !in_array($row['VaiTro'], $valid, true)) {
        unset($_SESSION['user']);
        return null;
    }
    // Phòng trường hợp tài khoản mẫu bác sĩ bị sửa nhầm trong bản SQL cũ:
    // chỉ hiển thị đúng role lấy từ DB; việc sửa dữ liệu được làm bởi file migration.
    $_SESSION['user'] = safe_user($row);
    return $_SESSION['user'];
}
function require_login(): array {
    $user = current_user();
    if (!$user) fail('Phiên đăng nhập không hợp lệ. Vui lòng đăng nhập lại.', 401);
    return $user;
}
function require_staff(array $user): void {
    if (!in_array($user['role'], ['QuanTri','TiepTan'], true)) fail('Bạn không có quyền thực hiện thao tác này.', 403);
}
function valid_date_time(string $date, string $time): bool {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $t = DateTimeImmutable::createFromFormat('!H:i', $time);
    return $d && $t && $d->format('Y-m-d') === $date && $t->format('H:i') === $time
        && ($date . ' ' . $time) > date('Y-m-d H:i');
}
function appointment_ticket(PDO $pdo, int $id, array $user): array {
    $sql="SELECT lh.LichHenID AS id, p.HoTen AS patient, u.HoTen AS doctor, c.TenChuyenKhoa AS specialty, lh.PhongKham AS room, lh.NgayHen AS date, TIME_FORMAT(lh.GioHen,'%H:%i') AS time, lh.TrangThai AS status FROM LichHen lh JOIN Users p ON p.UserID=lh.BenhNhanID JOIN BacSi b ON b.BacSiID=lh.BacSiID JOIN Users u ON u.UserID=b.UserID JOIN ChuyenKhoa c ON c.ChuyenKhoaID=b.ChuyenKhoaID WHERE lh.LichHenID=?";
    $params=[$id];
    if ($user['role']==='BacSi') { $sql.=' AND b.UserID=?'; $params[]=$user['id']; }
    if ($user['role']==='BenhNhan') { $sql.=' AND lh.BenhNhanID=?'; $params[]=$user['id']; }
    $stmt=$pdo->prepare($sql); $stmt->execute($params);
    $row=$stmt->fetch();
    if (!$row) fail('Không tìm thấy phiếu lịch hẹn hoặc bạn không có quyền xem.',404);
    return $row;
}
function add_appointment(PDO $pdo, array $user, int $patient, int $doctor, string $date, string $time, string $reason, ?array $newPatient=null): void {
    if ((!$newPatient && $patient <= 0) || $doctor <= 0 || !valid_date_time($date, $time)) fail('Bác sĩ, bệnh nhân hoặc ngày giờ khám không hợp lệ.');
    if (text_length($reason)>1000) fail('Lý do khám tối đa 1000 ký tự.');
    $pdo->beginTransaction();
    try {
        $lock=$pdo->prepare("SELECT b.BacSiID,b.PhongKham,u.UserID FROM BacSi b JOIN Users u ON b.UserID=u.UserID WHERE b.BacSiID=? AND u.VaiTro='BacSi' FOR UPDATE");
        $lock->execute([$doctor]); $doctorRow=$lock->fetch();
        if (!$doctorRow || trim((string)$doctorRow['PhongKham'])==='') { $pdo->rollBack(); fail('Bác sĩ không hợp lệ hoặc chưa được phân phòng khám.'); }
        $schedule=$pdo->prepare('SELECT LichID FROM LichLamViec WHERE BacSiID=? AND NgayLam=? AND GioBatDau<=? AND GioKetThuc>? LIMIT 1');
        $schedule->execute([$doctor,$date,$time.':00',$time.':00']);
        if (!$schedule->fetch()) { $pdo->rollBack(); fail('Bác sĩ không có lịch làm việc ở khung giờ này. Hãy chọn ngày giờ khác.'); }
        $dup=$pdo->prepare("SELECT LichHenID FROM LichHen WHERE BacSiID=? AND NgayHen=? AND GioHen=? AND TrangThai NOT IN ('Da huy','Đã hủy') LIMIT 1");
        $dup->execute([$doctor,$date,$time.':00']);
        if ($dup->fetch()) { $pdo->rollBack(); fail('Khung giờ đã có người đặt. Vui lòng chọn giờ khác.',409); }
        if ($newPatient) {
            $stmt=$pdo->prepare("INSERT INTO Users (HoTen,Email,MatKhau,SoDienThoai,VaiTro) VALUES (?,?,?,?, 'BenhNhan')");
            try { $stmt->execute([$newPatient['name'],$newPatient['email'],password_hash('123456',PASSWORD_DEFAULT),$newPatient['phone']]); }
            catch (PDOException $e) { if ($e->getCode()==='23000') { $pdo->rollBack(); fail('Email này đã tồn tại. Hãy tạo lịch cho bệnh nhân có sẵn.',409); } throw $e; }
            $patient=(int)$pdo->lastInsertId();
        } else {
            $stmt=$pdo->prepare("SELECT UserID FROM Users WHERE UserID=? AND VaiTro='BenhNhan' FOR UPDATE"); $stmt->execute([$patient]);
            if (!$stmt->fetch()) { $pdo->rollBack(); fail('Bệnh nhân không tồn tại hoặc không đúng vai trò.'); }
            $dupPatient=$pdo->prepare("SELECT LichHenID FROM LichHen WHERE BenhNhanID=? AND NgayHen=? AND GioHen=? AND TrangThai NOT IN ('Da huy','Đã hủy') LIMIT 1 FOR UPDATE");
            $dupPatient->execute([$patient,$date,$time.':00']);
            if ($dupPatient->fetch()) { $pdo->rollBack(); fail('Bệnh nhân đã có lịch vào giờ này.',409); }
        }
        $stmt=$pdo->prepare("INSERT INTO LichHen (BenhNhanID,BacSiID,NgayHen,GioHen,TrangThai,LyDoKham,PhongKham) VALUES (?,?,?,?, 'Chua kham',?,?)");
        $stmt->execute([$patient,$doctor,$date,$time.':00',$reason,$doctorRow['PhongKham']]);
        $id=(int)$pdo->lastInsertId();
        $notify=$pdo->prepare('INSERT INTO ThongBao (UserID,NoiDung) VALUES (?,?)');
        $notify->execute([$patient,'Bạn có lịch khám mới #'.$id.' vào '.$date.' lúc '.$time.'.']);
        $notify->execute([(int)$doctorRow['UserID'],'Có lịch khám mới #'.$id.' vào '.$date.' lúc '.$time.'.']);
        $ticket=appointment_ticket($pdo,$id,$user);
        $pdo->commit();
        respond(['success'=>true,'message'=>$newPatient?'Đã thêm bệnh nhân và đặt lịch thành công. Mật khẩu tạm: 123456.':'Đã đặt lịch khám thành công.','id'=>$id,'ticket'=>$ticket]);
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

$action = (string)($_GET['action'] ?? '');
$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '{}', true);
if (!is_array($input)) $input = [];
require_once __DIR__.'/clinical.php';
require_once __DIR__.'/pro.php';
$writes = ['pro_walkin','pro_profile_save','pro_checkin','pro_triage','pro_start','pro_cancel','pro_service_save','pro_medicine_edit','pro_stock_adjust','pro_refund','pro_schedule_add','clinical_save','clinical_pay','clinical_dispense','medicine_add','medicine_restock','register','login','logout','book_appointment','add_patient','add_appointment','update_appointment_status'];
try {
    if (in_array($action, $writes, true) && $_SERVER['REQUEST_METHOD'] !== 'POST') fail('Phương thức không hợp lệ.', 405);
    if (in_array($action,$writes,true) && stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==0) fail('Yêu cầu JSON bắt buộc.',415);
    if ($action === 'auth_status') respond(['success'=>true, 'user'=>current_user()]);
    if ($action === 'register') {
        $name = trim((string)($input['name'] ?? ''));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $phone = trim((string)($input['phone'] ?? ''));
        $password = (string)($input['password'] ?? '');
        if ($name === '' || text_length($name)>100 || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>100 || strlen($password)<6 || strlen($password)>200 || strlen($phone)>15) fail('Vui lòng kiểm tra họ tên, email, điện thoại và mật khẩu (6–200 ký tự).');
        $stmt = $pdo->prepare('SELECT 1 FROM Users WHERE Email=?'); $stmt->execute([$email]);
        if ($stmt->fetch()) fail('Email này đã tồn tại.', 409);
        $stmt = $pdo->prepare("INSERT INTO Users (HoTen,Email,MatKhau,SoDienThoai,VaiTro) VALUES (?,?,?,?, 'BenhNhan')");
        try { $stmt->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),$phone]); }
        catch (PDOException $e) { if ($e->getCode()==='23000') fail('Email này đã tồn tại.',409); throw $e; }
        session_regenerate_id(true);
        $_SESSION['user'] = ['id'=>(int)$pdo->lastInsertId(),'name'=>$name,'email'=>$email,'phone'=>$phone,'role'=>'BenhNhan'];
        respond(['success'=>true,'message'=>'Đăng ký thành công.','user'=>$_SESSION['user']]);
    }
    if ($action === 'login') {
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $password = (string)($input['password'] ?? '');
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || $password==='') fail('Email hoặc mật khẩu không đúng.', 401);
        $stmt = $pdo->prepare('SELECT * FROM Users WHERE Email=? LIMIT 1'); $stmt->execute([$email]);
        $row = $stmt->fetch();
        if (!$row || !in_array($row['VaiTro'],['QuanTri','TiepTan','BacSi','BenhNhan','DuocSi'],true)) fail('Email hoặc mật khẩu không đúng.',401);
        $stored = (string)$row['MatKhau'];
        $valid = password_verify($password,$stored);
        if (!$valid && hash_equals($stored,$password)) { // chuyển mật khẩu demo bản cũ sang hash
            $valid = true;
            $upgrade=$pdo->prepare('UPDATE Users SET MatKhau=? WHERE UserID=?');
            $upgrade->execute([password_hash($password,PASSWORD_DEFAULT),$row['UserID']]);
        }
        if (!$valid) fail('Email hoặc mật khẩu không đúng.',401);
        if (password_get_info($stored)['algo'] !== null && password_needs_rehash($stored,PASSWORD_DEFAULT)) {
            $upgrade=$pdo->prepare('UPDATE Users SET MatKhau=? WHERE UserID=?');
            $upgrade->execute([password_hash($password,PASSWORD_DEFAULT),$row['UserID']]);
        }
        session_regenerate_id(true);
        $_SESSION['user']=safe_user($row);
        respond(['success'=>true,'message'=>'Đăng nhập thành công.','user'=>$_SESSION['user']]);
    }
    if ($action === 'logout') {
        $_SESSION=[];
        if (ini_get('session.use_cookies')) {
            $cookie=session_get_cookie_params();
            setcookie(session_name(),'',time()-42000,$cookie['path'],$cookie['domain'],$cookie['secure'],$cookie['httponly']);
        }
        session_destroy();
        respond(['success'=>true,'message'=>'Đã đăng xuất.']);
    }

    $user=require_login();
    $isStaff=in_array($user['role'],['QuanTri','TiepTan'],true);
    $isDoctor=$user['role']==='BacSi';
    if(strpos($action,'pro_')===0) pro_api($pdo,$user,$action,$input);
    if($user['role']==='DuocSi' && !in_array($action,['clinical_list','clinical_detail','clinical_dispense','medicine_catalog','medicine_add','medicine_restock','notifications'],true)) fail('Không có quyền.',403);
    if (in_array($action,['clinical_list','clinical_detail','clinical_save','clinical_pay','clinical_dispense','medicine_catalog','medicine_add','medicine_restock'],true)) clinical_api($pdo,$user,$action,$input);
    if ($action === 'dashboard') {
        if ($isStaff) {
            $counts=['patients'=>(int)$pdo->query("SELECT COUNT(*) FROM Users WHERE VaiTro='BenhNhan'")->fetchColumn(),
                'doctors'=>(int)$pdo->query("SELECT COUNT(*) FROM BacSi b JOIN Users u ON b.UserID=u.UserID WHERE u.VaiTro='BacSi'")->fetchColumn(),
                'appointments'=>(int)$pdo->query('SELECT COUNT(*) FROM LichHen')->fetchColumn(),
                'unexamined'=>(int)$pdo->query("SELECT COUNT(*) FROM LichHen WHERE TrangThai='Chua kham'")->fetchColumn()];
            $rows=$pdo->query('SELECT lh.LichHenID, u.HoTen AS BenhNhan, bs.HoTen AS BacSi, lh.NgayHen, lh.GioHen, lh.TrangThai FROM LichHen lh JOIN Users u ON lh.BenhNhanID=u.UserID JOIN BacSi b ON lh.BacSiID=b.BacSiID JOIN Users bs ON b.UserID=bs.UserID ORDER BY lh.NgayHen DESC, lh.GioHen DESC LIMIT 6')->fetchAll();
            respond(['success'=>true,'counts'=>$counts,'appointments'=>$rows]);
        }
        if ($isDoctor) {
            $sql='FROM LichHen lh JOIN BacSi b ON lh.BacSiID=b.BacSiID JOIN Users u ON lh.BenhNhanID=u.UserID WHERE b.UserID=?';
            $stmt=$pdo->prepare('SELECT lh.LichHenID,lh.NgayHen,lh.GioHen,lh.TrangThai,u.HoTen AS BenhNhan '.$sql.' ORDER BY lh.NgayHen DESC, lh.GioHen DESC LIMIT 6');
            $stmt->execute([$user['id']]);
            $count=$pdo->prepare('SELECT COUNT(*) '.$sql); $count->execute([$user['id']]);
            respond(['success'=>true,'counts'=>['appointments'=>(int)$count->fetchColumn()],'appointments'=>$stmt->fetchAll()]);
        }
        $stmt=$pdo->prepare('SELECT lh.LichHenID, lh.NgayHen, lh.GioHen, lh.TrangThai, u.HoTen AS BacSi FROM LichHen lh JOIN BacSi b ON lh.BacSiID=b.BacSiID JOIN Users u ON b.UserID=u.UserID WHERE lh.BenhNhanID=? ORDER BY lh.NgayHen DESC,lh.GioHen DESC LIMIT 6');
        $stmt->execute([$user['id']]);
        $count=$pdo->prepare('SELECT COUNT(*) FROM LichHen WHERE BenhNhanID=?'); $count->execute([$user['id']]);
        respond(['success'=>true,'counts'=>['appointments'=>(int)$count->fetchColumn()],'appointments'=>$stmt->fetchAll()]);
    }
    if ($action === 'options') {
        if (!$isStaff && $user['role']!=='BenhNhan') fail('Bạn không có quyền xem danh sách đặt lịch.',403);
        $doctors=$pdo->query("SELECT b.BacSiID AS id,u.HoTen AS name,c.ChuyenKhoaID AS specialty_id,c.TenChuyenKhoa AS specialty,b.PhongKham AS room FROM BacSi b JOIN Users u ON b.UserID=u.UserID JOIN ChuyenKhoa c ON b.ChuyenKhoaID=c.ChuyenKhoaID WHERE u.VaiTro='BacSi' ORDER BY u.HoTen")->fetchAll();
        $specialties=$pdo->query('SELECT ChuyenKhoaID AS id,TenChuyenKhoa AS name FROM ChuyenKhoa ORDER BY TenChuyenKhoa')->fetchAll();
        respond(['success'=>true,'doctors'=>$doctors,'specialties'=>$specialties]);
    }
    if ($action === 'appointment_ticket') {
        respond(['success'=>true,'ticket'=>appointment_ticket($pdo,(int)($_GET['id']??0),$user)]);
    }
    if ($action === 'doctor_schedule') {
        if (!$isStaff && $user['role']!=='BenhNhan') fail('Bạn không có quyền xem mục này.',403);
        $doctor=(int)($_GET['doctor_id'] ?? 0);
        if ($doctor<=0) fail('Chọn bác sĩ để xem lịch làm việc.');
        $stmt=$pdo->prepare('SELECT NgayLam AS date, TIME_FORMAT(GioBatDau,\'%H:%i\') AS start_time, TIME_FORMAT(GioKetThuc,\'%H:%i\') AS end_time FROM LichLamViec WHERE BacSiID=? AND NgayLam>=CURDATE() ORDER BY NgayLam,GioBatDau LIMIT 80');
        $stmt->execute([$doctor]); respond(['success'=>true,'data'=>$stmt->fetchAll()]);
    }
    if ($action === 'my_appointments') {
        if ($user['role']!=='BenhNhan') fail('Chức năng này dành cho bệnh nhân.',403);
        $stmt=$pdo->prepare('SELECT lh.LichHenID AS id,u.HoTen AS doctor,c.TenChuyenKhoa AS specialty,lh.NgayHen AS date,lh.GioHen AS time,lh.PhongKham AS room,lh.TrangThai AS status FROM LichHen lh JOIN BacSi b ON lh.BacSiID=b.BacSiID JOIN Users u ON b.UserID=u.UserID JOIN ChuyenKhoa c ON b.ChuyenKhoaID=c.ChuyenKhoaID WHERE lh.BenhNhanID=? ORDER BY lh.NgayHen DESC,lh.GioHen DESC');
        $stmt->execute([$user['id']]); respond(['success'=>true,'data'=>$stmt->fetchAll()]);
    }
    if ($action === 'book_appointment') {
        if ($user['role']!=='BenhNhan') fail('Chỉ bệnh nhân được tự đặt lịch.',403);
        $reason=trim((string)($input['reason'] ?? ''));
        if ($reason==='') fail('Vui lòng nhập lý do khám.');
        add_appointment($pdo,$user,$user['id'],(int)($input['doctor_id']??0),trim((string)($input['date']??'')),trim((string)($input['time']??'')),$reason);
    }
    if ($action === 'patient_options') {
        require_staff($user);
        respond(['success'=>true,'data'=>$pdo->query("SELECT UserID AS id,HoTen AS name FROM Users WHERE VaiTro='BenhNhan' ORDER BY HoTen")->fetchAll()]);
    }
    if ($action === 'add_patient') {
        require_staff($user);
        $name=trim((string)($input['name']??'')); $email=strtolower(trim((string)($input['email']??''))); $phone=trim((string)($input['phone']??''));
        if ($name==='' || text_length($name)>100 || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>100 || strlen($phone)>15) fail('Họ tên, email hoặc số điện thoại không hợp lệ.');
        add_appointment($pdo,$user,0,(int)($input['doctor_id']??0),trim((string)($input['date']??'')),trim((string)($input['time']??'')),trim((string)($input['reason']??'')),['name'=>$name,'email'=>$email,'phone'=>$phone]);
    }
    if ($action === 'add_appointment') {
        require_staff($user);
        add_appointment($pdo,$user,(int)($input['patient_id']??0),(int)($input['doctor_id']??0),trim((string)($input['date']??'')),trim((string)($input['time']??'')),trim((string)($input['reason']??'')));
    }
    if ($action === 'update_appointment_status') fail('Vui lòng dùng Hàng đợi và lưu hồ sơ khám để cập nhật trạng thái.',409);

    $queries=[
        'patients'=>"SELECT UserID AS id,HoTen AS name,Email AS email,SoDienThoai AS phone,VaiTro AS role FROM Users WHERE VaiTro='BenhNhan' ORDER BY UserID DESC",
        'doctors'=>"SELECT b.BacSiID AS id,u.HoTen AS name,u.Email AS email,u.SoDienThoai AS phone,c.TenChuyenKhoa AS specialty,b.PhongKham AS room FROM BacSi b JOIN Users u ON b.UserID=u.UserID JOIN ChuyenKhoa c ON b.ChuyenKhoaID=c.ChuyenKhoaID WHERE u.VaiTro='BacSi' ORDER BY b.BacSiID DESC",
        'appointments'=>'SELECT lh.LichHenID AS id,u.HoTen AS patient,bs.HoTen AS doctor,lh.NgayHen AS date,lh.GioHen AS time,lh.PhongKham AS room,lh.TrangThai AS status FROM LichHen lh JOIN Users u ON lh.BenhNhanID=u.UserID JOIN BacSi b ON lh.BacSiID=b.BacSiID JOIN Users bs ON b.UserID=bs.UserID ORDER BY lh.NgayHen DESC,lh.GioHen DESC',
        'specialties'=>'SELECT ChuyenKhoaID AS id,TenChuyenKhoa AS name,MoTa AS description FROM ChuyenKhoa ORDER BY ChuyenKhoaID DESC',
        'services'=>'SELECT DichVuID AS id,TenDichVu AS name,Gia AS price FROM DichVu ORDER BY DichVuID DESC',
        'queue'=>'SELECT h.HangDoiID AS id,h.SoThuTu AS number,u.HoTen AS patient,h.TrangThai AS status FROM HangDoi h JOIN LichHen l ON h.LichHenID=l.LichHenID JOIN Users u ON l.BenhNhanID=u.UserID ORDER BY l.NgayHen DESC,h.SoThuTu',
        'records'=>'SELECT hs.HoSoID AS id,u.HoTen AS patient,hs.TrieuChung AS symptoms,hs.ChanDoan AS diagnosis,hs.HuongDieuTri AS treatment FROM HoSoKham hs JOIN LichHen l ON hs.LichHenID=l.LichHenID JOIN Users u ON l.BenhNhanID=u.UserID ORDER BY hs.HoSoID DESC',
        'notifications'=>'SELECT t.ThongBaoID AS id,u.HoTen AS user,t.NoiDung AS content,t.NgayTao AS created FROM ThongBao t JOIN Users u ON t.UserID=u.UserID ORDER BY t.NgayTao DESC'
    ];
    if (isset($queries[$action])) {
        if (in_array($action,['specialties','services','queue','records'],true)) fail('Mục này đã được ẩn trong phiên bản rút gọn.',403);
        if ($action==='notifications') {
            $stmt=$pdo->prepare('SELECT t.ThongBaoID AS id,u.HoTen AS user,t.NoiDung AS content,t.NgayTao AS created FROM ThongBao t JOIN Users u ON t.UserID=u.UserID WHERE t.UserID=? ORDER BY t.NgayTao DESC');
            $stmt->execute([$user['id']]); respond(['success'=>true,'data'=>$stmt->fetchAll()]);
        }
        if ($action==='appointments' && !$isStaff) {
            $where=$isDoctor?'b.UserID=?':'lh.BenhNhanID=?';
            $stmt=$pdo->prepare('SELECT lh.LichHenID AS id,u.HoTen AS patient,bs.HoTen AS doctor,lh.NgayHen AS date,lh.GioHen AS time,lh.PhongKham AS room,lh.TrangThai AS status FROM LichHen lh JOIN Users u ON lh.BenhNhanID=u.UserID JOIN BacSi b ON lh.BacSiID=b.BacSiID JOIN Users bs ON b.UserID=bs.UserID WHERE '.$where.' ORDER BY lh.NgayHen DESC,lh.GioHen DESC');
            $stmt->execute([$user['id']]); respond(['success'=>true,'data'=>$stmt->fetchAll()]);
        }
        if (!$isStaff) fail('Bạn không có quyền xem mục này.',403);
        respond(['success'=>true,'data'=>$pdo->query($queries[$action])->fetchAll()]);
    }
    fail('Yêu cầu không hợp lệ.',404);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[ClinicCare] API '.$action.': '.$e->getMessage());
    fail('Máy chủ gặp lỗi xử lý. Hãy kiểm tra cấu trúc database và nhật ký PHP.',500);
}

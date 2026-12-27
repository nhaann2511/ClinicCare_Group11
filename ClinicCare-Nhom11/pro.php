<?php
// ClinicCare Pro: nghiệp vụ bổ sung; chỉ chạy sau xác thực api.php.
function pro_role(array $u,array $roles): void {if(!in_array($u['role'],$roles,true)) fail('Không có quyền thực hiện.',403);}
function pro_audit(PDO $p,array $u,string $a,string $ref): void {$p->prepare('INSERT INTO NhatKyNghiepVu(UserID,HanhDong,ThamChieu) VALUES(?,?,?)')->execute([$u['id'],$a,$ref]);}
function pro_ledger(PDO $p,array $u,int $id,string $type,int $qty,string $ref='',string $note=''): void {
 $p->prepare('INSERT INTO NhatKyKho(ThuocID,UserID,Loai,SoLuong,TonSau,ThamChieu,GhiChu) SELECT ThuocID,?,?,?,TonKho,?,? FROM Thuoc WHERE ThuocID=?')->execute([$u['id'],$type,$qty,$ref,$note,$id]);
}
function pro_num($v,float $min,float $max,bool $integer=false) {
 if($v===null||$v==='')return null;
 if(!is_numeric($v)||!is_finite((float)$v)||(float)$v<$min||(float)$v>$max||($integer&&floor((float)$v)!=(float)$v))fail('Chỉ số nhập không hợp lệ.');
 return $integer?(int)$v:(float)$v;
}
function pro_date($v,bool $optional=false): ?string {if($optional&&($v===''||$v===null))return null; if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)||!checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4)))fail('Ngày không hợp lệ.');return $v;}
function pro_patient(PDO $p,array $u,int $id): array {
 if($u['role']==='BenhNhan'&&$id!==$u['id'])fail('Không có quyền.',403);
 if($u['role']==='BacSi'&&!clinic_one($p,'SELECT l.LichHenID FROM LichHen l JOIN BacSi b ON b.BacSiID=l.BacSiID WHERE l.BenhNhanID=? AND b.UserID=?',[$id,$u['id']]))fail('Không có quyền.',403);
 pro_role($u,['QuanTri','TiepTan','BacSi','BenhNhan']);
 $r=clinic_one($p,"SELECT u.UserID,u.HoTen,u.Email,u.SoDienThoai,t.NgaySinh,t.GioiTinh,t.DiaChi,t.NguoiGiamHo,t.LienHeGiamHo,t.DiUng,t.TienSu,t.BHYT FROM Users u LEFT JOIN ThongTinBenhNhan t ON t.UserID=u.UserID WHERE u.UserID=? AND u.VaiTro='BenhNhan'",[$id]);if(!$r)fail('Không tìm thấy bệnh nhân.',404);return $r;
}
function pro_api(PDO $p,array $u,string $a,array $in): void {
 $staff=['QuanTri','TiepTan'];$pharm=['QuanTri','DuocSi'];
 if($a==='pro_profile'){$id=clinic_int($_GET['id']??$u['id'],1,2147483647);$r=pro_patient($p,$u,$id);$sql='SELECT l.LichHenID AS id,l.NgayHen AS date,du.HoTen AS doctor,l.TrangThai AS status,d.ChanDoan AS diagnosis FROM LichHen l JOIN BacSi b ON b.BacSiID=l.BacSiID JOIN Users du ON du.UserID=b.UserID LEFT JOIN DonThuoc d ON d.LichHenID=l.LichHenID WHERE l.BenhNhanID=?';$params=[$id];if($u['role']==='BacSi'){$sql.=' AND b.UserID=?';$params[]=$u['id'];}respond(['success'=>true,'data'=>$r,'history'=>clinic_rows($p,$sql.' ORDER BY l.NgayHen DESC,l.GioHen DESC',$params)]);}
 if($a==='pro_profile_save'){
  pro_role($u,['QuanTri','TiepTan','BenhNhan']);$id=clinic_int($in['id']??$u['id'],1,2147483647);pro_patient($p,$u,$id);
  $dob=pro_date($in['dob']??null,true);if($dob&&$dob>date('Y-m-d'))fail('Ngày sinh không hợp lệ.');$gender=$in['gender']??'';if(!in_array($gender,['','Nam','Nữ','Khác'],true))fail('Giới tính không hợp lệ.');
  $vals=[$id,$dob,$gender];foreach(['address'=>255,'guardian'=>100,'guardian_phone'=>30,'allergy'=>3000,'history'=>3000,'insurance'=>30] as $k=>$max)$vals[]=clinic_text($in[$k]??'',$max,false);
  $p->beginTransaction();$p->prepare('INSERT INTO ThongTinBenhNhan(UserID,NgaySinh,GioiTinh,DiaChi,NguoiGiamHo,LienHeGiamHo,DiUng,TienSu,BHYT) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE NgaySinh=VALUES(NgaySinh),GioiTinh=VALUES(GioiTinh),DiaChi=VALUES(DiaChi),NguoiGiamHo=VALUES(NguoiGiamHo),LienHeGiamHo=VALUES(LienHeGiamHo),DiUng=VALUES(DiUng),TienSu=VALUES(TienSu),BHYT=VALUES(BHYT)')->execute($vals);pro_audit($p,$u,$a,(string)$id);$p->commit();respond(['success'=>true,'message'=>'Đã cập nhật hồ sơ hành chính.']);
 }
 if($a==='pro_walkin'){
  pro_role($u,$staff);$patient=clinic_int($in['patient_id']??null,1,2147483647);$doctor=clinic_int($in['doctor_id']??null,1,2147483647);$reason=clinic_text($in['reason']??'',1000);$p->beginTransaction();
  $b=clinic_one($p,"SELECT b.BacSiID,b.PhongKham,b.UserID FROM BacSi b JOIN Users u ON u.UserID=b.UserID WHERE b.BacSiID=? AND u.VaiTro='BacSi' FOR UPDATE",[$doctor]);if(!$b||!$b['PhongKham'])clinic_abort($p,'Bác sĩ chưa được phân phòng.');
  if(!clinic_one($p,"SELECT UserID FROM Users WHERE UserID=? AND VaiTro='BenhNhan' FOR UPDATE",[$patient]))clinic_abort($p,'Bệnh nhân không hợp lệ.');
  if(!clinic_one($p,'SELECT LichID FROM LichLamViec WHERE BacSiID=? AND NgayLam=CURDATE() AND GioBatDau<=CURTIME() AND GioKetThuc>CURTIME()',[$doctor]))clinic_abort($p,'Bác sĩ chưa có ca làm việc vào lúc này.');
  if(clinic_one($p,"SELECT LichHenID FROM LichHen WHERE BenhNhanID=? AND NgayHen=CURDATE() AND TrangThai IN ('Chua kham','Dang kham','Cho xac nhan','Da xac nhan')",[$patient]))clinic_abort($p,'Bệnh nhân đã có lượt khám chưa hoàn thành hôm nay.');
  $p->prepare("INSERT INTO LichHen(BenhNhanID,BacSiID,NgayHen,GioHen,TrangThai,LyDoKham,PhongKham) VALUES(?,?,CURDATE(),CURTIME(),'Chua kham',?,?)")->execute([$patient,$doctor,$reason,$b['PhongKham']]);$id=(int)$p->lastInsertId();
  $p->prepare("INSERT INTO TiepNhan(LichHenID,NguoiTiepNhanID,SoThuTu,TrangThai) VALUES(?,?,?,'Đang chờ')")->execute([$id,$u['id'],$id]);$p->prepare('INSERT INTO ThongBao(UserID,NoiDung) VALUES(?,?),(?,?)')->execute([$patient,'Đã tiếp nhận lượt khám #'.$id,$b['UserID'],'Có lượt khám trực tiếp #'.$id]);pro_audit($p,$u,$a,(string)$id);$p->commit();respond(['success'=>true,'message'=>'Đã tiếp nhận bệnh nhân.','id'=>$id]);
 }
 if($a==='pro_queue'){
  pro_role($u,['QuanTri','TiepTan','BacSi']);$date=pro_date($_GET['date']??date('Y-m-d'));$sql='SELECT l.LichHenID AS id,l.GioHen AS time,l.TrangThai AS status,l.LyDoKham AS reason,p.HoTen AS patient,du.HoTen AS doctor,t.SoThuTu AS number,t.TrangThai AS stage,t.GioDen AS arrival FROM LichHen l JOIN Users p ON p.UserID=l.BenhNhanID JOIN BacSi b ON b.BacSiID=l.BacSiID JOIN Users du ON du.UserID=b.UserID LEFT JOIN TiepNhan t ON t.LichHenID=l.LichHenID WHERE l.NgayHen=?';$params=[$date];if($u['role']==='BacSi'){$sql.=' AND b.UserID=?';$params[]=$u['id'];}respond(['success'=>true,'data'=>clinic_rows($p,$sql.' ORDER BY t.SoThuTu IS NULL,t.SoThuTu,l.GioHen',$params)]);
 }
 if(in_array($a,['pro_checkin','pro_triage','pro_start','pro_cancel'],true)){
  pro_role($u,$a==='pro_start'?['BacSi']:($a==='pro_cancel'?['QuanTri','TiepTan','BenhNhan']:$staff));$id=clinic_int($in['id']??null,1,2147483647);
  $vals=[];if($a==='pro_triage'){$vals=[pro_num($in['weight']??null,0.1,500),pro_num($in['height']??null,10,300),pro_num($in['temp']??null,25,50),pro_num($in['pulse']??null,10,300,true),clinic_text($in['bp']??'',20,false),pro_num($in['spo2']??null,0,100,true),clinic_text($in['note']??'',3000,false)];}
  $p->beginTransaction();$l=clinic_access($p,$u,$id,true);$t=clinic_one($p,'SELECT * FROM TiepNhan WHERE LichHenID=?',[$id]);
  if(!in_array($l['TrangThai'],['Chua kham','Cho xac nhan','Da xac nhan','Dang kham'],true)||clinic_one($p,'SELECT DonThuocID FROM DonThuoc WHERE LichHenID=?',[$id]))clinic_abort($p,'Lịch đã hoàn tất hoặc hủy.',409);
  if($a==='pro_checkin'){
   if($t)clinic_abort($p,'Đã tiếp nhận.',409);if($l['NgayHen']!==date('Y-m-d'))clinic_abort($p,'Chỉ tiếp nhận lịch hôm nay.');
   // Lịch khóa bác sĩ qua clinic_access; dùng mã lịch duy nhất làm số tiếp nhận.
   $p->prepare("INSERT INTO TiepNhan(LichHenID,NguoiTiepNhanID,SoThuTu,TrangThai) VALUES(?,?,?,'Đang chờ')")->execute([$id,$u['id'],$id]);
  }elseif($a==='pro_triage'){
   if(!$t||$t['TrangThai']==='Đã hủy')clinic_abort($p,'Cần tiếp nhận trước.');$p->prepare('UPDATE TiepNhan SET CanNang=?,ChieuCao=?,NhietDo=?,Mach=?,HuyetAp=?,SpO2=?,GhiChu=? WHERE LichHenID=?')->execute(array_merge($vals,[$id]));
  }elseif($a==='pro_start'){
   if(!$t||$t['TrangThai']!=='Đang chờ')clinic_abort($p,'Bệnh nhân chưa được tiếp nhận hoặc đang khám.');$p->prepare("UPDATE TiepNhan SET TrangThai='Đang khám' WHERE LichHenID=?")->execute([$id]);$p->prepare("UPDATE LichHen SET TrangThai='Dang kham' WHERE LichHenID=?")->execute([$id]);
  }else{
   if($t&&$t['TrangThai']==='Đang khám')clinic_abort($p,'Không hủy khi đang khám.');if($u['role']==='BenhNhan'&&$t)clinic_abort($p,'Đã tiếp nhận, hãy liên hệ tiếp tân.');$p->prepare("UPDATE LichHen SET TrangThai='Da huy' WHERE LichHenID=?")->execute([$id]);$p->prepare("UPDATE TiepNhan SET TrangThai='Đã hủy' WHERE LichHenID=?")->execute([$id]);
  }
  pro_audit($p,$u,$a,(string)$id);$p->commit();respond(['success'=>true,'message'=>'Đã cập nhật quy trình tiếp nhận.']);
 }
 if($a==='pro_services'){pro_role($u,['QuanTri','TiepTan','BacSi']);respond(['success'=>true,'data'=>clinic_rows($p,'SELECT DichVuID AS id,TenDichVu AS name,Gia AS price FROM DichVu ORDER BY TenDichVu')]);}
 if($a==='pro_service_save'){pro_role($u,['QuanTri']);$id=(int)($in['id']??0);$name=clinic_text($in['name']??'',100);$price=clinic_int($in['price']??null,0,100000000);$p->beginTransaction();if($id){$p->prepare('UPDATE DichVu SET TenDichVu=?,Gia=? WHERE DichVuID=?')->execute([$name,$price,$id]);}else{$p->prepare('INSERT INTO DichVu(TenDichVu,Gia) VALUES(?,?)')->execute([$name,$price]);$id=(int)$p->lastInsertId();}pro_audit($p,$u,$a,(string)$id);$p->commit();respond(['success'=>true,'message'=>'Đã lưu dịch vụ.']);}
 if($a==='pro_medicine_edit'){pro_role($u,$pharm);$id=clinic_int($in['id']??null,1,2147483647);$price=clinic_int($in['price']??null,0,100000000);$threshold=clinic_int($in['threshold']??null,0,1000000);$active=clinic_text($in['active']??'',150,false);$strength=clinic_text($in['strength']??'',100,false);$vendor=clinic_text($in['vendor']??'',150,false);$p->beginTransaction();if(!clinic_one($p,'SELECT ThuocID FROM Thuoc WHERE ThuocID=? FOR UPDATE',[$id]))clinic_abort($p,'Thuốc không tồn tại.');$p->prepare('UPDATE Thuoc SET DonGia=? WHERE ThuocID=?')->execute([$price,$id]);$p->prepare('INSERT INTO CauHinhThuoc(ThuocID,HoatChat,HamLuong,NguongTon,NhaCungCap) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE HoatChat=VALUES(HoatChat),HamLuong=VALUES(HamLuong),NguongTon=VALUES(NguongTon),NhaCungCap=VALUES(NhaCungCap)')->execute([$id,$active,$strength,$threshold,$vendor]);pro_audit($p,$u,$a,(string)$id);$p->commit();respond(['success'=>true,'message'=>'Đã cập nhật thuốc.']);}
 if($a==='pro_stock_adjust'){pro_role($u,$pharm);$id=clinic_int($in['id']??null,1,2147483647);$qty=clinic_int($in['qty']??null,1,1000000);$note=clinic_text($in['note']??'',255);$p->beginTransaction();$q=$p->prepare('UPDATE Thuoc SET TonKho=TonKho-? WHERE ThuocID=? AND TonKho>=GiuCho+?');$q->execute([$qty,$id,$qty]);if(!$q->rowCount())clinic_abort($p,'Không đủ tồn khả dụng.');pro_ledger($p,$u,$id,'DIEU_CHINH',-$qty,'',$note);$p->commit();respond(['success'=>true,'message'=>'Đã ghi nhận giảm kho.']);}
 if($a==='pro_ledger'){pro_role($u,$pharm);respond(['success'=>true,'data'=>clinic_rows($p,'SELECT n.*,t.TenThuoc,u.HoTen FROM NhatKyKho n JOIN Thuoc t ON t.ThuocID=n.ThuocID JOIN Users u ON u.UserID=n.UserID ORDER BY n.NhatKyID DESC LIMIT 500')]);}
 if($a==='pro_refund'){
  pro_role($u,['QuanTri']);$id=clinic_int($in['id']??null,1,2147483647);$reason=clinic_text($in['reason']??'',500);$p->beginTransaction();clinic_access($p,$u,$id,true);$r=clinic_one($p,'SELECT h.* FROM HoaDon h JOIN DonThuoc d ON d.DonThuocID=h.DonThuocID WHERE d.LichHenID=?',[$id]);if(!$r||clinic_one($p,'SELECT HoaDonID FROM HoanTien WHERE HoaDonID=?',[$r['HoaDonID']]))clinic_abort($p,'Không có biên lai hợp lệ để hoàn.',409);if(clinic_one($p,'SELECT PhieuXuatID FROM PhieuXuatThuoc WHERE DonThuocID=?',[$r['DonThuocID']]))clinic_abort($p,'Đã cấp thuốc; không hỗ trợ hoàn tự động.',409);
  foreach(clinic_rows($p,'SELECT ThuocID,SoLuong FROM ChiTietDonThuoc WHERE DonThuocID=? ORDER BY ThuocID',[$r['DonThuocID']]) as $m){$q=$p->prepare('UPDATE Thuoc SET GiuCho=GiuCho-? WHERE ThuocID=? AND GiuCho>=?');$q->execute([$m['SoLuong'],$m['ThuocID'],$m['SoLuong']]);if(!$q->rowCount())clinic_abort($p,'Dữ liệu giữ chỗ không hợp lệ.');}
  $p->prepare('INSERT INTO HoanTien(HoaDonID,UserID,LyDo,SoTien) VALUES(?,?,?,?)')->execute([$r['HoaDonID'],$u['id'],$reason,$r['TongTien']]);pro_audit($p,$u,$a,(string)$id);$p->commit();respond(['success'=>true,'message'=>'Đã ghi nhận hoàn toàn bộ tiền, giải phóng thuốc giữ chỗ.']);
 }
 if($a==='pro_report'){
  pro_role($u,$staff);$from=pro_date($_GET['from']??date('Y-m-01'));$to=pro_date($_GET['to']??date('Y-m-d'));if($from>$to)fail('Khoảng ngày không hợp lệ.');
  $rows=clinic_rows($p,'SELECT DATE(h.NgayThanhToan) AS day,COUNT(*) AS count,SUM(h.TienKham) AS services,SUM(h.TienThuoc) AS medicines,SUM(h.TongTien) AS gross FROM HoaDon h WHERE h.NgayThanhToan>=? AND h.NgayThanhToan<DATE_ADD(?,INTERVAL 1 DAY) GROUP BY DATE(h.NgayThanhToan) ORDER BY day',[$from,$to]);$refund=clinic_rows($p,'SELECT DATE(NgayHoan) AS day,SUM(SoTien) AS amount FROM HoanTien WHERE NgayHoan>=? AND NgayHoan<DATE_ADD(?,INTERVAL 1 DAY) GROUP BY DATE(NgayHoan) ORDER BY day',[$from,$to]);respond(['success'=>true,'data'=>$rows,'refund'=>$refund]);
 }
 if($a==='pro_schedule'){pro_role($u,$staff);$id=clinic_int($_GET['id']??null,1,2147483647);respond(['success'=>true,'data'=>clinic_rows($p,'SELECT LichID AS id,NgayLam AS date,GioBatDau AS `start`,GioKetThuc AS `end` FROM LichLamViec WHERE BacSiID=? AND NgayLam>=CURDATE() ORDER BY NgayLam,GioBatDau',[$id])]);}
 if($a==='pro_schedule_add'){pro_role($u,['QuanTri']);$id=clinic_int($in['id']??null,1,2147483647);$date=pro_date($in['date']??'');$start=$in['start']??'';$end=$in['end']??'';if(!is_string($start)||!is_string($end)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$start)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$end)||$start>=$end||$date<date('Y-m-d'))fail('Khung giờ không hợp lệ.');$p->beginTransaction();if(!clinic_one($p,'SELECT BacSiID FROM BacSi WHERE BacSiID=? FOR UPDATE',[$id]))clinic_abort($p,'Không tìm thấy bác sĩ.');if(clinic_one($p,'SELECT LichID FROM LichLamViec WHERE BacSiID=? AND NgayLam=? AND GioBatDau<? AND GioKetThuc>?',[$id,$date,$end,$start]))clinic_abort($p,'Trùng lịch làm việc.');$p->prepare('INSERT INTO LichLamViec(BacSiID,NgayLam,GioBatDau,GioKetThuc) VALUES(?,?,?,?)')->execute([$id,$date,$start,$end]);pro_audit($p,$u,$a,(string)$id);$p->commit();respond(['success'=>true,'message'=>'Đã thêm ca làm việc.']);}
 if($a==='pro_audit'){pro_role($u,['QuanTri']);respond(['success'=>true,'data'=>clinic_rows($p,'SELECT n.*,u.HoTen FROM NhatKyNghiepVu n JOIN Users u ON u.UserID=n.UserID ORDER BY n.ID DESC LIMIT 500')]);}
 fail('Yêu cầu không hợp lệ.',404);
}

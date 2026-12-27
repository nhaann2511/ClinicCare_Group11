<?php
// Các API nghiệp vụ; được gọi sau khi api.php xác thực phiên đăng nhập.
function clinic_rows(PDO $pdo, string $sql, array $params=[]): array {
    $q=$pdo->prepare($sql); $q->execute($params); return $q->fetchAll();
}
function clinic_one(PDO $pdo, string $sql, array $params=[]): ?array {
    return clinic_rows($pdo,$sql,$params)[0]??null;
}
function clinic_abort(PDO $pdo,string $message,int $code=422): void {
    if ($pdo->inTransaction()) $pdo->rollBack(); fail($message,$code);
}
function clinic_text($v,int $max,bool $required=true): string {
    if (!is_string($v)) fail('Dữ liệu văn bản không hợp lệ.');
    $v=trim($v); if (($required && $v==='') || text_length($v)>$max) fail('Vui lòng kiểm tra nội dung nhập (tối đa '.$max.' ký tự).'); return $v;
}
function clinic_int($v,int $min,int $max): int {
    $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
    if ($n===false) fail('Số lượng hoặc mã không hợp lệ.'); return $n;
}
function clinic_access(PDO $pdo,array $user,int $id,bool $lock=false): array {
    $sql='SELECT l.*,b.UserID AS DoctorUserID FROM LichHen l JOIN BacSi b ON b.BacSiID=l.BacSiID WHERE l.LichHenID=?';
    $p=[$id];
    if($user['role']==='BacSi'){ $sql.=' AND b.UserID=?'; $p[]=$user['id']; }
    if($user['role']==='BenhNhan'){ $sql.=' AND l.BenhNhanID=?'; $p[]=$user['id']; }
    $a=clinic_one($pdo,$sql.($lock?' FOR UPDATE':''),$p);
    if(!$a) clinic_abort($pdo,'Không tìm thấy lịch khám hoặc không có quyền truy cập.',404);
    if($user['role']==='DuocSi'&&!clinic_one($pdo,'SELECT h.HoaDonID FROM DonThuoc d JOIN HoaDon h ON h.DonThuocID=d.DonThuocID LEFT JOIN HoanTien f ON f.HoaDonID=h.HoaDonID WHERE d.LichHenID=? AND f.HoaDonID IS NULL',[$id]))clinic_abort($pdo,'Chỉ xem đơn đã thanh toán chưa hoàn tiền.',403);
    return $a;
}
function clinic_catalog(PDO $pdo): array {
    return clinic_rows($pdo,'SELECT t.ThuocID AS id,t.TenThuoc AS name,t.DonVi AS unit,t.DonGia AS price,t.TonKho AS stock,t.GiuCho AS reserved,c.HoatChat AS active,c.HamLuong AS strength,c.NhaCungCap AS vendor,COALESCE(c.NguongTon,10) AS threshold FROM Thuoc t LEFT JOIN CauHinhThuoc c ON c.ThuocID=t.ThuocID ORDER BY t.TenThuoc');
}
function clinic_detail(PDO $pdo,array $user,int $id): array {
    $a=clinic_access($pdo,$user,$id); $ticket=appointment_ticket($pdo,$id,$user);
    $rx=clinic_one($pdo,'SELECT * FROM DonThuoc WHERE LichHenID=?',[$id]);
    $items=$rx?clinic_rows($pdo,'SELECT * FROM ChiTietDonThuoc WHERE DonThuocID=? ORDER BY ThuocID',[$rx['DonThuocID']]):[];
    $receipt=$rx?clinic_one($pdo,'SELECT h.*,u.HoTen AS NguoiThu FROM HoaDon h JOIN Users u ON u.UserID=h.NguoiThuID WHERE h.DonThuocID=?',[$rx['DonThuocID']]):null;
    $dispense=$rx?clinic_one($pdo,'SELECT x.*,u.HoTen AS NguoiCap FROM PhieuXuatThuoc x JOIN Users u ON u.UserID=x.NguoiCapID WHERE x.DonThuocID=?',[$rx['DonThuocID']]):null;
    return ['ticket'=>$ticket,'rx'=>$rx,'items'=>$items,'receipt'=>$receipt,'dispense'=>$dispense,'triage'=>$user['role']==='DuocSi'?null:clinic_one($pdo,'SELECT * FROM TiepNhan WHERE LichHenID=?',[$id]),'profile'=>$user['role']==='DuocSi'?null:pro_patient($pdo,$user,(int)$a['BenhNhanID']),'extras'=>$rx?clinic_rows($pdo,'SELECT * FROM DichVuBoSung WHERE DonThuocID=?',[$rx['DonThuocID']]):[],'refund'=>$receipt?clinic_one($pdo,'SELECT * FROM HoanTien WHERE HoaDonID=?',[$receipt['HoaDonID']]):null];
}
function clinical_api(PDO $pdo,array $user,string $action,array $input): void {
    $staff=in_array($user['role'],['QuanTri','TiepTan'],true);
    $doctor=$user['role']==='BacSi';$pharm=$user['role']==='DuocSi';
    if($action==='clinical_list'){
        $sql='SELECT l.LichHenID AS id,p.HoTen AS patient,u.HoTen AS doctor,c.TenChuyenKhoa AS specialty,l.NgayHen AS date,l.TrangThai AS status,d.DonThuocID AS rx_id,h.HoaDonID AS receipt_id,h.TongTien AS total,x.PhieuXuatID AS dispense_id,f.HoaDonID AS refund_id,(SELECT COUNT(*) FROM ChiTietDonThuoc ct WHERE ct.DonThuocID=d.DonThuocID) AS item_count FROM LichHen l JOIN Users p ON p.UserID=l.BenhNhanID JOIN BacSi b ON b.BacSiID=l.BacSiID JOIN Users u ON u.UserID=b.UserID JOIN ChuyenKhoa c ON c.ChuyenKhoaID=b.ChuyenKhoaID LEFT JOIN DonThuoc d ON d.LichHenID=l.LichHenID LEFT JOIN HoaDon h ON h.DonThuocID=d.DonThuocID LEFT JOIN PhieuXuatThuoc x ON x.DonThuocID=d.DonThuocID LEFT JOIN HoanTien f ON f.HoaDonID=h.HoaDonID WHERE 1=1';
        $p=[]; if($doctor){$sql.=' AND b.UserID=?';$p[]=$user['id'];} if($pharm){$sql.=' AND h.HoaDonID IS NOT NULL AND f.HoaDonID IS NULL';} elseif(!$staff&&!$doctor){$sql.=' AND l.BenhNhanID=?';$p[]=$user['id'];}
        respond(['success'=>true,'data'=>clinic_rows($pdo,$sql.' ORDER BY l.NgayHen DESC,l.GioHen DESC',$p)]);
    }
    if($action==='clinical_detail') respond(['success'=>true,'data'=>clinic_detail($pdo,$user,(int)($_GET['id']??0))]);
    if($action==='medicine_catalog'){
        if(!$doctor&&!$staff&&!$pharm) fail('Không có quyền.',403);
        respond(['success'=>true,'data'=>clinic_catalog($pdo),'services'=>clinic_rows($pdo,'SELECT DichVuID AS id,TenDichVu AS name,Gia AS price FROM DichVu ORDER BY DichVuID')]);
    }
    if($action==='medicine_add'){
        pro_role($user,['QuanTri','DuocSi']);
        $name=clinic_text($input['name']??'',150); $unit=clinic_text($input['unit']??'',40);
        $price=clinic_int($input['price']??null,0,100000000); $stock=clinic_int($input['stock']??null,0,1000000);
         $pdo->beginTransaction();try {$pdo->prepare('INSERT INTO Thuoc (TenThuoc,DonVi,DonGia,TonKho) VALUES (?,?,?,?)')->execute([$name,$unit,$price,$stock]);}
        catch(PDOException $e){if($e->getCode()==='23000')clinic_abort($pdo,'Tên thuốc đã tồn tại.',409);throw $e;}
        pro_ledger($pdo,$user,(int)$pdo->lastInsertId(),'NHAP',$stock,'','Tồn đầu');$pdo->commit();respond(['success'=>true,'message'=>'Đã thêm thuốc.']);
    }
    if($action==='medicine_restock'){
        pro_role($user,['QuanTri','DuocSi']);$id=clinic_int($input['id']??null,1,2147483647);$qty=clinic_int($input['qty']??null,1,1000000);
        $note=clinic_text($input['note']??'',255,false);$pdo->beginTransaction();$q=$pdo->prepare('UPDATE Thuoc SET TonKho=TonKho+? WHERE ThuocID=? AND TonKho<=1000000000-?');$q->execute([$qty,$id,$qty]);
        if(!$q->rowCount())clinic_abort($pdo,'Không tìm thấy thuốc hoặc vượt giới hạn tồn kho.');pro_ledger($pdo,$user,$id,'NHAP',$qty,'',$note);$pdo->commit();respond(['success'=>true,'message'=>'Đã nhập thêm thuốc.']);
    }
    if($action==='clinical_save'){
        if(!$doctor)fail('Chỉ bác sĩ phụ trách được lập đơn.',403);
        $id=clinic_int($input['id']??null,1,2147483647);$service=clinic_int($input['service_id']??null,1,2147483647);
        $symptoms=clinic_text($input['symptoms']??'',3000,false);$diagnosis=clinic_text($input['diagnosis']??'',3000);$treatment=clinic_text($input['treatment']??'',3000,false);
        $extra=$input['extras']??[];if(!is_array($extra)||count($extra)>20)fail('Tối đa 20 dịch vụ bổ sung.');$extraClean=[];foreach($extra as $e){if(!is_array($e))fail('Dịch vụ không hợp lệ.');$eid=clinic_int($e['id']??null,1,2147483647);if($eid===$service||isset($extraClean[$eid]))fail('Không chọn trùng dịch vụ.');$extraClean[$eid]=clinic_int($e['qty']??null,1,100);}
        $items=$input['items']??[];if(!is_array($items)||count($items)>30)fail('Tối đa 30 loại thuốc mỗi đơn.');
        $clean=[];foreach($items as $item){if(!is_array($item))fail('Dòng thuốc không hợp lệ.');$mid=clinic_int($item['id']??null,1,2147483647);if(isset($clean[$mid]))fail('Mỗi thuốc chỉ được xuất hiện một lần.');$clean[$mid]=[clinic_int($item['qty']??null,1,10000),clinic_text($item['usage']??'',500)];}ksort($clean);
        $pdo->beginTransaction();$a=clinic_access($pdo,$user,$id,true);
        if(in_array($a['TrangThai'],['Da huy','Đã hủy'],true))clinic_abort($pdo,'Lịch đã hủy.');
        $rx=clinic_one($pdo,'SELECT * FROM DonThuoc WHERE LichHenID=?',[$id]);
        if(!$rx&&!clinic_one($pdo,"SELECT LichHenID FROM TiepNhan WHERE LichHenID=? AND TrangThai='Đang khám'",[$id]))clinic_abort($pdo,'Hãy tiếp nhận bệnh nhân và bắt đầu khám trong mục Hàng đợi trước khi lập đơn.',409);
        if($rx&&clinic_one($pdo,'SELECT HoaDonID FROM HoaDon WHERE DonThuocID=?',[$rx['DonThuocID']]))clinic_abort($pdo,'Đơn đã thanh toán, không thể sửa.',409);
        $s=clinic_one($pdo,'SELECT * FROM DichVu WHERE DichVuID=?',[$service]);if(!$s||$s['Gia']<0)clinic_abort($pdo,'Dịch vụ không hợp lệ.');
        $meds=[];foreach($clean as $mid=>$v){$m=clinic_one($pdo,'SELECT * FROM Thuoc WHERE ThuocID=?',[$mid]);if(!$m)clinic_abort($pdo,'Thuốc không tồn tại.');$meds[$mid]=$m;}
        $totalService=(float)$s['Gia'];$extraRows=[];foreach($extraClean as $eid=>$qty){$e=clinic_one($pdo,'SELECT * FROM DichVu WHERE DichVuID=?',[$eid]);if(!$e||$e['Gia']<0)clinic_abort($pdo,'Dịch vụ không hợp lệ.');$totalService+=(float)$e['Gia']*$qty;$extraRows[]=[$eid,$e['TenDichVu'],$e['Gia'],$qty];}$totalService=round($totalService,2);if($totalService>9999999999.99)clinic_abort($pdo,'Tổng dịch vụ vượt giới hạn.');$params=[$service,$s['TenDichVu'],$totalService,$diagnosis,$symptoms,$treatment];
        if($rx){$rid=(int)$rx['DonThuocID'];$pdo->prepare('UPDATE DonThuoc SET DichVuID=?,TenDichVu=?,TienKham=?,ChanDoan=?,TrieuChung=?,HuongDieuTri=?,NgayLap=NOW() WHERE DonThuocID=?')->execute(array_merge($params,[$rid]));$pdo->prepare('DELETE FROM ChiTietDonThuoc WHERE DonThuocID=?')->execute([$rid]);}
        else{$pdo->prepare('INSERT INTO DonThuoc (DichVuID,TenDichVu,TienKham,ChanDoan,TrieuChung,HuongDieuTri,LichHenID) VALUES (?,?,?,?,?,?,?)')->execute(array_merge($params,[$id]));$rid=(int)$pdo->lastInsertId();}
        $pdo->prepare('DELETE FROM DichVuBoSung WHERE DonThuocID=?')->execute([$rid]);$qe=$pdo->prepare('INSERT INTO DichVuBoSung(DonThuocID,DichVuID,TenDichVu,DonGia,SoLuong) VALUES(?,?,?,?,?)');foreach($extraRows as $e)$qe->execute(array_merge([$rid],$e));
        $q=$pdo->prepare('INSERT INTO ChiTietDonThuoc (DonThuocID,ThuocID,TenThuoc,DonVi,SoLuong,DonGia,CachDung) VALUES (?,?,?,?,?,?,?)');foreach($clean as $mid=>$v){$m=$meds[$mid];$q->execute([$rid,$mid,$m['TenThuoc'],$m['DonVi'],$v[0],$m['DonGia'],$v[1]]);}
        $record=clinic_one($pdo,'SELECT HoSoID FROM HoSoKham WHERE LichHenID=? ORDER BY HoSoID LIMIT 1',[$id]);
        if($record)$pdo->prepare('UPDATE HoSoKham SET TrieuChung=?,ChanDoan=?,HuongDieuTri=? WHERE HoSoID=?')->execute([$symptoms,$diagnosis,$treatment,$record['HoSoID']]);
        else $pdo->prepare('INSERT INTO HoSoKham (LichHenID,TrieuChung,ChanDoan,HuongDieuTri) VALUES (?,?,?,?)')->execute([$id,$symptoms,$diagnosis,$treatment]);
        $pdo->prepare("UPDATE LichHen SET TrangThai='Da kham' WHERE LichHenID=?")->execute([$id]);$pdo->prepare("UPDATE HangDoi SET TrangThai='Hoàn thành' WHERE LichHenID=?")->execute([$id]);
        $pdo->prepare('INSERT INTO ThongBao (UserID,NoiDung) VALUES (?,?)')->execute([$a['BenhNhanID'],'Đã lưu kết quả khám và đơn thuốc cho lịch #'.$id.'.']);
        $pdo->prepare("UPDATE TiepNhan SET TrangThai='Hoàn thành' WHERE LichHenID=?")->execute([$id]);pro_audit($pdo,$user,$action,(string)$id);$pdo->commit();respond(['success'=>true,'message'=>'Đã lưu hồ sơ và đơn thuốc.']);
    }
    if(in_array($action,['clinical_pay','clinical_dispense'],true)){
        pro_role($user,$action==='clinical_pay'?['QuanTri','TiepTan']:['QuanTri','DuocSi']);$id=clinic_int($input['id']??null,1,2147483647);
        $method=$input['method']??'';if($action==='clinical_pay'&&!in_array($method,['Tiền mặt','Chuyển khoản'],true))fail('Chọn phương thức thanh toán.');
        $pdo->beginTransaction();$a=clinic_access($pdo,$user,$id,true);if($a['TrangThai']!=='Da kham')clinic_abort($pdo,'Lịch chưa hoàn thành khám.');
        $rx=clinic_one($pdo,'SELECT * FROM DonThuoc WHERE LichHenID=?',[$id]);if(!$rx)clinic_abort($pdo,'Chưa có hồ sơ khám và đơn thuốc.');$rid=$rx['DonThuocID'];
        $receipt=clinic_one($pdo,'SELECT * FROM HoaDon WHERE DonThuocID=?',[$rid]);
        $items=clinic_rows($pdo,'SELECT * FROM ChiTietDonThuoc WHERE DonThuocID=? ORDER BY ThuocID',[$rid]);
        if($action==='clinical_pay'){
            if($receipt)clinic_abort($pdo,'Lịch đã thanh toán, không thu lại.',409);
            // Khoá tồn kho theo thứ tự ID; không cho thu tiền nếu thiếu lượng chưa được giữ chỗ.
            foreach($items as $item){$q=$pdo->prepare('UPDATE Thuoc SET GiuCho=GiuCho+? WHERE ThuocID=? AND TonKho>=GiuCho+?');$q->execute([$item['SoLuong'],$item['ThuocID'],$item['SoLuong']]);if(!$q->rowCount())clinic_abort($pdo,'Không đủ tồn khả dụng: '.$item['TenThuoc'],409);}
            $pdo->prepare('INSERT INTO HoaDon (DonThuocID,TienKham,TienThuoc,TongTien,PhuongThuc,NguoiThuID) SELECT d.DonThuocID,d.TienKham,COALESCE(SUM(ct.SoLuong*ct.DonGia),0),d.TienKham+COALESCE(SUM(ct.SoLuong*ct.DonGia),0),?,? FROM DonThuoc d LEFT JOIN ChiTietDonThuoc ct ON ct.DonThuocID=d.DonThuocID WHERE d.DonThuocID=? GROUP BY d.DonThuocID,d.TienKham')->execute([$method,$user['id'],$rid]);
            $message='Đã xác nhận thanh toán. Có thể in biên lai.';
        }else{
            if(!$receipt||clinic_one($pdo,'SELECT HoaDonID FROM HoanTien WHERE HoaDonID=?',[$receipt['HoaDonID']]))clinic_abort($pdo,'Cần thanh toán hợp lệ trước khi cấp thuốc.',409);if(!$items)clinic_abort($pdo,'Đơn không có thuốc.');
            if(clinic_one($pdo,'SELECT PhieuXuatID FROM PhieuXuatThuoc WHERE DonThuocID=?',[$rid]))clinic_abort($pdo,'Đơn đã được cấp thuốc.',409);
            foreach($items as $item){$q=$pdo->prepare('UPDATE Thuoc SET TonKho=TonKho-?,GiuCho=GiuCho-? WHERE ThuocID=? AND TonKho>=? AND GiuCho>=?');$q->execute([$item['SoLuong'],$item['SoLuong'],$item['ThuocID'],$item['SoLuong'],$item['SoLuong']]);if(!$q->rowCount())clinic_abort($pdo,'Không đủ tồn kho: '.$item['TenThuoc'],409);pro_ledger($pdo,$user,(int)$item['ThuocID'],'XUAT',-(int)$item['SoLuong'],'Đơn #'.$rid);}
            $pdo->prepare('INSERT INTO PhieuXuatThuoc (DonThuocID,NguoiCapID) VALUES (?,?)')->execute([$rid,$user['id']]);$message='Đã cấp thuốc và trừ tồn kho.';
        }
        $pdo->prepare('INSERT INTO ThongBao (UserID,NoiDung) VALUES (?,?)')->execute([$a['BenhNhanID'],'Lịch #'.$id.': '.$message]);pro_audit($pdo,$user,$action,(string)$id);$pdo->commit();respond(['success'=>true,'message'=>$message]);
    }
}

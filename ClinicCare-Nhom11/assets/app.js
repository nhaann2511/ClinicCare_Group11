const pageNames={profiles:'Hồ sơ bệnh nhân',queuepro:'Tiếp nhận & hàng đợi',servicepro:'Dịch vụ',ledger:'Nhật ký kho',report:'Báo cáo thu tiền',schedules:'Lịch làm việc',audit:'Nhật ký nghiệp vụ',clinical:'Đơn thuốc & biên lai',medicines:'Kho thuốc',dashboard:'Tổng quan',patients:'Bệnh nhân',doctors:'Bác sĩ',appointments:'Lịch hẹn',booking:'Đặt lịch khám',specialties:'Chuyên khoa',services:'Dịch vụ',queue:'Hàng đợi',records:'Hồ sơ khám',notifications:'Thông báo'};
const content=document.getElementById('pageContent');let currentPage='dashboard';let currentRows=[];let currentUser=null;
const statusLabel=s=>({'Chua kham':'Chưa khám','Da kham':'Đã khám','Da huy':'Đã hủy','Cho xac nhan':'Chưa khám','Da xac nhan':'Chưa khám','Dang kham':'Đang khám','Hoan thanh':'Đã khám'}[s]||s||'—');
const dateLabel=s=>String(s||'').split('-').reverse().join('/');
const timeLabel=s=>String(s||'').slice(0,5);
const money=n=>new Intl.NumberFormat('vi-VN').format(Number(n||0))+' đ';
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function toast(msg){const t=document.getElementById('toast');t.textContent=msg;t.classList.add('show');setTimeout(()=>t.classList.remove('show'),2800)}
async function requestData(action, data, query='') {
 try {
  const url=`api.php?action=${encodeURIComponent(action)}${query}`;
  const options={credentials:'same-origin',cache:'no-store'};
  if(data!==undefined){options.method='POST';options.headers={'Content-Type':'application/json'};options.body=JSON.stringify(data)}
  const response=await fetch(url,options);
  const raw=await response.text();
  let result;try{result=JSON.parse(raw)}catch{throw new Error('Máy chủ không trả về JSON hợp lệ. Kiểm tra WAMP, PHP và kết nối MySQL.')}
  return result;
 } catch(error){return {success:false,message:error.message||'Không kết nối được tới máy chủ.'}}
}
async function getData(action,query=''){return requestData(action,undefined,query)}
async function postData(action,data){return requestData(action,data)}
function toLocalISO(d=new Date()){return [d.getFullYear(),String(d.getMonth()+1).padStart(2,'0'),String(d.getDate()).padStart(2,'0')].join('-')}
function allowedPage(page){if(!currentUser)return false;
 if(currentUser.role==='DuocSi')return ['clinical','medicines','ledger','notifications'].includes(page);
 if(['dashboard','appointments','notifications','clinical'].includes(page))return true;
 if(page==='profiles')return ['QuanTri','TiepTan','BenhNhan'].includes(currentUser.role);
 if(page==='queuepro'||page==='servicepro')return ['QuanTri','TiepTan','BacSi'].includes(currentUser.role);
 if(page==='ledger'||page==='audit')return currentUser.role==='QuanTri';
 if(['report','schedules'].includes(page))return ['QuanTri','TiepTan'].includes(currentUser.role);
 if(page==='booking')return currentUser.role==='BenhNhan';
 return ['QuanTri','TiepTan'].includes(currentUser.role) && ['patients','doctors','medicines'].includes(page);
}

function renderAuth(mode='login'){
 const root=document.getElementById('authScreen');document.getElementById('appShell').style.display='none';root.style.display='grid';document.getElementById('chatLauncher').style.display='none';document.getElementById('chatPanel').classList.remove('open');
 const isRegister=mode==='register';
 root.innerHTML=`<div class="auth-card"><div class="auth-brand"><div class="brand-mark">+</div><div><strong>ClinicCare</strong><small>QUẢN LÝ PHÒNG KHÁM</small></div></div><div class="auth-heading"><span class="auth-kicker">CHĂM SÓC SỨC KHỎE</span><h1>${isRegister?'Tạo tài khoản':'Chào mừng trở lại'}</h1><p>${isRegister?'Đăng ký tài khoản bệnh nhân để đặt lịch khám.':'Đăng nhập để tiếp tục sử dụng hệ thống phòng khám.'}</p></div><form id="authForm" class="auth-form">${isRegister?`<label>Họ và tên<input name="name" placeholder="Nguyễn Văn An" required></label>`:''}<label>Email<input name="email" type="email" placeholder="email@example.com" required></label>${isRegister?`<label>Số điện thoại<input name="phone" placeholder="09xxxxxxxx"></label>`:''}<label>Mật khẩu<input name="password" type="password" minlength="6" placeholder="Ít nhất 6 ký tự" required></label>${isRegister?`<label>Nhập lại mật khẩu<input name="confirm" type="password" minlength="6" required></label>`:''}<button class="primary-btn auth-submit" type="submit">${isRegister?'Đăng ký':'Đăng nhập'}</button></form><div class="auth-switch">${isRegister?'Đã có tài khoản?':'Chưa có tài khoản?'} <button id="authSwitch">${isRegister?'Đăng nhập':'Đăng ký ngay'}</button></div><div class="demo-login"><b>Tài khoản mẫu trưởng phòng khám</b><span>Email: nhan@gmail.com</span><span>Mật khẩu: demo123</span></div></div>`;
 document.getElementById('authSwitch').onclick=()=>renderAuth(isRegister?'login':'register');
 document.getElementById('authForm').onsubmit=async e=>{e.preventDefault();const d=Object.fromEntries(new FormData(e.target));if(isRegister&&d.password!==d.confirm){toast('Mật khẩu nhập lại không khớp.');return}delete d.confirm;const submit=e.target.querySelector('[type=submit]');submit.disabled=true;const r=await postData(isRegister?'register':'login',d);submit.disabled=false;if(!r.success){toast(r.message);return}currentUser=r.user;showApp();toast(r.message)};
}
function showApp(){document.getElementById('chatLauncher').style.display='block';document.getElementById('authScreen').style.display='none';document.getElementById('appShell').style.display='flex';const admin=['QuanTri','TiepTan'].includes(currentUser.role);const patient=currentUser.role==='BenhNhan';document.querySelectorAll('.admin-only').forEach(el=>el.style.display=admin?'':'none');document.querySelectorAll('.patient-only').forEach(el=>el.style.display=patient?'':'none');document.querySelectorAll('.nav-item[data-page]').forEach(el=>el.style.display=allowedPage(el.dataset.page)?'':'none');document.getElementById('sideName').textContent=currentUser.name;document.getElementById('sideRole').textContent=currentUser.role==='QuanTri'?'Trưởng phòng khám':currentUser.role==='TiepTan'?'Tiếp tân':currentUser.role==='BacSi'?'Bác sĩ':currentUser.role==='DuocSi'?'Dược sĩ':'Bệnh nhân';document.getElementById('sideAvatar').textContent=(currentUser.name||'U').slice(0,1).toUpperCase();document.getElementById('topAvatar').textContent=(currentUser.name||'U').slice(0,1).toUpperCase();document.getElementById('todayText').textContent=new Intl.DateTimeFormat('vi-VN',{weekday:'long',day:'2-digit',month:'2-digit',year:'numeric'}).format(new Date());setPage(currentUser.role==='DuocSi'?'clinical':'dashboard')}
async function init(){const r=await getData('auth_status');if(r.success&&r.user){currentUser=r.user;showApp()}else renderAuth()}
function setPage(page){if(!allowedPage(page)){toast('Tài khoản này không có quyền mở mục đó.');return;}currentPage=page;document.querySelectorAll('.nav-item').forEach(b=>b.classList.toggle('active',b.dataset.page===page));document.getElementById('pageTitle').textContent=pageNames[page];document.getElementById('breadcrumbTitle').textContent=pageNames[page];document.getElementById('sidebar').classList.remove('open');renderPage(page)}
function statCard(label,value,icon,kind,foot){return `<div class="stat-card"><div class="stat-top">${label}<span class="stat-icon ${kind}">${icon}</span></div><div class="stat-number">${value}</div><div class="stat-foot">${foot}</div></div>`}
async function renderDashboard(){content.innerHTML='<div class="loading-card">Đang tải dữ liệu...</div>';const res=await getData('dashboard');if(currentPage!=='dashboard')return;if(!res.success){content.innerHTML=`<div class="notice">${esc(res.message)}</div>`;return}const admin=['QuanTri','TiepTan'].includes(currentUser.role);const doctor=currentUser.role==='BacSi';const c=res.counts||{};const rows=res.appointments||[];content.innerHTML=admin?`<div class="welcome-row"><div><h2>Xin chào, ${esc(currentUser.name)} 👋</h2><p>Dưới đây là tình hình hoạt động của phòng khám.</p></div><button class="primary-btn" id="quickAppointment">＋ Tạo lịch hẹn</button></div><div class="stats-grid">${statCard('Tổng bệnh nhân',c.patients||0,'♙','','Đang quản lý')}${statCard('Bác sĩ',c.doctors||0,'⚕','green','Đội ngũ bác sĩ')}${statCard('Lịch hẹn',c.appointments||0,'▣','orange','Tổng lịch hẹn')}${statCard('Chưa khám',c.unexamined||0,'▤','purple','Lịch đang chờ khám')}</div>`:`<div class="welcome-row"><div><h2>Xin chào, ${esc(currentUser.name)} 👋</h2><p>${doctor?'Theo dõi lịch khám được phân công cho bạn.':'Đặt lịch khám và theo dõi lịch hẹn của bạn tại đây.'}</p></div><button class="primary-btn" id="quickAppointment">${doctor?'Xem lịch hẹn':'＋ Đặt lịch khám'}</button></div><div class="stats-grid">${statCard('Lịch khám của tôi',c.appointments??rows.length,'▣','','Lịch hẹn gần đây')}</div>`;content.innerHTML+=`<div class="panel"><div class="panel-heading"><h3>${admin?'Lịch hẹn gần đây':'Lịch khám gần đây'}</h3><span>${rows.length} lịch</span></div><div class="appointment-list">${rows.length?rows.map(a=>`<div class="appointment-row"><div class="date-box"><b>${esc(String(a.NgayHen).slice(8,10))}</b><small>${esc(String(a.NgayHen).slice(5,7))}/${esc(String(a.NgayHen).slice(0,4))}</small></div><div><strong>${esc((admin||doctor)?a.BenhNhan:a.BacSi)}</strong><small>${esc(a.GioHen)}</small></div><span class="status">${esc(statusLabel(a.TrangThai))}</span></div>`).join(''):'<div class="empty-state">Chưa có lịch hẹn.</div>'}</div></div>`;document.getElementById('quickAppointment').onclick=()=>setPage((admin||doctor)?'appointments':'booking')}
const configs={patients:{title:'Danh sách bệnh nhân',cols:[['id','Mã'],['name','Họ và tên'],['email','Email'],['phone','Số điện thoại'],['role','Vai trò']],add:'Thêm bệnh nhân'},doctors:{title:'Danh sách bác sĩ',cols:[['id','Mã'],['name','Họ và tên'],['email','Email'],['phone','Số điện thoại'],['specialty','Chuyên khoa'],['room','Phòng khám']]},appointments:{title:'Lịch hẹn',cols:[['id','Mã lịch'],['patient','Bệnh nhân'],['doctor','Bác sĩ'],['date','Ngày hẹn'],['time','Giờ hẹn'],['room','Phòng khám'],['status','Trạng thái']]},specialties:{title:'Danh mục chuyên khoa',cols:[['id','Mã'],['name','Tên chuyên khoa'],['description','Mô tả']]},services:{title:'Danh mục dịch vụ',cols:[['id','Mã'],['name','Tên dịch vụ'],['price','Giá dịch vụ']]},queue:{title:'Danh sách hàng đợi',cols:[['id','Mã'],['number','Số thứ tự'],['patient','Bệnh nhân'],['status','Trạng thái']]},records:{title:'Hồ sơ khám bệnh',cols:[['id','Mã hồ sơ'],['patient','Bệnh nhân'],['symptoms','Triệu chứng'],['diagnosis','Chẩn đoán'],['treatment','Hướng điều trị']]},notifications:{title:'Thông báo hệ thống',cols:[['id','Mã'],['user','Người nhận'],['content','Nội dung'],['created','Thời gian']]}};
async function renderTable(page){
 const cfg=configs[page];content.innerHTML='<div class="loading-card">Đang tải dữ liệu...</div>';
 const res=await getData(page);if(!res.success){content.innerHTML=`<div class="notice">${esc(res.message)}</div>`;return}
 if(currentPage!==page)return;
 currentRows=res.data||[];
 const staff=['QuanTri','TiepTan'].includes(currentUser.role);
 const doctor=currentUser.role==='BacSi';
 const canUpdate=false;
 const hasTicket=page==='appointments';
 const title=page==='appointments'?(doctor?'Lịch khám được phân công':staff?'Tất cả lịch hẹn':'Lịch hẹn của tôi'):cfg.title;
 content.innerHTML=`<div class="welcome-row"><div><h2>${title}</h2><p>Dữ liệu được lấy từ cơ sở dữ liệu phòng khám.</p></div><div class="toolbar-right">${cfg.add?`<button class="primary-btn" id="addButton">＋ ${cfg.add}</button>`:''}${page==='appointments'&&staff?'<button class="primary-btn" id="addAppointmentButton">＋ Tạo lịch hẹn</button>':''}</div></div>
 <div class="table-card"><div class="table-toolbar"><h3>${title} <span class="pill">${currentRows.length} bản ghi</span></h3><input class="search-input" id="tableSearch" placeholder="Tìm kiếm..."></div>
 <div class="table-wrap"><table><thead><tr>${cfg.cols.map(c=>`<th>${c[1]}</th>`).join('')}${canUpdate?'<th>Cập nhật</th>':''}${hasTicket?'<th>Phiếu hẹn</th>':''}</tr></thead><tbody id="tableBody"></tbody></table></div></div>`;
 const body=document.getElementById('tableBody');
 const repaint=(rows)=>{body.innerHTML=tableRows(rows,cfg.cols,canUpdate,hasTicket)};
 repaint(currentRows);
 document.getElementById('tableSearch').oninput=e=>{const q=e.target.value.trim().toLocaleLowerCase('vi-VN');repaint(currentRows.filter(row=>Object.values(row).some(v=>String(v??'').toLocaleLowerCase('vi-VN').includes(q))||statusLabel(row.status).toLocaleLowerCase('vi-VN').includes(q)))};
 body.onchange=async e=>{
  const sel=e.target.closest('select[data-appointment-id]');if(!sel)return;
  if(!sel.value)return;const id=Number(sel.dataset.appointmentId);sel.disabled=true;
  const r=await postData('update_appointment_status',{id,status:sel.value});toast(r.message||'Có lỗi cập nhật lịch khám.');
  if(currentPage==='appointments')renderTable('appointments');
 };
 body.onclick=async e=>{const cancel=e.target.closest('[data-cancel-id]');if(cancel){if(confirm('Hủy lịch khám này?')){const r=await postData('pro_cancel',{id:Number(cancel.dataset.cancelId)});toast(r.message);if(r.success)renderPage(currentPage)}return}const c=e.target.closest('[data-clinic-id]');if(c){openClinical(Number(c.dataset.clinicId));return}const b=e.target.closest('[data-ticket-id]');if(!b)return;b.disabled=true;const r=await getData('appointment_ticket','&id='+encodeURIComponent(b.dataset.ticketId));b.disabled=false;if(r.success)showTicket(r.ticket);else toast(r.message);};
 const add=document.getElementById('addButton');if(add)add.onclick=openPatientModal;
 const addAppointment=document.getElementById('addAppointmentButton');if(addAppointment)addAppointment.onclick=openAppointmentModal;
}
function tableRows(rows,cols,canUpdate=false,hasTicket=false){
 const width=cols.length+(canUpdate?1:0)+(hasTicket?1:0);
 if(!rows.length)return `<tr><td colspan="${width}" class="empty-state">Chưa có dữ liệu</td></tr>`;
 return rows.map(r=>{
  let line=`<tr>${cols.map(([key])=>`<td>${key==='price'?money(r[key]):key==='date'?esc(dateLabel(r[key])):key==='time'?esc(timeLabel(r[key])):key==='status'?`<span class="status ${statusLabel(r[key])==='Đã khám'?'done':statusLabel(r[key])==='Đã hủy'?'cancel':''}">${esc(statusLabel(r[key]))}</span>`:esc(r[key]??'—')}</td>`).join('')}`;
  if(canUpdate){
   if(statusLabel(r.status)==='Đã hủy')line+='<td>—</td>';
   else line+=`<td><select class="form-control" aria-label="Cập nhật lịch ${Number(r.id)}" data-appointment-id="${Number(r.id)}">${['Chua kham','Da kham'].map(st=>`<option value="${st}" ${statusLabel(st)===statusLabel(r.status)?'selected':''}>${statusLabel(st)}</option>`).join('')}</select></td>`;
  }
  if(hasTicket)line+=`<td><button class="secondary-btn ticket-btn" data-ticket-id="${Number(r.id)}">Xem phiếu</button> <button class="action-link" data-clinic-id="${Number(r.id)}">Đơn / Biên lai</button>${currentUser.role==='BenhNhan'&&['Chua kham','Cho xac nhan','Da xac nhan'].includes(r.status)?` <button class="danger-btn" data-cancel-id="${Number(r.id)}">Hủy lịch</button>`:''}</td>`;
  return line+'</tr>';
 }).join('');
}
function showTicket(t){
 if(!t)return;
 document.querySelector('.ticket-backdrop')?.remove();
 const backdrop=document.createElement('div');backdrop.className='modal-backdrop ticket-backdrop';
 const fields=[['Bệnh nhân',t.patient],['Bác sĩ',t.doctor],['Chuyên khoa',t.specialty],['Phòng khám',t.room],['Ngày khám',dateLabel(t.date)],['Giờ khám',timeLabel(t.time)],['Trạng thái',statusLabel(t.status)]];
 backdrop.innerHTML=`<div class="modal ticket-modal" role="dialog" aria-modal="true" aria-label="Phiếu lịch hẹn"><div class="ticket-paper"><div class="ticket-brand"><span class="brand-mark">+</span><div><strong>ClinicCare</strong><small>QUẢN LÝ PHÒNG KHÁM</small></div></div><h2>PHIẾU LỊCH HẸN</h2><p class="ticket-code">Mã phiếu: LH${String(t.id).padStart(5,'0')}</p><div class="ticket-details">${fields.map(([k,v])=>`<div><span>${esc(k)}</span><strong>${esc(v||'—')}</strong></div>`).join('')}</div><p class="ticket-note">Vui lòng đến trước giờ hẹn 10–15 phút và mang theo phiếu này.</p></div><div class="modal-foot ticket-actions"><button class="secondary-btn" type="button" data-close-ticket>Đóng</button><button class="primary-btn" type="button" data-print-ticket>In phiếu / Lưu PDF</button></div></div>`;
 document.body.appendChild(backdrop);backdrop.querySelector('[data-close-ticket]').onclick=()=>backdrop.remove();backdrop.querySelector('[data-print-ticket]').onclick=()=>window.print();backdrop.onclick=e=>{if(e.target===backdrop)backdrop.remove()};
}

function renderPage(page){if(page==='dashboard')renderDashboard();else if(page==='booking')renderBooking();else if(page==='clinical')renderClinical();else if(page==='medicines')renderStockPro();else if(page==='profiles')renderProfiles();else if(page==='queuepro')renderQueuePro();else if(page==='servicepro')renderServicesPro();else if(page==='ledger')renderLedger();else if(page==='report')renderReport();else if(page==='schedules')renderSchedules();else if(page==='audit')renderAudit();else renderTable(page)}
function modal(title,fields,onSave){const backdrop=document.createElement('div');backdrop.className='modal-backdrop';backdrop.innerHTML=`<div class="modal"><div class="modal-head"><h3>${title}</h3><button type="button" class="modal-close">×</button></div><form id="modalForm"><div class="modal-body">${fields}</div><div class="modal-foot"><button type="button" class="secondary-btn modal-close">Hủy</button><button class="primary-btn" type="submit">Lưu thông tin</button></div></form></div>`;document.body.appendChild(backdrop);backdrop.querySelectorAll('.modal-close').forEach(b=>b.onclick=()=>backdrop.remove());backdrop.onclick=e=>{if(e.target===backdrop)backdrop.remove()};backdrop.querySelector('form').onsubmit=async e=>{e.preventDefault();const save=e.target.querySelector('[type=submit]');save.disabled=true;const result=await onSave(Object.fromEntries(new FormData(e.target)));save.disabled=false;if(result.success){backdrop.remove();toast(result.message);renderPage(currentPage);if(result.ticket)showTicket(result.ticket)}else toast(result.message||'Có lỗi xảy ra')}}
function appointmentFields(doctors){return `<div class="field full"><label>Bác sĩ *</label><select class="form-control" name="doctor_id" required><option value="">Chọn bác sĩ</option>${doctors.map(d=>`<option value="${Number(d.id)}">${esc(d.name)} - ${esc(d.room||'Chưa phân phòng')}</option>`).join('')}</select></div><div class="field full"><div class="notice" data-schedule-hint>Chọn bác sĩ để xem lịch làm việc.</div></div><div class="field"><label>Ngày khám *</label><input class="form-control" type="date" name="date" min="${toLocalISO()}" required></div><div class="field"><label>Giờ khám *</label><input class="form-control" type="time" name="time" required></div><div class="field full"><label>Lý do khám</label><textarea class="form-control" name="reason" maxlength="1000"></textarea></div>`;}
function bindModalSchedule(){const form=document.getElementById('modalForm');const select=form.elements.doctor_id;const hint=form.querySelector('[data-schedule-hint]');select.onchange=async()=>{const id=select.value;hint.textContent=id?'Đang tải lịch làm việc...':'Chọn bác sĩ để xem lịch làm việc.';if(!id)return;const r=await getData('doctor_schedule','&doctor_id='+encodeURIComponent(id));if(select.value!==id)return;hint.textContent=r.success?(r.data.length?'Lịch làm việc: '+r.data.slice(0,6).map(x=>dateLabel(x.date)+' ('+x.start_time+'–'+x.end_time+')').join('; '):'Bác sĩ chưa có lịch làm việc.'):(r.message||'Không tải được lịch.');};}
async function openPatientModal(){const d=await getData('options');if(!d.success){toast(d.message);return}modal('Thêm bệnh nhân & đặt lịch',`<div class="field full"><label>Họ và tên *</label><input class="form-control" name="name" maxlength="100" required></div><div class="field"><label>Email *</label><input class="form-control" type="email" name="email" maxlength="100" required></div><div class="field"><label>Số điện thoại</label><input class="form-control" name="phone" maxlength="15"></div>${appointmentFields(d.doctors)}`,data=>postData('add_patient',data));bindModalSchedule();}
async function openAppointmentModal(){
 const [p,d]=await Promise.all([getData('patient_options'),getData('options')]);
 if(!p.success||!d.success){toast('Không tải được dữ liệu bệnh nhân/bác sĩ.');return}
 modal('Tạo lịch hẹn',`<div class="field full"><label>Bệnh nhân *</label><select class="form-control" name="patient_id" required><option value="">Chọn bệnh nhân</option>${p.data.map(x=>`<option value="${Number(x.id)}">${esc(x.name)}</option>`).join('')}</select></div>${appointmentFields(d.doctors)}`,data=>postData('add_appointment',data));bindModalSchedule();
}
async function renderBooking() {
    const res = await getData('options');
    if(currentPage!=='booking')return;

    if (!res.success) {
        content.innerHTML = `<div class="notice">${esc(res.message)}</div>`;
        return;
    }

    const doctors = res.doctors || [];
    const specialties = res.specialties || [];

    content.innerHTML = `
        <div class="welcome-row">
            <div>
                <h2>Đặt lịch khám</h2>
                <p>Vui lòng nhập thông tin để đăng ký lịch khám.</p>
            </div>
        </div>

        <div class="panel booking-panel">
            <form id="bookingForm" class="booking-form">

                <div class="field full">
                    <label>Chuyên khoa *</label>
                    <select class="form-control" id="specialtySelect" required>
                        <option value="">-- Chọn chuyên khoa --</option>
                        ${specialties.map(s => `
                            <option value="${Number(s.id)}">${esc(s.name)}</option>
                        `).join('')}
                    </select>
                </div>

                <div class="field full">
                    <label>Bác sĩ *</label>
                    <select class="form-control" name="doctor_id" id="doctorSelect" required>
                        <option value="">-- Chọn bác sĩ --</option>
                        ${doctors.map(d => `
                            <option value="${Number(d.id)}" data-specialty="${Number(d.specialty_id)}">
                                ${esc(d.name)} - ${esc(d.specialty)} - ${esc(d.room)}
                            </option>
                        `).join('')}
                    </select>
                </div>

                <div class="field full"><div class="notice" id="scheduleHint">Chọn bác sĩ để xem ngày giờ làm việc có sẵn.</div></div>

                <div class="field">
                    <label>Ngày khám *</label>
                    <input class="form-control" type="date"
                        name="date"
                        min="${toLocalISO()}"
                        required>
                </div>

                <div class="field">
                    <label>Giờ khám *</label>
                    <input class="form-control" type="time" name="time" required>
                </div>

                <div class="field full">
                    <label>Lý do khám *</label>
                    <textarea class="form-control" name="reason"
                        rows="4" maxlength="1000"
                        placeholder="Nhập triệu chứng hoặc lý do khám..."
                        required></textarea>
                </div>

                <div class="field full">
                    <button class="primary-btn" type="submit">
                        Đặt lịch khám
                    </button>
                </div>

            </form>
        </div>
    `;

    const specialtySelect = document.getElementById('specialtySelect');
    const doctorSelect = document.getElementById('doctorSelect');

    specialtySelect.onchange = function () {
        const specialtyId = this.value;

        doctorSelect.innerHTML = '<option value="">-- Chọn bác sĩ --</option>';
        document.getElementById('scheduleHint').textContent='Chọn bác sĩ để xem ngày giờ làm việc có sẵn.';

        const filteredDoctors = doctors.filter(d =>
            String(d.specialty_id) === String(specialtyId)
        );

        filteredDoctors.forEach(d => {
            const option = document.createElement('option');
            option.value = d.id;
            option.textContent = d.name + ' - ' + d.specialty + ' - ' + d.room;
            doctorSelect.appendChild(option);
        });
    };

    doctorSelect.onchange=async()=>{
        const hint=document.getElementById('scheduleHint');
        if(!doctorSelect.value){hint.textContent='Chọn bác sĩ để xem ngày giờ làm việc có sẵn.';return}
        hint.textContent='Đang tải lịch làm việc...';
        const id=doctorSelect.value;
        const schedule=await getData('doctor_schedule','&doctor_id='+encodeURIComponent(id));
        if(doctorSelect.value!==id)return;
        hint.textContent=schedule.success?(schedule.data?.length?'Lịch làm việc sắp tới: '+schedule.data.slice(0,6).map(x=>x.date+' ('+x.start_time+'–'+x.end_time+')').join('; ')+'. Nếu không đặt được, hãy chọn giờ khác.':'Bác sĩ chưa có lịch làm việc sắp tới.'):(schedule.message||'Không tải được lịch làm việc.');
    };

    document.getElementById('bookingForm').onsubmit = async function (e) {
        e.preventDefault();

        const data = Object.fromEntries(new FormData(e.target));

        const submit=e.target.querySelector('[type=submit]');submit.disabled=true;
        const result = await postData('book_appointment', data);submit.disabled=false;

        toast(result.message);

        if (result.success) {
            setPage('appointments');
            showTicket(result.ticket);
        }
    };
}

document.querySelectorAll('.nav-item').forEach(b=>b.addEventListener('click',()=>setPage(b.dataset.page)));document.querySelectorAll('[data-page-link]').forEach(b=>b.addEventListener('click',()=>setPage(b.dataset.pageLink)));document.getElementById('menuButton').onclick=()=>document.getElementById('sidebar').classList.toggle('open');document.getElementById('logoutButton').onclick=async()=>{const r=await postData('logout',{});if(!r.success){toast(r.message);return}currentUser=null;renderAuth('login')};init().catch(()=>renderAuth());

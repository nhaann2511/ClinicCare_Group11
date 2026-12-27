// Chatbox frontend: gui tin nhan den save_chat.php va hien thi ket qua.
document.addEventListener('DOMContentLoaded', function () {
  const launcher = document.getElementById('chatLauncher');
  const panel = document.getElementById('chatPanel');
  const close = document.getElementById('chatClose');
  const form = document.getElementById('chatForm');
  const input = document.getElementById('chatInput');
  const messages = document.getElementById('chatMessages');
  if (!launcher || !panel || !form) return;
  launcher.addEventListener('click', () => panel.classList.toggle('open'));
  close.addEventListener('click', () => panel.classList.remove('open'));
  function addMessage(text, type) {
    const div = document.createElement('div'); div.className = 'chat-bubble ' + type; div.textContent = text; messages.appendChild(div); messages.scrollTop = messages.scrollHeight;
  }
  form.addEventListener('submit', async function (event) {
    event.preventDefault(); const message = input.value.trim(); if (!message) return;
    addMessage(message, 'user'); input.value = '';
    try {
      const response = await fetch('save_chat.php', { method:'POST', headers:{'Content-Type':'application/json'}, credentials:'same-origin', body:JSON.stringify({message}) });
      const result = await response.json();
      if (result.success) addMessage('Đã lưu tin nhắn. Bộ phận phòng khám sẽ tiếp nhận yêu cầu của bạn.', 'bot');
      else addMessage(result.message || 'Không lưu được tin nhắn. Kiểm tra kết nối database.', 'bot');
    } catch (error) { addMessage('Không kết nối được máy chủ. Hãy kiểm tra WAMP.', 'bot'); }
  });
});

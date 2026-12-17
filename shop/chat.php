<?php
require_once __DIR__ . '/config.php';

$user = require_login();
$page_title = 'แชทกับร้านค้า – ' . SHOP_NAME;
require __DIR__ . '/includes/header.php';
?>
<style>
  .chat-box{height:55vh;overflow-y:auto;background:#f4f6fa;border-radius:10px;padding:1rem}
  .chat-msg{display:flex;flex-direction:column;margin-bottom:.75rem;max-width:80%}
  .chat-msg.me{margin-left:auto;align-items:flex-end}
  .chat-msg.them{margin-right:auto;align-items:flex-start}
  .chat-bubble{padding:.5rem .8rem;border-radius:14px;white-space:pre-wrap;word-break:break-word}
  .chat-msg.me .chat-bubble{background:#1a56db;color:#fff;border-bottom-right-radius:4px}
  .chat-msg.them .chat-bubble{background:#fff;border:1px solid #e3e7ef;border-bottom-left-radius:4px}
  .chat-msg small{color:#8a94a8;font-size:.7rem;margin-top:2px}
</style>

<h1 class="h3 mb-3"><i class="bi bi-chat-dots me-2"></i>แชทกับร้านค้า</h1>
<div class="panel">
  <div id="chatBox" class="chat-box"></div>
  <form id="chatForm" class="d-flex gap-2 mt-3" autocomplete="off">
    <?= csrf_field() ?>
    <input class="form-control" name="body" id="chatInput" maxlength="2000" placeholder="พิมพ์ข้อความ..." required>
    <button class="btn btn-primary" type="submit"><i class="bi bi-send"></i></button>
  </form>
  <div class="form-text">ทีมงานจะตอบกลับในหน้านี้ (ข้อความอัปเดตอัตโนมัติ)</div>
</div>

<script>
(function () {
  var box = document.getElementById('chatBox'), form = document.getElementById('chatForm'),
      input = document.getElementById('chatInput'), last = 0, busy = false;

  function add(m) {
    var wrap = document.createElement('div');
    wrap.className = 'chat-msg ' + (m.sender === 'user' ? 'me' : 'them');
    var b = document.createElement('div'); b.className = 'chat-bubble'; b.textContent = m.body;
    var t = document.createElement('small');
    t.textContent = (m.sender === 'admin' ? 'ทีมงาน · ' : m.sender === 'ai' ? 'ผู้ช่วย AI · ' : '') + m.time;
    wrap.appendChild(b); wrap.appendChild(t); box.appendChild(wrap);
  }

  async function poll() {
    if (busy || document.hidden) return;
    busy = true;
    try {
      var r = await fetch('chat_api.php?after=' + last, {credentials: 'same-origin'});
      if (r.ok) {
        var j = await r.json();
        if (j.messages && j.messages.length) {
          var stick = box.scrollTop + box.clientHeight >= box.scrollHeight - 40 || last === 0;
          j.messages.forEach(function (m) { add(m); last = Math.max(last, m.id); });
          if (stick) box.scrollTop = box.scrollHeight;
        }
      }
    } catch (e) {}
    busy = false;
  }

  form.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    var fd = new FormData(form);
    if (!String(fd.get('body')).trim()) return;
    input.value = '';
    try { await fetch('chat_api.php', {method: 'POST', body: fd, credentials: 'same-origin'}); } catch (e) {}
    poll();
  });

  poll();
  setInterval(poll, 3000);
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>

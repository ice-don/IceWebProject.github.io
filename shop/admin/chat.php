<?php
require_once __DIR__ . '/_init.php';
$adm_title = 'แชทลูกค้า';
require __DIR__ . '/_header.php';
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
  .thread-list{max-height:70vh;overflow-y:auto}
  .thread-item{cursor:pointer}
</style>

<h1 class="h3 mb-3">แชทลูกค้า</h1>
<div class="row g-3">
  <div class="col-lg-4">
    <input type="search" id="threadSearch" class="form-control mb-2" placeholder="ค้นหาชื่อลูกค้า / ข้อความล่าสุด" aria-label="ค้นหา">
    <div class="panel p-0 overflow-hidden"><div id="threadList" class="list-group list-group-flush thread-list">
      <div class="p-3 text-muted small">ยังไม่มีการสนทนา</div>
    </div></div>
  </div>
  <div class="col-lg-8">
    <div class="panel">
      <h2 class="h6 fw-bold" id="chatTitle">เลือกการสนทนาทางซ้าย</h2>
      <div id="chatBox" class="chat-box"></div>
      <form id="chatForm" class="d-flex gap-2 mt-3" autocomplete="off">
        <input class="form-control" id="chatInput" maxlength="2000" placeholder="พิมพ์ข้อความตอบกลับ..." required disabled>
        <button class="btn btn-primary" id="chatSend" type="submit" disabled><i class="bi bi-send"></i></button>
      </form>
    </div>
  </div>
</div>

<script>
(function () {
  var CSRF = <?= json_encode(csrf_token()) ?>;
  var list = document.getElementById('threadList'), box = document.getElementById('chatBox'),
      title = document.getElementById('chatTitle'), form = document.getElementById('chatForm'),
      input = document.getElementById('chatInput'), sendBtn = document.getElementById('chatSend');
  var current = 0, last = 0, busy = false;

  async function loadThreads() {
    if (document.hidden) return;
    try {
      var r = await fetch('chat_api.php?threads=1', {credentials: 'same-origin'});
      if (!r.ok) return;
      var j = await r.json();
      list.textContent = '';
      if (!j.threads.length) {
        var e = document.createElement('div'); e.className = 'p-3 text-muted small'; e.textContent = 'ยังไม่มีการสนทนา'; list.appendChild(e);
      }
      j.threads.forEach(function (t) {
        var a = document.createElement('a');
        a.className = 'list-group-item list-group-item-action thread-item' + (t.id === current ? ' active' : '');
        var top = document.createElement('div'); top.className = 'd-flex justify-content-between';
        var n = document.createElement('strong'); n.textContent = t.name; top.appendChild(n);
        if (t.unread > 0 && t.id !== current) {
          var bd = document.createElement('span'); bd.className = 'badge bg-danger rounded-pill'; bd.textContent = t.unread; top.appendChild(bd);
        }
        var s = document.createElement('div'); s.className = 'small ' + (t.id === current ? '' : 'text-muted'); s.textContent = t.last;
        var tm = document.createElement('div'); tm.className = 'small ' + (t.id === current ? '' : 'text-muted'); tm.textContent = t.time;
        a.append(top, s, tm);
        a.addEventListener('click', function () { openThread(t.id, t.name); });
        list.appendChild(a);
      });
      filterThreads();
    } catch (e) {}
  }

  var search = document.getElementById('threadSearch');
  function filterThreads() {
    var q = search.value.trim().toLowerCase();
    list.querySelectorAll('.thread-item').forEach(function (a) {
      a.classList.toggle('d-none', a.textContent.toLowerCase().indexOf(q) === -1);
    });
  }
  search.addEventListener('input', filterThreads);

  function openThread(id, name) {
    current = id; last = 0; box.textContent = '';
    title.textContent = 'แชทกับ ' + name;
    input.disabled = false; sendBtn.disabled = false; input.focus();
    poll(); loadThreads();
  }

  function add(m) {
    var wrap = document.createElement('div');
    wrap.className = 'chat-msg ' + (m.sender === 'user' ? 'them' : 'me');   // admin's own messages on the right
    var b = document.createElement('div'); b.className = 'chat-bubble'; b.textContent = m.body;
    var t = document.createElement('small');
    t.textContent = (m.sender === 'ai' ? 'AI · ' : '') + m.time;
    wrap.append(b, t); box.appendChild(wrap);
  }

  async function poll() {
    if (!current || busy || document.hidden) return;
    busy = true;
    var forThread = current;
    try {
      var r = await fetch('chat_api.php?thread=' + current + '&after=' + last, {credentials: 'same-origin'});
      if (r.ok && forThread === current) {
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
    var body = input.value.trim();
    if (!current || !body) return;
    input.value = '';
    var fd = new FormData();
    fd.append('csrf', CSRF); fd.append('thread_id', current); fd.append('body', body);
    try { await fetch('chat_api.php', {method: 'POST', body: fd, credentials: 'same-origin'}); } catch (e) {}
    poll(); loadThreads();
  });

  loadThreads();
  setInterval(poll, 2500);
  setInterval(loadThreads, 5000);
})();
</script>
<?php require __DIR__ . '/_footer.php'; ?>

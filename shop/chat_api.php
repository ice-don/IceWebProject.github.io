<?php
/* chat_api.php – customer side JSON endpoint (GET = poll, POST = send) */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/chat_lib.php';

$user = current_user();
if ($user === null) {
    chat_json(['error' => 'login'], 401);
}
$uid = (int)$user['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!chat_csrf_ok()) {
        chat_json(['error' => 'csrf'], 400);
    }
    $body = trim((string)($_POST['body'] ?? ''));
    if ($body === '') {
        chat_json(['error' => 'empty'], 422);
    }
    $tid = chat_thread_for_user($uid);
    $id  = chat_add($tid, 'user', $uid, $body);

    $reply = chat_ai_reply($tid, $body);          // AI hook (returns null for now)
    if ($reply !== null && $reply !== '') {
        chat_add($tid, 'ai', null, $reply);
    }
    chat_json(['ok' => true, 'id' => $id]);
}

session_write_close();   // don't block other pages while polling
$tid   = chat_thread_for_user($uid);
$after = max(0, (int)($_GET['after'] ?? 0));
$msgs  = chat_fetch($tid, $after);
if ($msgs) {
    db_exec('UPDATE chat_threads SET user_unread=0 WHERE thread_id=?', 'i', [$tid]);
}
chat_json(['messages' => $msgs]);

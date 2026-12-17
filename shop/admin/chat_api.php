<?php
/* admin/chat_api.php – admin JSON endpoint
 *   GET  ?threads=1               -> conversation list
 *   GET  ?thread=ID&after=N       -> messages of one conversation (marks it read)
 *   POST thread_id, body, csrf    -> send a reply */
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/chat_lib.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!chat_csrf_ok()) {
        chat_json(['error' => 'csrf'], 400);
    }
    $tid  = (int)($_POST['thread_id'] ?? 0);
    $body = trim((string)($_POST['body'] ?? ''));
    if ($body === '' || !db_fetch_one('SELECT 1 FROM chat_threads WHERE thread_id=?', 'i', [$tid])) {
        chat_json(['error' => 'invalid'], 422);
    }
    $id = chat_add($tid, 'admin', (int)$admin['user_id'], $body);
    chat_json(['ok' => true, 'id' => $id]);
}

session_write_close();

if (isset($_GET['threads'])) {
    $rows = db_fetch_all(
        'SELECT t.thread_id, t.admin_unread, t.last_message_at, u.user_name, u.user_fullname,
                (SELECT m.body FROM chat_messages m WHERE m.thread_id=t.thread_id ORDER BY m.msg_id DESC LIMIT 1) AS last_body
         FROM chat_threads t JOIN shop_user u ON u.user_id=t.user_id
         HAVING last_body IS NOT NULL
         ORDER BY t.last_message_at DESC LIMIT 100'
    );
    chat_json(['threads' => array_map(fn($r) => [
        'id'     => (int)$r['thread_id'],
        'name'   => (string)($r['user_fullname'] ?: $r['user_name']),
        'last'   => mb_strimwidth((string)$r['last_body'], 0, 40, '…'),
        'unread' => (int)$r['admin_unread'],
        'time'   => date('d/m H:i', strtotime($r['last_message_at'])),
    ], $rows)]);
}

$tid   = (int)($_GET['thread'] ?? 0);
$after = max(0, (int)($_GET['after'] ?? 0));
if (!db_fetch_one('SELECT 1 FROM chat_threads WHERE thread_id=?', 'i', [$tid])) {
    chat_json(['messages' => []]);
}
$msgs = chat_fetch($tid, $after);
db_exec('UPDATE chat_threads SET admin_unread=0 WHERE thread_id=?', 'i', [$tid]);
chat_json(['messages' => $msgs]);

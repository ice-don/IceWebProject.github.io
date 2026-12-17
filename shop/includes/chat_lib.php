<?php
/* includes/chat_lib.php – live chat helpers (customer <-> admin, AI-ready) */

function chat_thread_for_user(int $userId): int
{
    db_exec('INSERT IGNORE INTO chat_threads (user_id) VALUES (?)', 'i', [$userId]);
    return (int)db_fetch_one('SELECT thread_id FROM chat_threads WHERE user_id=?', 'i', [$userId])['thread_id'];
}

/** $sender = 'user' | 'admin' | 'ai'. Returns the new message id. */
function chat_add(int $threadId, string $sender, ?int $senderId, string $body): int
{
    $body = mb_substr(trim($body), 0, 2000);
    db_exec(
        'INSERT INTO chat_messages (thread_id,sender,sender_id,body) VALUES (?,?,?,?)',
        'isis',
        [$threadId, $sender, $senderId, $body]
    );
    $mid = (int)db()->insert_id;
    if ($sender === 'user') {
        db_exec('UPDATE chat_threads SET last_message_at=NOW(), admin_unread=admin_unread+1 WHERE thread_id=?', 'i', [$threadId]);
    } else {
        db_exec('UPDATE chat_threads SET last_message_at=NOW(), user_unread=user_unread+1 WHERE thread_id=?', 'i', [$threadId]);
    }
    return $mid;
}

/** Messages newer than $afterId (first load: the latest 100). */
function chat_fetch(int $threadId, int $afterId): array
{
    if ($afterId <= 0) {
        $rows = db_fetch_all(
            'SELECT * FROM (SELECT msg_id,sender,body,created_at FROM chat_messages WHERE thread_id=? ORDER BY msg_id DESC LIMIT 100) t ORDER BY msg_id',
            'i',
            [$threadId]
        );
    } else {
        $rows = db_fetch_all(
            'SELECT msg_id,sender,body,created_at FROM chat_messages WHERE thread_id=? AND msg_id>? ORDER BY msg_id LIMIT 100',
            'ii',
            [$threadId, $afterId]
        );
    }
    return array_map(fn($r) => [
        'id'     => (int)$r['msg_id'],
        'sender' => $r['sender'],
        'body'   => $r['body'],
        'time'   => date('d/m H:i', strtotime($r['created_at'])),
    ], $rows);
}

function chat_json(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function chat_csrf_ok(): bool
{
    return hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''));
}

/**
 * AI HOOK – called after every customer message.
 * Return a reply string to have it posted as sender 'ai', or null for "no AI reply".
 * Later: load the last messages with chat_fetch(), call your AI API here, and
 * check chat_threads.ai_enabled so admins can switch the bot on/off per customer.
 */
function chat_ai_reply(int $threadId, string $userText): ?string
{
    return null;
}

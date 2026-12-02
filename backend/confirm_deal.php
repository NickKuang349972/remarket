<?php
// 買家確認面交約定：寫入一條系統訊息通知賣家
require __DIR__ . '/auth_common.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    respond('error', '只接受 POST 請求');
}

$conversationId = $_POST['conversation_id'] ?? '';

if (!is_numeric($conversationId)) {
    respond('error', '缺少對話編號');
}

try {
    $pdo = db();
    $user = require_user($pdo);
    $conversation = require_conversation($pdo, $conversationId, $user);

    if ($conversation['buyer'] !== $user['username']) {
        http_response_code(403);
        respond('error', '只有買家可以確認約定');
    }
    if ($conversation['deal_status'] !== 'reserved') {
        respond('error', '目前沒有待確認的面交約定');
    }

    $content = '買家已確認約定，請按時面交。';

    $pdo->beginTransaction();

    // 鎖住會話，避免連點同時寫入多條相同的系統訊息
    $lock = $pdo->prepare(
        "SELECT id FROM conversations WHERE id = :id FOR UPDATE"
    );
    $lock->execute([':id' => $conversationId]);

    $check = $pdo->prepare(
        "SELECT id FROM messages
         WHERE conversation_id = :conversation_id AND sender = '系統' AND content = :content
         LIMIT 1"
    );
    $check->execute([':conversation_id' => $conversationId, ':content' => $content]);

    if (!$check->fetch()) {
        $insert = $pdo->prepare(
            "INSERT INTO messages (conversation_id, product_id, sender, content)
             VALUES (:conversation_id, :product_id, '系統', :content)"
        );
        $insert->execute([
            ':conversation_id' => $conversationId,
            ':product_id'      => $conversation['product_id'],
            ':content'         => $content,
        ]);
    }

    $pdo->commit();

    respond('success', '已確認約定，已通知賣家');

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    respond('error', '資料庫錯誤：' . $e->getMessage());
}

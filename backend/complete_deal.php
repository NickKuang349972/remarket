<?php
// 賣家確認完成面交：會話 → completed，商品 → sold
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

    if ($conversation['seller'] !== $user['username']) {
        http_response_code(403);
        respond('error', '只有賣家可以完成交易');
    }
    if ($conversation['deal_status'] === 'completed') {
        respond('error', '這筆交易已經完成');
    }
    if ($conversation['deal_status'] !== 'reserved') {
        respond('error', '商品尚未預留，不能完成交易');
    }

    $pdo->beginTransaction();

    $lock = $pdo->prepare(
        "SELECT id, product_id, seller, deal_status
         FROM conversations
         WHERE id = :id
         FOR UPDATE"
    );
    $lock->execute([':id' => $conversationId]);
    $locked = $lock->fetch(PDO::FETCH_ASSOC);

    if (!$locked || $locked['seller'] !== $user['username']) {
        $pdo->rollBack();
        http_response_code(403);
        respond('error', '只有賣家可以完成交易');
    }
    if ($locked['deal_status'] !== 'reserved') {
        $pdo->rollBack();
        respond('error', '商品尚未預留，不能完成交易');
    }

    $pdo->prepare("UPDATE conversations SET deal_status = 'completed' WHERE id = :id")
        ->execute([':id' => $conversationId]);

    $pdo->prepare("UPDATE products SET status = 'sold' WHERE id = :id")
        ->execute([':id' => $locked['product_id']]);

    $msgStmt = $pdo->prepare(
        "INSERT INTO messages (conversation_id, product_id, sender, content)
         VALUES (:conversation_id, :product_id, '系統', :content)"
    );
    $msgStmt->execute([
        ':conversation_id' => $conversationId,
        ':product_id'      => $locked['product_id'],
        ':content'         => '賣家已確認完成面交，交易結束。',
    ]);

    $pdo->commit();

    respond('success', '交易已完成', ['deal_status' => 'completed']);

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    respond('error', '資料庫錯誤：' . $e->getMessage());
}

<?php
require __DIR__ . '/auth_common.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    respond('error', '只接受 POST 請求');
}

$conversationId = $_POST['conversation_id'] ?? '';
$amount = $_POST['amount'] ?? '';

if (!is_numeric($conversationId)) {
    respond('error', '缺少對話編號');
}
if (!is_numeric($amount) || (int) $amount <= 0) {
    respond('error', '請輸入有效的出價金額');
}

try {
    $pdo = db();
    $user = require_user($pdo);
    $conversation = require_conversation($pdo, $conversationId, $user);

    if ($conversation['buyer'] !== $user['username']) {
        http_response_code(403);
        respond('error', '只有買家可以提出議價');
    }
    $productStatus = $conversation['status'] ?? 'available';

    if ($productStatus === 'sold') {
        respond('error', '這件商品已經售出');
    }
    if ($productStatus === 'reserved') {
        respond('error', '這件商品已被預留，暫時不能出價');
    }
    if (($conversation['deal_status'] ?? 'negotiating') !== 'negotiating') {
        respond('error', '這筆交易已在進行中，暫時不能出價');
    }

    // 拍賣期間與得標待認領期間，一般議價一律停用
    $auctionStmt = $pdo->prepare(
        "SELECT a.id,
                (a.end_at > NOW()) AS is_active,
                EXISTS(SELECT 1 FROM bids b WHERE b.auction_id = a.id) AS has_bids
         FROM auctions a
         WHERE a.product_id = :product_id AND a.settled_at IS NULL
         ORDER BY a.end_at DESC
         LIMIT 1"
    );
    $auctionStmt->execute([':product_id' => $conversation['product_id']]);
    $productAuction = $auctionStmt->fetch(PDO::FETCH_ASSOC);

    if ($productAuction) {
        if ((int) $productAuction['is_active'] === 1) {
            respond('error', '這件商品正在拍賣中，請到拍賣會出價');
        }
        if ((int) $productAuction['has_bids'] === 1) {
            respond('error', '拍賣已結束，等待得標者確認交易');
        }
    }

    // 同一買家同時只能有一個「待回覆」或「已同意」的出價
    $pdo->beginTransaction();

    $lock = $pdo->prepare("SELECT id FROM conversations WHERE id = :id FOR UPDATE");
    $lock->execute([':id' => $conversationId]);

    $existingStmt = $pdo->prepare(
        "SELECT status
         FROM offers
         WHERE conversation_id = :conversation_id AND status IN ('pending', 'accepted')
         ORDER BY id DESC
         LIMIT 1"
    );
    $existingStmt->execute([':conversation_id' => $conversationId]);
    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        $pdo->rollBack();

        if ($existing['status'] === 'accepted') {
            respond('error', '賣家已同意你的出價，不能再出價');
        }

        respond('error', '你已有一個待回覆的出價，請等待賣家回覆');
    }

    $insert = $pdo->prepare(
        "INSERT INTO offers (conversation_id, product_id, buyer, amount)
         VALUES (:conversation_id, :product_id, :buyer, :amount)"
    );
    $insert->execute([
        ':conversation_id' => $conversationId,
        ':product_id'      => $conversation['product_id'],
        ':buyer'           => $user['username'],
        ':amount'          => (int) $amount,
    ]);

    $pdo->commit();

    respond('success', '出價已送出', ['id' => (int) $pdo->lastInsertId()]);

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    respond('error', '資料庫錯誤：' . $e->getMessage());
}

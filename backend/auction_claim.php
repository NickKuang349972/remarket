<?php
// 拍賣得標認領：結束後由得標者建立交易對話（沿用一般交易流程，但不可議價）
require __DIR__ . '/auth_common.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    respond('error', '只接受 POST 請求');
}

$auctionId = $_POST['auction_id'] ?? '';

if (!is_numeric($auctionId)) {
    respond('error', '缺少拍賣編號');
}

try {
    $pdo = db();
    $user = require_user($pdo);

    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "SELECT id, product_id, seller, end_at, winner, settled_at
         FROM auctions WHERE id = :id FOR UPDATE"
    );
    $stmt->execute([':id' => $auctionId]);
    $auction = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$auction) {
        $pdo->rollBack();
        http_response_code(404);
        respond('error', '找不到這個拍賣');
    }

    if (strtotime($auction['end_at']) > time()) {
        $pdo->rollBack();
        respond('error', '拍賣尚未結束');
    }

    $bidStmt = $pdo->prepare(
        "SELECT bidder, amount FROM bids
         WHERE auction_id = :id ORDER BY amount DESC, id ASC LIMIT 1"
    );
    $bidStmt->execute([':id' => $auctionId]);
    $topBid = $bidStmt->fetch(PDO::FETCH_ASSOC);

    if (!$topBid) {
        $pdo->rollBack();
        respond('error', '這場拍賣沒有出價，已流標');
    }

    if ($topBid['bidder'] !== $user['username']) {
        $pdo->rollBack();
        http_response_code(403);
        respond('error', '只有得標者可以認領這筆交易');
    }

    // 已認領：直接回傳既有對話，讓重複點擊保持冪等
    if ($auction['settled_at'] !== null) {
        $existingStmt = $pdo->prepare(
            "SELECT id FROM conversations WHERE product_id = :product_id AND buyer = :buyer LIMIT 1"
        );
        $existingStmt->execute([
            ':product_id' => $auction['product_id'],
            ':buyer'      => $user['username'],
        ]);
        $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
        $pdo->rollBack();

        if ($existing) {
            respond('success', '這筆交易已認領', ['conversation_id' => (int) $existing['id']]);
        }

        respond('error', '這場拍賣已結算，無法重複認領');
    }

    $productStmt = $pdo->prepare("SELECT id, status FROM products WHERE id = :id FOR UPDATE");
    $productStmt->execute([':id' => $auction['product_id']]);
    $product = $productStmt->fetch(PDO::FETCH_ASSOC);

    if (!$product) {
        $pdo->rollBack();
        http_response_code(404);
        respond('error', '找不到這件商品');
    }

    if ($product['status'] !== 'available') {
        $pdo->rollBack();
        respond('error', '這件商品已被其他交易預留或售出，無法認領');
    }

    $convStmt = $pdo->prepare(
        "SELECT id FROM conversations WHERE product_id = :product_id AND buyer = :buyer LIMIT 1"
    );
    $convStmt->execute([
        ':product_id' => $auction['product_id'],
        ':buyer'      => $user['username'],
    ]);
    $conversation = $convStmt->fetch(PDO::FETCH_ASSOC);

    if ($conversation) {
        $conversationId = (int) $conversation['id'];
    } else {
        $insertConv = $pdo->prepare(
            "INSERT INTO conversations (product_id, buyer, seller, deal_status)
             VALUES (:product_id, :buyer, :seller, 'reserved')"
        );
        $insertConv->execute([
            ':product_id' => $auction['product_id'],
            ':buyer'      => $user['username'],
            ':seller'     => $auction['seller'],
        ]);
        $conversationId = (int) $pdo->lastInsertId();
    }

    $pdo->prepare("UPDATE conversations SET deal_status = 'reserved' WHERE id = :id")
        ->execute([':id' => $conversationId]);

    // 認領後這張議價卡就代表成交，先把同一對話裡殘留的待回覆出價關閉
    $pdo->prepare(
        "UPDATE offers SET status = 'rejected'
         WHERE conversation_id = :conversation_id AND status = 'pending'"
    )->execute([':conversation_id' => $conversationId]);

    $pdo->prepare(
        "INSERT INTO offers (conversation_id, product_id, buyer, amount, status)
         VALUES (:conversation_id, :product_id, :buyer, :amount, 'accepted')"
    )->execute([
        ':conversation_id' => $conversationId,
        ':product_id'      => $auction['product_id'],
        ':buyer'           => $user['username'],
        ':amount'          => (int) $topBid['amount'],
    ]);

    $pdo->prepare("UPDATE products SET status = 'reserved' WHERE id = :id")
        ->execute([':id' => $auction['product_id']]);

    $pdo->prepare(
        "UPDATE auctions SET winner = :winner, settled_at = NOW() WHERE id = :id"
    )->execute([
        ':winner' => $user['username'],
        ':id'     => $auctionId,
    ]);

    $pdo->commit();

    respond('success', '已建立交易對話', ['conversation_id' => $conversationId]);

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    respond('error', '資料庫錯誤：' . $e->getMessage());
}

<?php
// 賣家回覆議價：同意 / 拒絕（必須登入，且只能是該商品的賣家）
require __DIR__ . '/auth_common.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    respond('error', '只接受 POST 請求');
}

$offerId = $_POST['offer_id'] ?? '';
$action = $_POST['action'] ?? '';

if (!is_numeric($offerId)) {
    respond('error', '缺少出價編號');
}
if (!in_array($action, ['accept', 'reject'], true)) {
    respond('error', '無效的操作');
}

try {
    $pdo = db();
    $user = require_user($pdo);

    $stmt = $pdo->prepare(
        "SELECT o.id, o.conversation_id, o.product_id, o.buyer, o.amount, o.status, c.seller
         FROM offers o
         INNER JOIN conversations c ON c.id = o.conversation_id
         WHERE o.id = :id"
    );
    $stmt->execute([':id' => $offerId]);
    $offer = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$offer) {
        http_response_code(404);
        respond('error', '找不到這個出價');
    }
    if ($offer['seller'] === '' || $offer['seller'] !== $user['username']) {
        http_response_code(403);
        respond('error', '只有賣家可以回覆出價');
    }
    if ($offer['status'] !== 'pending') {
        respond('error', '這個出價已經被回覆過了');
    }

    $newStatus = $action === 'accept' ? 'accepted' : 'rejected';

    $pdo->beginTransaction();

    // 重新鎖定出價，避免同一筆被重複回覆
    $lockOffer = $pdo->prepare("SELECT status FROM offers WHERE id = :id FOR UPDATE");
    $lockOffer->execute([':id' => $offerId]);
    $lockedOffer = $lockOffer->fetch(PDO::FETCH_ASSOC);

    if (!$lockedOffer || $lockedOffer['status'] !== 'pending') {
        $pdo->rollBack();
        respond('error', '這個出價已經被回覆過了');
    }

    if ($newStatus === 'accepted') {
        // 商品必須仍可交易，避免兩個買家同時被接受
        $lockProduct = $pdo->prepare("SELECT id, status FROM products WHERE id = :id FOR UPDATE");
        $lockProduct->execute([':id' => $offer['product_id']]);
        $product = $lockProduct->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            $pdo->rollBack();
            http_response_code(404);
            respond('error', '找不到這件商品');
        }
        if ($product['status'] !== 'available') {
            $pdo->rollBack();
            respond('error', '這件商品已被其他交易預留或售出');
        }

        // 拍賣期間與得標待認領期間，不能同意既有議價
        $auctionStmt = $pdo->prepare(
            "SELECT a.id,
                    (a.end_at > NOW()) AS is_active,
                    EXISTS(SELECT 1 FROM bids b WHERE b.auction_id = a.id) AS has_bids
             FROM auctions a
             WHERE a.product_id = :product_id AND a.settled_at IS NULL
             ORDER BY a.end_at DESC
             LIMIT 1"
        );
        $auctionStmt->execute([':product_id' => $offer['product_id']]);
        $productAuction = $auctionStmt->fetch(PDO::FETCH_ASSOC);

        if ($productAuction
            && ((int) $productAuction['is_active'] === 1 || (int) $productAuction['has_bids'] === 1)) {
            $pdo->rollBack();
            respond('error', '這件商品正在拍賣中或等待得標者確認，暫時不能同意議價');
        }

        $pdo->prepare("UPDATE offers SET status = 'accepted' WHERE id = :id")
            ->execute([':id' => $offerId]);

        $pdo->prepare("UPDATE conversations SET deal_status = 'reserved' WHERE id = :id")
            ->execute([':id' => $offer['conversation_id']]);

        $pdo->prepare("UPDATE products SET status = 'reserved' WHERE id = :id")
            ->execute([':id' => $offer['product_id']]);

        // 同商品其他買家的待回覆出價自動拒絕，並在各自的會話留下系統訊息
        $othersStmt = $pdo->prepare(
            "SELECT id, conversation_id
             FROM offers
             WHERE product_id = :product_id AND id <> :id AND status = 'pending'"
        );
        $othersStmt->execute([':product_id' => $offer['product_id'], ':id' => $offerId]);
        $others = $othersStmt->fetchAll(PDO::FETCH_ASSOC);

        if ($others) {
            $pdo->prepare(
                "UPDATE offers SET status = 'rejected'
                 WHERE product_id = :product_id AND id <> :id AND status = 'pending'"
            )->execute([':product_id' => $offer['product_id'], ':id' => $offerId]);

            $rejectMessage = $pdo->prepare(
                "INSERT INTO messages (conversation_id, product_id, sender, content)
                 VALUES (:conversation_id, :product_id, '系統', :content)"
            );

            foreach ($others as $other) {
                $rejectMessage->execute([
                    ':conversation_id' => $other['conversation_id'],
                    ':product_id'      => $offer['product_id'],
                    ':content'         => '賣家已接受其他買家的出價，商品已預留，這筆出價自動關閉。',
                ]);
            }
        }

        $content = '賣家已同意 HK$ ' . (int) $offer['amount']
            . ' 的出價，商品已為你預留，請約定面交時間與地點。';
    } else {
        $pdo->prepare("UPDATE offers SET status = 'rejected' WHERE id = :id")
            ->execute([':id' => $offerId]);

        $content = '賣家婉拒了 HK$ ' . (int) $offer['amount'] . ' 的出價，買家可以再提出新價格。';
    }

    $msgStmt = $pdo->prepare(
        "INSERT INTO messages (conversation_id, product_id, sender, content)
         VALUES (:conversation_id, :product_id, :sender, :content)"
    );
    $msgStmt->execute([
        ':conversation_id' => $offer['conversation_id'],
        ':product_id'      => $offer['product_id'],
        ':sender'          => '系統',
        ':content'         => $content,
    ]);

    $pdo->commit();

    respond('success', $newStatus === 'accepted' ? '已同意出價' : '已拒絕出價', [
        'offer_status' => $newStatus,
    ]);

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    respond('error', '資料庫錯誤：' . $e->getMessage());
}

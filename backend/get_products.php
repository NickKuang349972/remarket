<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

$host = 'localhost';
$dbname = 'carousell_db';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $category = trim($_GET['category'] ?? '');

    if ($category !== '') {
        $stmt = $pdo->prepare(
            "SELECT p.id, p.title, p.price, p.description, p.category, p.address,
                    p.lat, p.lng, p.status, p.seller, p.condition_label,
                    p.delivery_method, p.is_negotiable,
                    (SELECT a.id FROM auctions a
                      WHERE a.product_id = p.id AND a.settled_at IS NULL
                        AND (a.end_at > NOW()
                             OR EXISTS(SELECT 1 FROM bids b WHERE b.auction_id = a.id))
                      ORDER BY a.start_at ASC LIMIT 1) AS auction_id,
                    (SELECT CASE
                              WHEN NOW() < a.start_at THEN 'scheduled'
                              WHEN NOW() < a.end_at THEN 'live'
                              ELSE 'awaiting'
                            END
                      FROM auctions a
                      WHERE a.product_id = p.id AND a.settled_at IS NULL
                        AND (a.end_at > NOW()
                             OR EXISTS(SELECT 1 FROM bids b WHERE b.auction_id = a.id))
                      ORDER BY a.start_at ASC LIMIT 1) AS auction_state
             FROM products p WHERE p.category = :category ORDER BY p.id DESC"
        );
        $stmt->execute([':category' => $category]);
    } else {
        $stmt = $pdo->query(
            "SELECT p.id, p.title, p.price, p.description, p.category, p.address,
                    p.lat, p.lng, p.status, p.seller, p.condition_label,
                    p.delivery_method, p.is_negotiable,
                    (SELECT a.id FROM auctions a
                      WHERE a.product_id = p.id AND a.settled_at IS NULL
                        AND (a.end_at > NOW()
                             OR EXISTS(SELECT 1 FROM bids b WHERE b.auction_id = a.id))
                      ORDER BY a.start_at ASC LIMIT 1) AS auction_id,
                    (SELECT CASE
                              WHEN NOW() < a.start_at THEN 'scheduled'
                              WHEN NOW() < a.end_at THEN 'live'
                              ELSE 'awaiting'
                            END
                      FROM auctions a
                      WHERE a.product_id = p.id AND a.settled_at IS NULL
                        AND (a.end_at > NOW()
                             OR EXISTS(SELECT 1 FROM bids b WHERE b.auction_id = a.id))
                      ORDER BY a.start_at ASC LIMIT 1) AS auction_state
             FROM products p ORDER BY p.id DESC"
        );
    }

    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($products as &$product) {
        $imgStmt = $pdo->prepare("SELECT path FROM product_images WHERE product_id = :product_id");
        $imgStmt->execute([':product_id' => $product['id']]);
        $imagePaths = $imgStmt->fetchAll(PDO::FETCH_COLUMN);

        $product['images'] = $imagePaths;
        $product['image'] = count($imagePaths) > 0 ? $imagePaths[0] : '';
    }
    unset($product);

    echo json_encode(["status" => "success", "data" => $products], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}

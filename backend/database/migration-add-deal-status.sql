-- 面交交易狀態：negotiating（洽談中）→ reserved（已預留）→ completed（交易完成）
-- 用法：mysql -u root --default-character-set=utf8mb4 carousell_db < migration-add-deal-status.sql
-- 注意：這個遷移只跑一次；重跑會因為欄位已存在而失敗。

USE carousell_db;

ALTER TABLE conversations
  ADD COLUMN deal_status VARCHAR(20) NOT NULL DEFAULT 'negotiating' AFTER seller;

-- 舊資料回填：已有「已同意」出價的會話視為已預留，商品同步標為已預留
UPDATE conversations c
SET c.deal_status = 'reserved'
WHERE EXISTS (
  SELECT 1 FROM offers o
  WHERE o.conversation_id = c.id AND o.status = 'accepted'
);

UPDATE products p
SET p.status = 'reserved'
WHERE p.status = 'available'
  AND EXISTS (
    SELECT 1 FROM conversations c
    WHERE c.product_id = p.id AND c.deal_status = 'reserved'
  );

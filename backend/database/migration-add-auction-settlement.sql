-- 拍賣結算：得標者認領後記錄贏家與結算時間
-- 用法：mysql -u root --default-character-set=utf8mb4 carousell_db < migration-add-auction-settlement.sql
-- 注意：這個遷移只跑一次；重跑會因為欄位已存在而失敗。

USE carousell_db;

ALTER TABLE auctions
  ADD COLUMN winner VARCHAR(30) NULL DEFAULT NULL AFTER min_increment,
  ADD COLUMN settled_at DATETIME NULL DEFAULT NULL AFTER winner;

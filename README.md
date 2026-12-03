# ReMarket — 二手買賣平台

> **線上示範**：<https://remarket-ckl.netlify.app>
> 前端部署在 Netlify；後端 PHP + MySQL 跑在本機 XAMPP，透過 Cloudflare Tunnel 對外，示範期間需要主機開機。

以 **Ionic 9 + Angular 22** 製作的跨平台二手買賣 App，後端使用 **PHP + MySQL**（XAMPP）。
介面為「暖調二手雜誌」風格：奶油紙底、深咖啡文字、磚紅只給選中態與主要操作，卡片採無框扁平排版。

## 一鍵啟動示範環境

雙擊專案根目錄的 **`start-demo.cmd`**，它會依序：

1. 啟動 Apache 與 MySQL（已在運行就跳過）
2. 檢查目前的對外通道是否仍有效；無效才建立新的 Cloudflare 通道
3. 更新 `runtime-config.json` 並 push 上 GitHub
4. 驗證後端 API，最後顯示通道與網站網址

> 若遇到 Cloudflare 免費通道限流（429），腳本會提示稍後再試（通常等 10–30 分鐘）。

## 组员信息
- [Chau Chi Chung] 
- [Lin Siu Wai]
- [Kuang Tsz Hei]

## 功能

| 頁面 | 功能 |
| --- | --- |
| 首頁 | 商品兩欄卡片、關鍵字即時搜尋、分類篩選、最新／價格／**距離（附近優先）**排序、下拉刷新、載入骨架、空狀態、愛心收藏；已售出／**已預留**商品有角標與提示 |
| 地圖 | Leaflet + OpenStreetMap 顯示**在售**商品位置；縮放聯動標記（縮小＝圓點、放大＝相片氣泡＋價格籤）、點標記跳到詳情、一鍵定位 |
| 刊登 | **多張相片上傳**（最多 8 張、**拍照／相簿雙入口**、單張刪除、格式／大小預檢）、標題／價格／說明、分類、**商品狀況／交易方式／接受議價**、取得目前位置並自動填入地區 |
| 詳情 | **多圖左右滑動畫廊**、襯線標題、價格與**可議價標籤**、狀況／交易方式白膠囊與交易信息列表、分享；已售出／已預留商品有明確狀態標籤；商品拍賣期間顯示**拍賣狀態橫幅**（即將開始／進行中／等待得標者認領）並引導到拍賣會；賣家可編輯／標記售出／重新上架／刪除；買家有出價、**聯絡賣家（進入即時聊天）** |
| 聊天 | **SSE 即時聊天 + 2.5 秒輪詢備援**：以「商品 + 買家」為單位開啟對話（同一商品的多個買家互不干擾）、文字與**圖片訊息**即時推送（相簿／拍照雙入口、點擊圖片以 PhotoSwipe 放大）、**商品狀態卡吸頂**、依買家／賣家顯示不同**快捷回覆**、新訊息自動捲到底；議價卡片支援同意／拒絕，並有**線下面交交易狀態機**（洽談中 → 已預留 → 交易完成）；返回時可回到帶 Tab Bar 的來源頁 |
| 拍賣 | **即時競價（SSE）**：賣家為自己的商品開拍賣（開始／結束、起標價、最低加價）、倒數中出價、出價紀錄即時更新、房間留言（賣家宣傳）；結束後**得標者可認領交易**，自動建立會話並把商品預留，接續面交流程；拍賣進行中或等待認領時，一般議價暫停 |
| 我的 | 我的刊登（數量與列表）、**我的對話（未讀提示）**、我的收藏列表、App 資訊、**登出**；分頁列「我的」圖示顯示未讀對話數量 |

## 線下面交交易流程

平台不處理線上付款，買賣雙方以面交完成交易：

1. 買家出價，狀態 `pending`
2. 賣家同意 → 出價 `accepted`、會話 `deal_status = reserved`、商品 `status = reserved`
3. 同商品其他買家的待回覆出價會自動拒絕，並在各自會話留下系統訊息
4. 買家在聊天室按「確認約定」，系統寫入訊息通知賣家
5. 賣家按「完成交易」→ 會話 `deal_status = completed`、商品 `status = sold`
6. 賣家在詳情頁「重新上架」時，該商品相關會話的 `deal_status` 重置回 `negotiating`，舊的 `accepted` 出價改為 `rejected`，商品可重新交易

**拍賣得標**：拍賣結束後，最高出價者可在拍賣房間按「聯絡賣家 · 約定面交」認領。後端會建立（或取回）該商品的會話、把 `deal_status` 設為 `reserved`、寫入一筆 `accepted` 出價、商品改為 `reserved`，之後同樣走「確認約定 → 完成交易」。若商品已被其他交易預留或售出，則無法認領。

## 登入系統

- 註冊／登入頁（`/login`），密碼用 PHP `password_hash()`（bcrypt）儲存，不是明文
- 登入後取得 token 存在 `localStorage`，之後每個請求帶 `Authorization: Bearer <token>`
- 未登入不能進入：刊登、我的、聊天、開拍賣（路由守衛 `authGuard`）
- 聊天訊息的發送者由後端依 token 判定，前端不能假冒別人

## 專案結構

```
src/app/
  tabs/            分頁導覽（首頁／拍賣／地圖／刊登／我的，含未讀徽章）
  home/            商品列表
  map/             Leaflet 地圖（縮放聯動標記）
  sell/            刊登表單（多圖上傳＋交易欄位）
  profile/         我的（刊登／對話／收藏）
  product-detail/  商品詳情（多圖畫廊＋拍賣入口）
  chat/            即時聊天室（SSE、圖片訊息、面交狀態）
  auction/         拍賣列表、拍賣房間（SSE 競價）、建立拍賣
  login/           登入／註冊
  models/          product-category.ts（分類常數）
  services/        product / user-data / location / geocoding / chat / **auction** / auth（含 authGuard）
  app.routes.ts    路由
backend/           <-- 需複製到 XAMPP 的 htdocs
  add_product.php       新增商品（multipart，支援 image[] 多圖與交易欄位）
  update_product.php    更新商品（可換多圖；未帶的欄位保留原值）
  delete_product.php    刪除商品（連同圖片檔案）
  get_products.php      讀取商品列表（聚合多圖 paths）
  send_message.php      送出聊天訊息（需登入，帶 conversation_id）
  chat_open.php         買家對商品開啟／取得自己的會話
  chat_detail.php       單一會話詳情（商品＋訊息＋議價，僅成員可讀）
  chat_conversations.php 我的會話列表（依 token 判定身份）
  chat_stream.php       SSE 聊天串流（伺服器推送，需會話成員）
  offer_state.php       買家對某件商品的最新出價狀態（判斷能否再出價）
  offer_create.php      建立議價（同一會話同時只能有一筆待回覆或已同意）
  offer_reply.php       賣家同意／拒絕議價（同意時預留商品並拒絕同商品其他待回覆出價）
  confirm_deal.php      買家確認面交約定（寫入系統訊息通知賣家）
  complete_deal.php     賣家確認完成面交（會話 completed、商品 sold）
  auth_common.php       共用：DB 連線、JSON 回應、token 驗證
  auth_register.php     註冊
  auth_login.php        登入
  auth_me.php           用 token 取回目前使用者
  auth_logout.php       登出
  auctions.php          拍賣列表（含即時狀態）
  auction_detail.php    拍賣詳情＋出價＋房間留言
  auction_create.php    建立拍賣（限自己的商品）
  auction_bid.php       出價（後端驗證加價／時間／不可自標）
  auction_message.php   拍賣房間留言
  auction_stream.php    拍賣出價 SSE 串流
  auction_claim.php     得標者認領：建立交易會話、預留商品（冪等）
  database/
    carousell_db.sql                資料庫結構、六筆示範商品、示範對話與示範拍賣
    migration-add-trade-fields.sql  舊庫補交易欄位用
    migration-add-category.sql      舊庫補商品分類用
    migration-add-address.sql       舊庫補地址／經緯度用
    migration-add-messages.sql      舊庫補聊天表用
    migration-add-users.sql         舊庫補使用者表用
    migration-add-seller.sql        舊庫補賣家欄位用
    migration-add-chat-image.sql    舊庫補聊天圖片欄位用
    migration-add-auctions.sql      舊庫補拍賣表用
    migration-add-auction-settlement.sql 舊庫補拍賣得標／結算欄位用
    migration-add-conversations.sql 舊庫把聊天改成「商品 + 買家」會話用
    migration-add-deal-status.sql   舊庫補面交交易狀態欄位用
  demo-images/          示範商品圖片（Pexels，可免費使用）
  uploads/              使用者上傳的相片
```

## 環境需求

- Node.js 20 以上、Ionic CLI（`npm i -g @ionic/cli`）
- XAMPP（Apache + MySQL + PHP 8）

## 安裝步驟

1. **後端**：把 `backend/` 整個資料夾複製到 `C:\xampp\htdocs\remarket-backend`
2. **資料庫**：二選一
   - phpMyAdmin（`http://localhost/phpmyadmin`）匯入 `backend/database/carousell_db.sql`
   - 命令列：`mysql -u root --default-character-set=utf8mb4 < carousell_db.sql`
     （`--default-character-set=utf8mb4` 必加，否則中文預設值會轉碼失敗）
3. **前端**：在專案根目錄執行 `npm install`
4. 啟動 XAMPP 的 **Apache** 和 **MySQL**
5. 執行 `npm start`，開啟 `http://localhost:4200`
6. 沒有預設帳號，請先註冊；測試聊天／議價時，用另一個瀏覽器或無痕視窗註冊第二個帳號，分別扮演買家與賣家

## API

| 方法 | 路徑 | 說明 |
| --- | --- | --- |
| GET | `/remarket-backend/get_products.php` | 回傳 `{status, data: [...]}`；每筆商品附 `images[]` 多圖陣列、`image`（第一張）與未結算拍賣的 `auction_id`／`auction_state`（scheduled／live／awaiting） |
| POST | `/remarket-backend/add_product.php` | `multipart/form-data`：title, price, description, category, address, lat, lng, condition_label, delivery_method, is_negotiable, `image[]`（多張，可選） |
| POST | `/remarket-backend/update_product.php` | 同上＋`id`；沒帶的欄位保留原值 |
| POST | `/remarket-backend/delete_product.php` | `id`；刪除紀錄並清理圖片檔案 |
| POST | `/remarket-backend/chat_open.php` | `product_id`；**需 token**，取得或建立「該商品 + 目前買家」的會話，回傳 `id` |
| GET | `/remarket-backend/chat_detail.php?id=` | **需 token**，會話詳情＋訊息＋議價；僅買家／賣家可讀 |
| GET | `/remarket-backend/chat_conversations.php` | **需 token**，我的所有會話與最後一則訊息 |
| POST | `/remarket-backend/send_message.php` | `conversation_id`, `content`；**需 `Authorization: Bearer`**，`sender` 由後端決定 |
| GET | `/remarket-backend/chat_stream.php?conversation_id=&token=` | **SSE 串流**；EventSource 不能帶 header，token 走 query，後端驗證會話成員 |
| GET | `/remarket-backend/offer_state.php?product_id=` | **需 token**，目前買家對該商品的最新出價狀態；沒有出價回 `null` |
| POST | `/remarket-backend/offer_create.php` | **需 token**：`conversation_id, amount`；同一會話同時只能有一筆待回覆或已同意的出價；商品拍賣中或等待得標者認領時不可出價 |
| POST | `/remarket-backend/offer_reply.php` | **需 token**（賣家）：`offer_id, action=accept|reject`；同意後預留商品並自動拒絕同商品其他待回覆出價 |
| POST | `/remarket-backend/confirm_deal.php` | **需 token**（買家）：`conversation_id`；確認面交約定並寫入系統訊息 |
| POST | `/remarket-backend/complete_deal.php` | **需 token**（賣家）：`conversation_id`；會話改為 completed、商品改為 sold |
| POST | `/remarket-backend/auth_register.php` | `username`, `password`（≥6 字） |
| POST | `/remarket-backend/auth_login.php` | `username`, `password`；回傳 `token` 與 `user` |
| GET | `/remarket-backend/auth_me.php` | 需 token，回傳目前使用者 |
| POST | `/remarket-backend/auth_logout.php` | 需 token，使 token 失效 |
| GET | `/remarket-backend/auctions.php` | 拍賣列表（含 `state`：scheduled／live／ended） |
| GET | `/remarket-backend/auction_detail.php?id=` | 拍賣詳情＋出價＋留言 |
| POST | `/remarket-backend/auction_create.php` | 需 token：`product_id, start_at, end_at, start_price, min_increment`；商品需可交易、沒有未處理議價，且同時只能有一個未結算拍賣 |
| POST | `/remarket-backend/auction_bid.php` | 需 token：`auction_id, amount` |
| POST | `/remarket-backend/auction_message.php` | 需 token：`auction_id, content` |
| GET | `/remarket-backend/auction_stream.php?auction_id=` | 出價 **SSE 串流** |
| POST | `/remarket-backend/auction_claim.php` | **需 token**（得標者）：`auction_id`；拍賣結束後建立／取回交易會話，會話改 `reserved`、商品改 `reserved`、寫入一筆 `accepted` 出價 |

## 資料庫

- `products`：基本欄位＋`status`（available／reserved／sold）、`seller`（賣家帳號）、`condition_label`（商品狀況）、`delivery_method`（交易方式）、`is_negotiable`（0/1 可議價）
- `product_images`：一對多商品圖片（`product_id` 外鍵，刪除商品時級聯清理）
- `conversations`：會話（`product_id` + `buyer` 唯一，`seller` 冗餘記錄賣家，`deal_status`：negotiating／reserved／completed）
- `messages`：聊天訊息（`conversation_id`、`product_id` 外鍵、`sender`、`content`、`image` 圖片路徑、`created_at`）
- `offers`：議價（`conversation_id`、`product_id`、`buyer`、`amount`、`status`：pending／accepted／rejected）
- `users`：帳號（`username` 唯一、`password_hash`、登入用 `token` 與到期時間）
- `auctions` / `bids` / `auction_messages`：拍賣場次、出價紀錄、房間留言（外鍵連商品／拍賣）；`auctions.winner`／`settled_at` 記錄得標者與結算時間，未結算的拍賣會讓商品暫停一般議價

## 測試

```
npm run test:unit   # vitest 單元測試（服務層＋頁面冒煙）
npm run test:e2e    # Playwright 端到端
```

## 開發筆記

- **Ionic 9 沒有 `IonicModule`，也沒有 `@ionic/angular/standalone` 子路徑**，所有元件要逐一從 `@ionic/angular` 匯入，圖示用 `addIcons()` 註冊。
- HTTP 使用 `provideHttpClient()`（`src/main.ts`），`HttpClientModule` 已 deprecated。
- 後端回傳的圖片是相對路徑（`uploads/xxx.jpg`），前端用 `environment.apiBaseUrl` 組成完整網址。
- 專案跑在 **zoneless** 模式：非同步更新畫面後要手動 `cdr.markForCheck()`。
- `is_negotiable` 資料庫存 0/1，但 PDO 會回傳 `"0"`/`"1"` 字串——判斷時要 `Number()` 轉換，直接寫 `@if` 會把 `"0"` 當真值。
- 「我的」頁以 `localStorage`（`remarket.myListings` / `remarket.favorites`）記住自己刊登與收藏的商品；對話清單改由後端 `conversations` 表提供，前端只在 `remarket.lastRead` 記住每條會話讀到哪。
- **即時聊天用 SSE**：以會話為單位，`chat_stream.php` 每 25 秒主動結束連線讓瀏覽器重連（避免長期佔用 Apache worker），重連時瀏覽器會帶 `Last-Event-ID`，所以不會漏訊息或重複。聊天室另有 **2.5 秒輪詢備援**，SSE 被代理緩衝時仍會更新。
- **拍賣出價也走 SSE**：`auction_stream.php` 推送新出價；寫入用 `SELECT … FOR UPDATE` 鎖住場次，避免兩人同時出價造成重複。
- **聊天室返回**：進入聊天室時帶 `queryParams: { returnUrl }`，返回按鈕改用 `router.navigateByUrl(returnUrl, { replaceUrl: true })`，不依賴瀏覽器歷史回退，避免回到分頁頁時 Tab Bar 短暫消失；`returnUrl` 只接受站內絕對路徑，無效時回首頁。
- **商品狀態卡吸頂**：`ion-content` 內的 `.product-card-sticky` 用 `position: sticky; top: 0`，以實色底＋底部漸隱遮住滾動中的訊息。
- PHP 與 MySQL 時區要一致：`auth_common.php` 設 `Asia/Hong_Kong`，PDO 連線設 `SET time_zone = '+08:00'`，否則拍賣開始／結束時間會差 8 小時。

## 已知限制

- 有簡單登入（帳號／密碼＋token），但沒有角色權限、也沒有「忘記密碼」；token 有效期 7 天。
- 商品以 `products.seller` 記錄賣家，編輯／刪除 API 會檢查是否本人；舊資料 seller 為空時才退回 localStorage。
- 商品詳情頁的「出價」：同一買家同時只能有一筆待回覆或已同意的出價；待回覆時不能重複出價，賣家拒絕後才可再次出價。賣家同意後商品進入「已預留」，由買賣雙方在聊天室完成「確認約定 → 完成交易」。
- 開拍賣前，商品必須是可交易狀態且沒有待回覆／已同意的議價；未結算（含等待認領）的拍賣期間，賣家不能直接在詳情頁把商品標記為已售出。
- 拍賣得標者認領時，商品必須仍是 `available`；若已被其他交易預留或售出，認領會失敗。拍賣進行中或等待得標者認領期間，該商品不能走一般議價。
- 平台不包含線上付款、物流或退款流程，交易以面交為準。
- SSE 每個連線會佔用一個 Apache worker，示範用（2–3 人）足夠，不適合大量併發。
- 相片上傳單張上限 5MB、最多 8 張，伺服器端不做二次壓縮。
- 地圖使用 OpenStreetMap 圖磚，需連網。

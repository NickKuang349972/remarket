# Work Distribution 與個人貢獻（可直接抄進報告）

> 用途：交件要求的「Work distribution, describe the distribution of work and your contribution in the project」
> 建議放在報告最後一章，或簡報第 10 頁。
> ⚠️ GitHub 上只有兩個帳號有 commit 記錄（NickKuang349972 24 個、shaonianshi4-coder 7 個），第三位同學的貢獻請他自己補上，**不要替他寫**（Peer Evaluation 會對照）。

---

## 一、分工表（中文版）

| 成員 | 主要負責 | 具體產出 |
| --- | --- | --- |
| **Kuang Tsz Hei** | 後端與資料庫、即時通訊、部署 | PHP API（23 支端點）、MySQL schema 與 migration、SSE 聊天與拍賣串流、登入與 token 權限、Netlify 部署、PWA（manifest + service worker）、runtime 設定機制、簡報與講稿 |
| **Chau Chi Chung / Lin Siu Wai**（請按實際填） | 前端介面與互動 | 首頁、商品詳情、我的頁、刊登頁 UI；聊天室介面重做、議價卡、PhotoSwipe 圖片放大、分頁未讀徽章、拍賣得標認領 |
| **（第三位）** | 測試與內容 | 拍賣場次設定、測試資料、簡報製作、示範影片（請自行補充） |

> 如果實際不是這樣分，請按真實情況改 —— 這份只是依 commit 記錄整理的草稿。

---

## 二、個人貢獻段落（中文，約 200 字）

> 我在本專案主要負責**後端、資料庫與部署**三個部分。
>
> 後端方面，我以 PHP 撰寫 23 支 API 端點，包括商品 CRUD、圖片上傳、使用者註冊登入、聊天訊息、議價流程與拍賣出價；並以 PDO 與 prepared statement 存取 MySQL，密碼使用 bcrypt 雜湊，登入後以 token 驗證身分。
>
> 即時通訊方面，我實作兩條 SSE 串流（聊天與拍賣出價），並處理斷線重連與訊息去重；後來發現經過代理時 SSE 會被緩衝，因此在前端加上輪詢備援。
>
> 部署方面，我將前端部署到 Netlify、設定 SPA 路由重寫，並加入 PWA（manifest、service worker、圖示），讓使用者可以「加到主畫面」全螢幕使用；後端則透過通道對外，並設計了執行時讀取設定的機制，令後端網址改變時不需重新建置。
>
> 此外，我也負責資料庫 schema 設計與 migration、README 文件、專案簡報與講稿。

---

## 三、Personal contribution (English version)

> My main responsibilities were the **backend, the database, and deployment**.
>
> On the backend, I implemented 23 PHP endpoints covering product CRUD, image upload, user registration and login, chat messages, the offer (price negotiation) flow, and auction bidding. Data is accessed through PDO with prepared statements; passwords are hashed with bcrypt and sessions are authenticated with bearer tokens.
>
> For real-time features, I built two Server-Sent Events streams (chat and auction bids), including reconnection and message de-duplication. After finding that SSE responses were buffered by the proxy in the deployed environment, I added a polling fallback so messages still appear within 2.5 seconds.
>
> For deployment, I published the frontend to Netlify with SPA rewrite rules, added PWA support (manifest, service worker, icons) so the app can be installed to the home screen, and exposed the local PHP backend through a tunnel with a runtime configuration file, so the backend URL can change without rebuilding.
>
> I also designed the database schema and migrations, and wrote the README, the project slides and the presentation script.

---

## 四、怎樣寫才安全

| 做法 | 原因 |
| --- | --- |
| 用「我負責 X 部分」，不要寫「大部分都是我做的」 | 後者會令組員被扣分，也令你被孤立 |
| 每項都寫**具體產出**（幾支 API、哪個功能） | 可被 git 與程式碼驗證，最有說服力 |
| 第三位同學的部分留給他寫 | 你代寫＝造假，Peer Evaluation 會對照 |
| 用「我們」講成果，用「我」講自己那部分 | 語氣得體 |

---

## 五、如果要做成一頁簡報（第 10 頁）

```
開發分工

後端 / 資料庫 / 部署   → Kuang Tsz Hei
   PHP API、MySQL、SSE、Netlify、PWA

前端介面與互動         → Chau Chi Chung / Lin Siu Wai
   首頁、詳情、刊登、聊天室、議價卡

測試與內容             → （第三位）
   拍賣場次、測試資料、簡報、影片
```

> 只有三個人的名字，不要寫「組長」「負責人」之類的頭銜，避免比較。

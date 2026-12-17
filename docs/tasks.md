# 実装タスク分割リスト（Phase 1: MVP）

各PRごとにブランチを切り、Claude Code のコンテキストを `/clear` でリセットしてから1つずつ実装・テスト・マージを進める。

---

## PR一覧（依存関係順）

| 状態 | PR | ブランチ名 | スコープ・実装内容 | 完了条件（チェックポイント） |
| :---: | :--- | :--- | :--- | :--- |
| [x] | **PR #1** | `feat/db-schema-and-presets` | **DB土台＆プリセット定義**<br>・全マイグレーション作成（`users`拡張, `cards`, `tags`, `card_tag`, `ai_generation_jobs`, `review_logs`, `ai_usage_logs`）<br>・Eloquent Model・リレーション・Factory作成<br>・`database/data/preset_cards.json`（Laravel/React基礎12件）作成<br>・`SeedPresetCardsAction` ＆ `CreateGuestUserAction`（訪問者ごとのゲストユーザー作成）実装 | ・`sail artisan migrate:fresh --seed` が通る<br>・`CreateGuestUserAction` で専用ゲストと基礎12件（うち3件は復習期限到来状態）が作られ、呼ぶたびに別ユーザーになるFeatureテストが通る<br>・プリセット投入のFeatureテストが通る |
| [x] | **PR #2** | `feat/backend-auth-and-guest` | **認証API＆ゲスト管理（Backend）**<br>・`register`（プリセット自動投入）, `login`, `guest-login`（`CreateGuestUserAction` で毎回ゲストを新規作成・同一IPから1時間5回のthrottle）, `logout`, `me`, `guest/reset`（自分のデータのみ・AI利用記録は対象外）のSingle Action Controller実装<br>・期限切れゲスト（作成から24時間以上）を削除するArtisanコマンド＆Scheduler登録（毎日04:00 JST） | ・認証フロー全般のFeatureテスト通過<br>・新規登録時に12件が自動コピーされるテスト通過<br>・非ゲストが `/guest/reset` を叩くと403になるテスト通過<br>・ゲストログインを2回行うと別々のゲストユーザーになるテスト通過<br>・同一IPから6回目のゲストログインが429になるテスト通過<br>・作成から24時間以上のゲストだけが削除され、通常ユーザーと新しいゲストは残るテスト通過 |
| [x] | **PR #3** | `feat/backend-cards-and-tags` | **カード＆タグCRUD API（Backend）**<br>・`cards` CRUD（検索 `q`・カテゴリ・タグ・ステージ絞り込み・N+1対策）<br>・`tags` 一覧（`cards_count`付）・作成・削除<br>・`CardPolicy` / `TagPolicy`、FormRequest、API Resource、トランザクション制御 | ・CRUD・絞り込み検索・タグ同期のFeatureテスト通過<br>・他ユーザーのカード／タグ操作がすべて403になる認可テスト通過 |
| [ ] | **PR #4** | `feat/backend-spaced-repetition-and-ai-service` | **忘却曲線ロジック＆Gemini基盤（Backend）**<br>・`SpacedRepetitionService`（固定5ステップ遷移ロジック）<br>・`AiRateLimiterService`（ゲスト本人1日3回＋全ゲスト合計1日100回の制限チェック）<br>・`GeminiClient`（インターフェース＋実装：下書きJSON生成／回答採点）<br>・`GET /api/v1/auth/me` に残りAI回数（本人の残りと全ゲスト合計の残りのうち少ない方）を追加（PR #2 からの持ち越し）<br>・`CreateCardAction` の +1日 計算を `SpacedRepetitionService` に置き換える（PR #3 からの持ち越し） | ・忘却曲線の全ステージ×3評価（18パターン）のUnitテスト通過<br>・ゲスト本人3回OK／4回目429、全ゲスト合計100回OK／101回目429のUnit・Featureテスト通過<br>・`Http::fake()` によるGeminiクライアントのテスト通過 |
| [ ] | **PR #5** | `feat/backend-ai-draft-queue` | **AI自動下書き生成API（非同期Queue）**<br>・`POST /api/v1/ai/cards/generate`（HTTP 202返却＆Jobディスパッチ）<br>・`GenerateCardDraftJob`（Gemini呼出・ステータス更新・エラーハンドリング）<br>・`GET /api/v1/ai/cards/jobs/{jobId}`（ポーリング用・Policy認可） | ・Queue Fake & 同期実行でのFeatureテスト通過<br>・他人のジョブID閲覧が403になるテスト通過<br>・ゲスト回数超過時に429を返すテスト通過 |
| [ ] | **PR #6** | `feat/backend-reviews-and-dashboard` | **忘却曲線レビュー＆ダッシュボードAPI（Backend）**<br>・`GET /api/v1/reviews/today`（`mode`切替・`code_example`欠損時のフォールバック対応）<br>・`POST /api/v1/reviews/{card}/submit`（AI採点→ステージ更新→`review_logs`保存）<br>・`GET /api/v1/reviews/logs` ＆ `GET /api/v1/dashboard` | ・出題抽出・採点・ステージ更新・履歴保存のFeatureテスト通過<br>・ダッシュボード集計値（復習待ち件数・ステージ別件数・残りAI回数）のテスト通過 |
| [ ] | **PR #7** | `feat/frontend-foundation-and-auth` | **フロント基盤＆認証画面（S-01）**<br>・Axiosクライアント（CSRFクッキー取得対応）・TanStack Query設定・共通型定義<br>・共通レイアウト（左サイドバー＋ゲストバナー）<br>・ログイン／新規登録／ワンクリックゲストログイン画面と認証ガード | ・ブラウザから新規登録・ログイン・ゲストログイン・ログアウトが実際に動作する<br>・`npm run build` / `npm run lint` がエラー0で通る |
| [ ] | **PR #8** | `feat/frontend-cards-table-and-drawer` | **かみ砕き表＆詳細ドロワー（S-03・S-06）**<br>・4列一覧テーブル＋検索・カテゴリ・タグ・ステージ絞り込み<br>・行クリックで開く右スライドドロワー（シンタックスハイライト・コードコピーボタン・行ごと解説・編集／削除）<br>・タグ管理モーダル | ・プリセット12件が4列でスッキリ表示され、クリックでコード解説が展開される<br>・絞り込みと削除がリアルタイム反映される |
| [ ] | **PR #9** | `feat/frontend-card-form-and-ai-draft` | **カード作成・編集＆AI下書き生成UI（S-04）**<br>・上部AI下書き生成エリア（送信→ポーリング中の進捗表示→失敗時エラー／再試行→フォーム自動反映）<br>・下部8項目＋タグの手動入力・編集フォーム（422エラー・429ゲスト制限表示） | ・実際に `sail artisan queue:work` を動かした状態で、テキスト投入→自動入力→微修正→保存まで一気通貫で動く |
| [ ] | **PR #10** | `feat/frontend-reviews-and-dashboard` | **忘却曲線レビュー＆ダッシュボード（S-02・S-05）**<br>・ダッシュボード画面（今日の復習CTA・定着率・ステージ別バー・最近の履歴・ゲスト初期化ボタン）<br>・レビュー画面（モード選択→出題→記述回答→AI採点＆正解開示→完了サマリー） | ・ゲストログインから「今日の復習」を解いてAI採点・ステージ更新・ダッシュボード反映まで一気通貫で動く |
| [ ] | **PR #11** | `docs/readme-and-polish` | **ポートフォリオ仕上げ・品質確認**<br>・レスポンシブ微調整・エラーハンドリング見直し<br>・採用担当者向け `README.md` 作成（背景・画面スクショ・構成図・ER図・設計のこだわり・ローカル起動手順）<br>・`lang/ja` を導入し、422 のバリデーションメッセージを日本語化する（PR #2 時点では英語のまま）<br>・本番でスケジューラを動かす cron（毎分 `php artisan schedule:run`）の設定手順を README に記載する（期限切れゲスト削除が動くために必要）<br>・本番でロードバランサー等のプロキシの後ろに置く場合は `trustProxies` を設定し、`$request->ip()` が訪問者の実IPを返すようにする（未設定だと全員が同じIPとして数えられ、ゲストログインがすぐ429になる） | ・全テスト（`sail test`）・`pint`・`npm run build` がグリーン<br>・ゲスト体験の一連の導線に引っかかりがない |

---

## 1 PRごとの開発フロー

1. `main` を最新化し、対象PRのブランチを切る。
2. Claude Code で `/clear` を実行し、コンテキストをリセットする。
3. 該当の設計書（`docs/*.md`）と対象PR番号を指定し、**まず実装計画のみ**を提示させる。
4. 計画を承認して実装・自動テスト・Lint を実行させる。
5. 差分（`git diff`）を確認し、不明点があれば解説を受けたうえでコミット・プッシュ・PR作成＆マージする。
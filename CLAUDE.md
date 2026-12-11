# CLAUDE.md — CodeRecall 開発ルールブック

## 1. プロジェクト概要
**CodeRecall** は、複雑な技術ドキュメントやエラー文を横文字なしの「かみ砕き表（チートシート）」に整理し、忘却曲線アルゴリズムとAI記述採点で定着させる学習アプリである。

### モノレポ構成
- `docs/` — 設計書（仕様の正本。実装前に必ず該当ドキュメントを参照すること）
  - `docs/requirements.md`（要件定義・忘却曲線ルール・非機能要件）
  - `docs/screens.md`（画面一覧・UI仕様）
  - `docs/database.md`（ER図・テーブル定義・プリセット管理方針）
  - `docs/api.md`（APIエンドポイント・リクエスト／レスポンス契約）
- `backend/` — Laravel 11+ API（Laravel Sail / MySQL / Sanctum SPA認証 / Queue Database Driver）
- `frontend/` — React + TypeScript + Vite + Tailwind CSS + TanStack Query + Axios

---

## 2. 開発・テスト実行コマンド

### Backend（`backend/` 内で Sail 経由で実行）
- コンテナ操作: `./vendor/bin/sail up -d` / `./vendor/bin/sail down`
- マイグレーション: `./vendor/bin/sail artisan migrate`
- テスト実行（全体）: `./vendor/bin/sail test`
- テスト実行（絞り込み）: `./vendor/bin/sail test --filter=TestName`
- コード整形（Pint）: `./vendor/bin/sail bin pint`
- キューワーカー起動（手動確認時）: `./vendor/bin/sail artisan queue:work`

### Frontend（`frontend/` 内で実行）
- 開発サーバー: `npm run dev`（Port 5173）
- 型チェック & ビルド確認: `npm run build`
- Lint確認: `npm run lint`

---

## 3. アーキテクチャ・設計規約

### 3.1 Backend（Laravel）
- **Single Action Controller (`__invoke`) を原則とする**
  - 1エンドポイント＝1コントローラーとし、コントローラーにビジネスロジックやクエリを直接書かない（Fat Controller禁止）。
- **責務分離を徹底する**
  - `app/Http/Requests/`：バリデーション・入力整形
  - `app/Actions/`：ユースケース単位の処理・`DB::transaction()` 制御
  - `app/Services/`：外部API連携（Gemini APIクライアント）、忘却曲線スケジュール計算（`SpacedRepetitionService`）、AI利用制限チェック（`AiRateLimiterService`）
  - `app/Policies/`：すべてのカード・タグ・AIジョブ操作で所有者認可を強制（他ユーザーは403）
  - `app/Http/Resources/`：JSONレスポンス整形（Eloquentモデルを直接返却しない）
- **トランザクション必須箇所**
  - ユーザー登録＋初期プリセット投入
  - カード＋タグの同時作成・更新
  - 復習結果のカード更新＋`review_logs` 保存
  - ゲストユーザー作成（ユーザー作成＋初期プリセット投入）・ゲストデータの初期化
- **N+1問題対策**
  - 一覧取得時は `with('tags')` 等のEager Loadingを必ず適用する。
- **初期プリセットデータの単一ソース化**
  - `database/data/preset_cards.json`（12件）を正本とし、`SeedPresetCardsAction` を新規登録・ゲストユーザー作成（`CreateGuestUserAction`）・ゲストデータ初期化の3箇所で共用する。
- **セキュリティ・コスト防御**
  - Gemini APIキーは `backend/.env` (`config('services.gemini.api_key')`) のみで扱い、フロントエンドへ絶対に露出させない。
  - ゲスト（`is_guest = true`）のAI生成・採点は `ai_usage_logs` により「本人1日3回」「全ゲスト合計1日100回」までに制限し、ゲストログインは同一IPから1時間5回までに制限する。いずれも超過時は HTTP 429 を返す。

### 3.2 Frontend（React / TypeScript）
- **TypeScript厳格化**：`any` の使用を禁止する。APIレスポンス型は `frontend/src/types/` に集約する。
- **API通信の一元化**：`frontend/src/lib/axios.ts` に `withCredentials: true` / `withXSRFToken: true` を設定した共通クライアントを置き、コンポーネント内で直接 `fetch` しない。
- **データ取得**：サーバー状態は TanStack Query（`useQuery` / `useMutation`）で管理し、更新時は適切にキャッシュを invalidate する。
- **UI構成の厳守**
  - かみ砕き表一覧は4列（用語・一言訳・使う場面・罠）に絞り、コード本体は一覧セルに入れず「行クリック時の詳細ドロワー」で表示する。
  - ローディング・空状態・エラー状態（特に422バリデーション・429ゲスト制限）を必ずUIに反映する。

### 3.3 読みやすさ・分割ルール（Backend / Frontend 共通）
レビュー時に「処理を追いかけて迷子になる」ことを防ぐため、以下を守る。

- **過度なファイル分割をしない**
  - §3.1 の層（FormRequest / Action / Service / Policy / Resource）は必ず分ける。ただし、それ以上の細かい切り出しはしない。
  - 1か所でしか使わない短い処理（目安：10行程度まで）は、別のクラス・Trait・ヘルパー・カスタムフックに切り出さず、呼び出し元にそのまま書く。
  - 切り出すのは「2か所以上で使う」「単体でテストしたい」「§3.1 で分けると決めている」のどれかに当てはまるときだけとする。
- **呼び出しの階層は原則3階層まで**
  - 自作クラスの呼び出しは、入口から数えて3階層までとする。
    - Backend の例：Controller → Action → Service（または共通Action）
    - Frontend の例：Page → カスタムフック（useQuery / useMutation）→ `lib/axios.ts`
  - Eloquent Model・Facade（`DB` / `Auth` など）・Laravel / React 本体の呼び出しは、階層に数えない。
  - 4階層目が必要になりそうなときは、実装する前に人間に相談する。
- **分かりにくい所には短い日本語コメントを付ける**
  - 複雑な条件分岐・計算・あとで消すと困る処理には、「なぜそうするか」を1〜2行の日本語で書く。
  - 意味のある数字は、そのまま書かずにクラス定数にする（例：`const DUE_COUNT = 3;` に「復習期限到来状態にする件数」のコメントを付ける）。
  - 呼び出し元を見ただけでは意味が分からない引数（`true` / `false` や数字）は、名前付き引数で渡す（例：`$seedPresetCardsAction->execute($user, dueCount: 0)`）。

---

## 4. テスト規約（PR完了の必須条件）
- バックエンド機能を追加・変更したら、必ず **FeatureテストまたはUnitテスト** をセットで作成し、`./vendor/bin/sail test` が全件パスすることを確認する。
- **外部APIのモック強制**：テスト内で実際のGemini APIへHTTP通信してはならない。必ず `Http::fake()` または Serviceインターフェースのモックを使用する。
- 認可テスト（他人のリソースへのアクセスが403になること）と、境界値テスト（忘却曲線の全ステージ遷移・ゲスト本人1日3回制限の4回目429・全ゲスト合計の101回目429・ゲストログインの6回目429）を省略しない。

---

## 5. Claude Code 作業進行ルール
1. **Plan First**：コードを書く前に、変更予定ファイル一覧と設計方針を簡潔に提示し、人間の承認を得てから実装を開始する。
2. **スコープ厳守**：依頼されたPRの範囲外のファイル修正や、勝手なリファクタリング・パッケージ追加を行わない。
3. **設計書との整合**：`docs/*.md` と矛盾する点や曖昧な仕様を見つけた場合は、勝手に推測せず人間に確認する。
4. **秘密情報の保護**：`.env` ファイルの内容を出力・ハードコード・コミットしない。
5. **完了報告**：作業完了時に「変更ファイル一覧」「実行したテスト・Lintの結果」「ブラウザでの手動確認手順」を報告する。
6. **小刻み実装の厳守**：1回の依頼で作成・変更するのは原則 **1〜3ファイル** に抑える。指示されていない関連ファイル（Factory・Seeder・他テーブル・テスト等）を先回りして勝手に作らない。
7. **読みやすいコード優先**：`??=`・複雑な `match (true)`・配列スプレッドの多用など高度な省略記法は避け、`if` 文や明示的な変数代入など Laravel 初〜中級者が一目で追える素直な書き方にする。ファイルの分け方・階層・コメントについては §3.3 に従う。
8. **作業後のミニ解説**：ステップごとに実装を報告する際、以下の2段で日本語の解説を付ける。
   1. **ファイル要約**：作成・編集した各ファイルが「何の役割で、何をしているか」を3行以内で要約する。
   2. **メソッド解説**：新しく作った／編集したメソッドと、その中で使っている重要な Laravel 標準メソッド（例：`Auth::attempt`、`DB::transaction`、`$request->session()->regenerate()`）について、次の3点を解説する。
      - **名前の意味**：メソッド名の意味と、英単語の意味（例：attempt＝試みる）
      - **全体の動き**：何を受け取り、裏で何をして、何を返すか
      - **引数と具体例**：各引数の役割と、実際に入る値・データの例（例：`['email' => 'taro@example.com', 'password' => 'password123']`）
   - getter やリレーション定義など、名前を見れば明らかなものは省略してよい。同じ標準メソッドの2回目以降は「前回の解説を参照」としてよい。
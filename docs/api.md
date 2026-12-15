# APIエンドポイント設計（Phase 1: MVP）

## 1. 共通仕様
- **ベースURL**：`/api/v1`
- **認証方式**：Laravel Sanctum（SPA Cookie認証）。ログイン前に `GET /sanctum/csrf-cookie` を実行。
- **Content-Type**：`application/json`
- **エラーレスポンス形式**：
  - `401 Unauthorized`：未認証
  - `403 Forbidden`：他ユーザーのリソースへのアクセス（Policy拒否）
  - `422 Unprocessable Entity`：バリデーションエラー（Laravel標準 `message` + `errors`）
  - `429 Too Many Requests`：ゲストのAI利用回数制限超過（本人1日3回／全ゲスト合計1日100回）、またはゲストログインの回数制限超過（同一IPから1時間5回）

---

## 2. エンドポイント一覧

### 2.1 認証・ゲスト管理
| Method | Endpoint | 認証 | 説明 |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/auth/register` | 不要 | ユーザー新規登録（初期プリセット12件を自動投入） |
| `POST` | `/api/v1/auth/login` | 不要 | メール・パスワードログイン |
| `POST` | `/api/v1/auth/guest-login` | 不要 | 訪問者専用のゲストユーザーを新規作成し（プリセット12件・うち3件は復習期限到来）、そのままログイン。同一IPから1時間5回まで（超過時429） |
| `POST` | `/api/v1/auth/logout` | 必要 | ログアウト（セッション破棄） |
| `GET` | `/api/v1/auth/me` | 必要 | ログイン中ユーザー情報取得（`is_guest`, 残りAI回数を含む。残りAI回数は「本人の残り」と「全ゲスト合計の残り」のうち少ない方） |
| `POST` | `/api/v1/guest/reset` | 必要 | ゲストユーザー専用：ログイン中ゲスト自身のカード・タグ・復習ログを初期デモ状態へリセット（AI利用記録は対象外。非ゲストは403） |

### 2.2 ダッシュボード
| Method | Endpoint | 認証 | 説明 |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/dashboard` | 必要 | 今日の復習待ち件数、総カード数、ステージ別件数、直近の復習履歴5件、ゲスト残りAI回数（`me` と同じ計算）を取得 |

### 2.3 かみ砕きカード（CRUD・検索）
| Method | Endpoint | 認証 | 説明 |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/cards` | 必要 | カード一覧取得。クエリ：`q`（キーワード）, `category`, `tag_id`, `stage`, `per_page`, `page` |
| `POST` | `/api/v1/cards` | 必要 | カード新規作成（タグ同時紐付け対応・トランザクション実行） |
| `GET` | `/api/v1/cards/{card}` | 必要 | カード詳細取得（Policy認可） |
| `PUT` | `/api/v1/cards/{card}` | 必要 | カード更新（Policy認可・タグ同期） |
| `DELETE` | `/api/v1/cards/{card}` | 必要 | カード削除（Policy認可） |

### 2.4 タグ管理
| Method | Endpoint | 認証 | 説明 |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/tags` | 必要 | ログインユーザーのタグ一覧取得（紐付きカード数 `cards_count` 付き） |
| `POST` | `/api/v1/tags` | 必要 | タグ新規作成 |
| `DELETE` | `/api/v1/tags/{tag}` | 必要 | タグ削除（Policy認可） |

### 2.5 AI自動下書き生成（非同期Queue）
| Method | Endpoint | 認証 | 説明 |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/ai/cards/generate` | 必要 | 元テキストを受け取り、非同期Jobを登録。**HTTP 202 Accepted** と `job_id` を即返却 |
| `GET` | `/api/v1/ai/cards/jobs/{jobId}` | 必要 | ポーリング用エンドポイント。`status` と完了時の下書きJSONを返却（Policy認可） |

### 2.6 忘却曲線レビュー・AI採点
| Method | Endpoint | 認証 | 説明 |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/reviews/today` | 必要 | 復習期限到来カード一覧を取得。クエリ：`mode`（`term_to_explain` / `code_to_explain` / `random`） |
| `POST` | `/api/v1/reviews/{card}/submit` | 必要 | 記述回答を送信 → Gemini APIで採点 → ステージ・次回復習日を更新＆`review_logs`保存 → 結果を返却 |
| `GET` | `/api/v1/reviews/logs` | 必要 | 復習履歴一覧（ページネーション付き） |

---

## 3. 主要リクエスト／レスポンス例

### 3.1 `POST /api/v1/auth/register`（新規登録）
**Request**
```json
{
  "name": "山田太郎",
  "email": "taro@example.com",
  "password": "password123",
  "password_confirmation": "password123"
}
```
- `name`：必須・100文字以内
- `email`：必須・メール形式・登録済みのアドレスは不可
- `password`：必須・8文字以上・`password_confirmation`（画面の「パスワード確認」欄）と一致すること

**Response (`201 Created`)**：登録したユーザーでそのままログイン状態になる（初期プリセット12件を投入済み・今日の復習は0件）
```json
{
  "data": {
    "id": 1,
    "name": "山田太郎",
    "email": "taro@example.com",
    "is_guest": false
  }
}
```

### 3.2 `POST /api/v1/auth/login`（ログイン）
**Request**
```json
{
  "email": "taro@example.com",
  "password": "password123"
}
```
**Response (`200 OK`)**：3.1 と同じ形式のユーザー情報

**Response (`422 Unprocessable Entity`)**：メールアドレス未登録・パスワード違いのどちらでも同じメッセージを返す（登録済みのアドレスを他人に知られないため）
```json
{
  "message": "メールアドレスまたはパスワードが正しくありません。",
  "errors": {
    "email": ["メールアドレスまたはパスワードが正しくありません。"]
  }
}
```

### 3.3 `POST /api/v1/auth/guest-login`（ゲストログイン）
**Request**：本文なし

**Response (`201 Created`)**：訪問者専用のゲストを新しく作り、そのままログイン状態になる（プリセット12件・うち3件が今日の復習）
```json
{
  "data": {
    "id": 42,
    "name": "ゲストユーザー",
    "email": "guest-9d4f1a2b-8c3e-4e11-a761-3b8f91c2a001@example.com",
    "is_guest": true
  }
}
```
**Response (`429 Too Many Requests`)**：同じIPアドレスから1時間に6回目以降。`Retry-After` ヘッダーに、再び使えるまでの秒数が入る
```json
{
  "message": "短時間にゲストログインが続いたため、しばらく時間をおいてから再度お試しください。"
}
```

### 3.4 その他の認証・ゲスト管理API
| Endpoint | 成功時 | 主なエラー |
| :--- | :--- | :--- |
| `POST /api/v1/auth/logout` | `204 No Content`（セッション破棄） | `401`：未ログイン |
| `GET /api/v1/auth/me` | `200 OK`：3.1 と同じ形式のユーザー情報（残りAI回数は PR #4 で追加予定） | `401`：未ログイン |
| `POST /api/v1/guest/reset` | `204 No Content`（自分のカード・タグ・復習履歴を初期状態へ戻す。AI利用記録は残す） | `401`：未ログイン／`403`：ゲスト以外（`"message": "デモデータの初期化は、ゲストユーザーのみ利用できます。"`） |

### 3.5 `POST /api/v1/ai/cards/generate`（非同期生成開始）
**Request**
```json
{
  "input_text": "LaravelのSingle Action Controllerでは __invoke メソッドを使うとルート定義が簡潔になります..."
}
```
**Response (`202 Accepted`)**
```json
{
  "data": {
    "job_id": "9d4f1a2b-8c3e-4e11-a761-3b8f91c2a001",
    "status": "pending"
  }
}
```

### 3.6 `GET /api/v1/ai/cards/jobs/{jobId}`（完了時）
**Response (`200 OK`)**
```json
{
  "data": {
    "job_id": "9d4f1a2b-8c3e-4e11-a761-3b8f91c2a001",
    "status": "completed",
    "draft": {
      "term": "__invoke",
      "plain_summary": "名前を呼ばずに () だけで動く特殊メソッド",
      "usage_context": "1ファイル1処理のコントローラーを作るとき",
      "pitfall": "1つのクラスに複数処理を詰め込みたくなる",
      "category": "laravel",
      "code_example": "class CreateCardController extends Controller\n{\n    public function __invoke(StoreCardRequest $request)\n    {\n        // 処理\n    }\n}",
      "code_explanation": "- public function __invoke: このクラス自体が呼ばれたときに自動で動く入口。\n- StoreCardRequest: 入力チェックを別ファイルに任せて受け取っている。",
      "suggested_tags": ["コントローラー", "設計"]
    },
    "error_message": null
  }
}
```

### 3.7 `POST /api/v1/reviews/{card}/submit`（記述テスト採点）
**Request**
```json
{
  "question_mode": "term_to_explain",
  "user_answer": "クラスに1つだけ処理を書くときに使うメソッドで、ルーティングでメソッド名を書かなくてよくなる"
}
```
**Response (`200 OK`)**
```json
{
  "data": {
    "ai_rating": "perfect",
    "ai_feedback": "的確です！1クラス1責務のコントローラーで使われる点と、ルート定義がシンプルになるメリットの両方を押さえられています。",
    "stage_before": 0,
    "stage_after": 1,
    "next_review_at": "2026-12-06T13:00:00+09:00",
    "card": {
      "id": 12,
      "term": "__invoke",
      "plain_summary": "名前を呼ばずに () だけで動く特殊メソッド",
      "usage_context": "1ファイル1処理のコントローラーを作るとき",
      "pitfall": "1つのクラスに複数処理を詰め込みたくなる",
      "code_example": "...",
      "code_explanation": "..."
    }
  }
}
```

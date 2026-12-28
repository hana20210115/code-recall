# APIエンドポイント設計（Phase 1: MVP）

## 1. 共通仕様
- **ベースURL**：`/api/v1`
- **認証方式**：Laravel Sanctum（SPA Cookie認証）。ログイン前に `GET /sanctum/csrf-cookie` を実行。
- **Content-Type**：`application/json`
- **日時**：ISO 8601 形式の文字列で、UTC（`+00:00`）で返す（例：`"2026-12-18T03:07:11+00:00"`）。日本時間への変換はフロントエンドで行う。
- **エラーレスポンス形式**：
  - `401 Unauthorized`：未認証
  - `403 Forbidden`：他ユーザーのリソースへのアクセス（Policy拒否）
  - `404 Not Found`：存在しないリソース（URL の `{card}` や `{tag}` に存在しないIDを指定したとき）
  - `422 Unprocessable Entity`：バリデーションエラー（Laravel標準 `message` + `errors`）
  - `429 Too Many Requests`：ゲストのAI利用回数制限超過（本人1日3回／全ゲスト合計1日100回）、またはゲストログインの回数制限超過（同一IPから1時間5回）
    - ゲストの AI 回数超過（AI 下書き生成・AI 採点）のときは、次のどちらかの `message` を返す。`Retry-After` ヘッダーには、日本時間の次の 0:00 までの秒数が入る。
      - 本人の上限：「ゲストのAI利用は1日3回までです。今日の回数を使い切ったため、日本時間0時以降に再度お試しください。」
      - 全体の上限：「現在、ゲスト全体のAI利用が今日の上限に達しています。日本時間0時以降に再度お試しください。」
    - AI の利用回数は、リクエストを受け付けた時点（Gemini を呼ぶ前）で1回と数える。Gemini 側で失敗しても回数は戻らない。
  - `503 Service Unavailable`：AI 採点で Gemini の呼び出しに失敗したとき。`message` は「AIによる採点に失敗しました。時間をおいて再試行してください。」。いつ回復するか分からないため、`Retry-After` ヘッダーは付けない。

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
| `GET` | `/api/v1/cards` | 必要 | カード一覧取得（新しい順・ページ分け。`per_page` は初期値20・最大50）。クエリ：`q`（キーワード）, `category`, `tag_id`, `stage`, `per_page`, `page` |
| `POST` | `/api/v1/cards` | 必要 | カード新規作成（タグ同時紐付け対応・トランザクション実行） |
| `GET` | `/api/v1/cards/{card}` | 必要 | カード詳細取得（Policy認可） |
| `PUT` | `/api/v1/cards/{card}` | 必要 | カード更新（Policy認可・タグ同期）。全体の置き換えとして扱い、省略した任意項目は null、タグは送った一覧と同じ状態にそろえる |
| `DELETE` | `/api/v1/cards/{card}` | 必要 | カード削除（Policy認可） |

### 2.4 タグ管理
| Method | Endpoint | 認証 | 説明 |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/tags` | 必要 | ログインユーザーのタグ一覧取得（紐付きカード数 `cards_count` 付き） |
| `POST` | `/api/v1/tags` | 必要 | タグ新規作成 |
| `DELETE` | `/api/v1/tags/{tag}` | 必要 | タグ削除（Policy認可）。カード自体は残り、紐付けだけが外れる |

### 2.5 AI自動下書き生成（非同期Queue）
| Method | Endpoint | 認証 | 説明 |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/ai/cards/generate` | 必要 | 元テキストを受け取り、非同期Jobを登録。**HTTP 202 Accepted** と `job_id` を即返却。ゲストは受付時に AI 利用回数を1回使う（上限超過時429） |
| `GET` | `/api/v1/ai/cards/jobs/{jobId}` | 必要 | ポーリング用エンドポイント。`status` と完了時の下書きJSONを返却（Policy認可） |

### 2.6 忘却曲線レビュー・AI採点
| Method | Endpoint | 認証 | 説明 |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/reviews/today` | 必要 | 復習期限到来カードを、期限の古い順に全件取得。クエリ：`mode`（`term_to_explain` / `code_to_explain` / `random`。省略時は `term_to_explain`） |
| `POST` | `/api/v1/reviews/{card}/submit` | 必要 | 記述回答を送信 → Gemini APIで採点 → ステージ・次回復習日を更新＆`review_logs`保存 → 結果を返却 |
| `GET` | `/api/v1/reviews/logs` | 必要 | 復習履歴一覧（新しい順・ページ分け。`per_page` は初期値20・最大50）。クエリ：`per_page`, `page` |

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
| `GET /api/v1/auth/me` | `200 OK`：3.1 と同じ項目に `remaining_ai_uses` を加えたもの（下の例を参照） | `401`：未ログイン |
| `POST /api/v1/guest/reset` | `204 No Content`（自分のカード・タグ・復習履歴を初期状態へ戻す。AI利用記録は残す） | `401`：未ログイン／`403`：ゲスト以外（`"message": "デモデータの初期化は、ゲストユーザーのみ利用できます。"`） |

**`GET /api/v1/auth/me` のレスポンス例（`200 OK`、ゲストのとき）**
```json
{
  "data": {
    "id": 42,
    "name": "ゲストユーザー",
    "email": "guest-9d4f1a2b-8c3e-4e11-a761-3b8f91c2a001@example.com",
    "is_guest": true,
    "remaining_ai_uses": 2
  }
}
```
- `remaining_ai_uses`：今日あと何回 AI（下書き生成・採点）を使えるか。「本人の残り（1日3回）」と「全ゲスト合計の残り（1日100回）」のうち少ない方で、0 より小さくならない。日本時間 0:00 で戻る。
- 通常ユーザーは回数制限がないので `null` になる。
- `remaining_ai_uses` は `me` だけで返す（register・login・guest-login のレスポンスには含まれない）。

### 3.5 `GET /api/v1/cards`（カード一覧・検索・絞り込み）
**クエリ**（すべて省略可。`?stage=` のように空の値は「絞り込みなし」として扱う）
| クエリ | 決まり | 説明 |
| :--- | :--- | :--- |
| `q` | 文字列・100文字以内 | 用語（`term`）・一言訳（`plain_summary`）・使う場面（`usage_context`）のどれかに含まれるカードに絞る（部分一致・大文字小文字は区別しない。`%` や `_` もただの文字として検索する） |
| `category` | `laravel` / `php` / `react` / `typescript` / `sql` / `git` / `design` / `other` | カテゴリで絞る |
| `tag_id` | 整数 | そのタグが付いたカードに絞る（他人のタグや存在しないタグのIDは、エラーにせず0件を返す） |
| `stage` | 整数・`0`〜`5` | 忘却曲線のステージで絞る |
| `per_page` | 整数・`1`〜`50` | 1ページあたりの件数（省略時は20） |
| `page` | 整数・1以上 | ページ番号（省略時は1） |

**Response (`200 OK`)**：自分のカードだけを新しい順に返す（Laravel 標準のページネーション形式。`links` には今の検索条件が引き継がれる）
```json
{
  "data": [
    {
      "id": 15,
      "term": "with()",
      "plain_summary": "関連する情報を、まとめて先に読み込んでおく",
      "usage_context": "カード一覧で各カードのタグも表示するなど、取得した複数件それぞれの関連データを使うとき。",
      "pitfall": "with() を付けずにループの中で $card->tags を読むと、件数分だけ追加のSQLが発行される（N+1問題）。",
      "category": "laravel",
      "code_example": "$cards = Card::with('tags')->get();",
      "code_explanation": "1行目: カードを取得し、同時に全カード分のタグもまとめて取得する",
      "review_stage": 0,
      "next_review_at": "2026-12-18T03:07:11+00:00",
      "last_reviewed_at": null,
      "tags": [
        { "id": 12, "name": "Eloquent" }
      ],
      "created_at": "2026-12-17T03:07:11+00:00",
      "updated_at": "2026-12-17T03:07:11+00:00"
    }
  ],
  "links": {
    "first": "http://localhost/api/v1/cards?category=laravel&page=1",
    "last": "http://localhost/api/v1/cards?category=laravel&page=1",
    "prev": null,
    "next": null
  },
  "meta": {
    "current_page": 1,
    "from": 1,
    "last_page": 1,
    "links": ["（ページ番号ボタン用のリンク一覧。省略）"],
    "path": "http://localhost/api/v1/cards",
    "per_page": 20,
    "to": 1,
    "total": 1
  }
}
```
- 一覧でも `code_example` などの全項目を返す。表にコード本体を出さないのはフロントエンド側で行う。
- 持ち主の `user_id` は返さない。

**Response (`422 Unprocessable Entity`)**：`category` が8種類以外、`stage` が0〜5以外、`per_page` が1〜50以外など

### 3.6 `POST /api/v1/cards`（作成） ／ `PUT /api/v1/cards/{card}`（更新）
作成と更新で、同じ本文と入力ルールを使う。

**Request**
```json
{
  "term": "with()",
  "plain_summary": "関連する情報を、まとめて先に読み込んでおく",
  "usage_context": "カード一覧で各カードのタグも表示するなど、取得した複数件それぞれの関連データを使うとき。",
  "pitfall": "with() を付けずにループの中で $card->tags を読むと、件数分だけ追加のSQLが発行される（N+1問題）。",
  "category": "laravel",
  "code_example": "$cards = Card::with('tags')->get();",
  "code_explanation": "1行目: カードを取得し、同時に全カード分のタグもまとめて取得する",
  "tags": ["Eloquent", "性能"]
}
```
| 項目 | 決まり |
| :--- | :--- |
| `term` | 必須・120文字以内 |
| `plain_summary` | 必須・255文字以内 |
| `usage_context` | 必須・1000文字以内 |
| `pitfall` | 任意（null 可）・1000文字以内 |
| `category` | 必須・`laravel` / `php` / `react` / `typescript` / `sql` / `git` / `design` / `other` のどれか |
| `code_example` | 任意（null 可）・5000文字以内 |
| `code_explanation` | 任意（null 可）・5000文字以内 |
| `tags` | 任意（省略・`null`・`[]` ならタグなし）・最大10個 |
| `tags.*` | タグ名・必須・50文字以内・同じ名前を2回送れない（大文字小文字の違いだけでも同じ名前とみなす） |

- **タグの付け方**：タグ名で送る。同じユーザーに同じ名前のタグがあれば使い回し、なければ新しく作る（他人のタグは使わない）。カードのタグは、送った一覧と同じ状態にそろえる（一覧にないタグは外れる。外れたタグ自体は残る）。
- **忘却曲線の状態**：`review_stage`・`next_review_at`・`last_reviewed_at` は受け付けない（送っても無視する）。作成時は Stage 0・次回復習は1日後になる。更新では変わらない（変えるのは復習APIだけ）。
- **更新（PUT）は全体の置き換え**：省略した任意項目（`pitfall`・`code_example`・`code_explanation`）は null になり、`tags` を省略するとタグがすべて外れる。画面のフォームからは、いつも全項目を送る。
- カードとタグの保存は、1つのトランザクションで行う（途中で失敗すると、どちらも保存されない）。

**Response (`201 Created`／更新時は `200 OK`)**：3.5 の `data` の1件と同じ形のカード（タグ付き）
```json
{
  "data": {
    "id": 15,
    "term": "with()",
    "...": "（3.5 と同じ項目）",
    "review_stage": 0,
    "next_review_at": "2026-12-18T03:07:11+00:00",
    "last_reviewed_at": null,
    "tags": [
      { "id": 12, "name": "Eloquent" },
      { "id": 13, "name": "性能" }
    ]
  }
}
```

**Response (`422 Unprocessable Entity`)**：必須項目がない、文字数オーバー、カテゴリが8種類以外、タグが11個以上、タグ名の重複など

### 3.7 その他のカードAPI
| Endpoint | 成功時 | 主なエラー |
| :--- | :--- | :--- |
| `GET /api/v1/cards/{card}` | `200 OK`：3.6 と同じ形式のカード（タグ付き） | `401`：未ログイン／`403`：他人のカード／`404`：存在しないID |
| `DELETE /api/v1/cards/{card}` | `204 No Content`（タグとの紐付けと、そのカードの復習履歴も一緒に消える。タグ自体は残る） | `401`：未ログイン／`403`：他人のカード／`404`：存在しないID |

※ `PUT /api/v1/cards/{card}` も、`403`・`404` は同じ。入力チェックは認可より先に行うため、他人のカードに不正な本文を送ると `422` が先に返る（カードの中身は返さず、変更もしない）。

### 3.8 タグAPI
**`GET /api/v1/tags`**：自分のタグを名前順に全件返す（ページ分けなし）。`cards_count` は、そのタグが付いた自分のカードの数。

**Response (`200 OK`)**
```json
{
  "data": [
    { "id": 12, "name": "Eloquent", "cards_count": 1 },
    { "id": 13, "name": "設計", "cards_count": 0 }
  ]
}
```

**`POST /api/v1/tags`**

**Request**
```json
{
  "name": "設計"
}
```
- `name`：必須・50文字以内・自分のタグの中で同じ名前は不可（大文字小文字の違いだけでも同じ名前とみなす）。他人が同じ名前のタグを持っていても作れる。

**Response (`201 Created`)**：一覧と同じ形（作ったばかりなので `cards_count` は 0）
```json
{
  "data": { "id": 13, "name": "設計", "cards_count": 0 }
}
```

**Response (`422 Unprocessable Entity`)**：同じ名前のタグがすでにある場合など（メッセージは PR #11 で日本語化するまで英語）
```json
{
  "message": "The name has already been taken.",
  "errors": {
    "name": ["The name has already been taken."]
  }
}
```

| Endpoint | 成功時 | 主なエラー |
| :--- | :--- | :--- |
| `DELETE /api/v1/tags/{tag}` | `204 No Content`（カード自体は残り、紐付けだけが外れる） | `401`：未ログイン／`403`：他人のタグ／`404`：存在しないID |

### 3.9 `POST /api/v1/ai/cards/generate`（非同期生成開始）
**Request**
```json
{
  "input_text": "LaravelのSingle Action Controllerでは __invoke メソッドを使うとルート定義が簡潔になります..."
}
```
| 項目 | 決まり |
| :--- | :--- |
| `input_text` | 必須・5000文字以内（前後の空白は取り除く。空白だけは不可） |

- **AI 利用回数**：受け付けた時点で1回と数える（1章のとおり、Gemini 側で失敗しても戻らない）。入力チェックが先なので、`422` のときは回数は減らない。
- 下書きはキューの中で作る。結果は 3.10 で、返ってきた `job_id` を使って問い合わせる。

**Response (`202 Accepted`)**：3.10 と同じ形。受付直後なので `status` は必ず `pending`
```json
{
  "data": {
    "job_id": "9d4f1a2b-8c3e-4e11-a761-3b8f91c2a001",
    "status": "pending",
    "draft": null,
    "error_message": null
  }
}
```

| 主なエラー | 内容 |
| :--- | :--- |
| `401` | 未ログイン |
| `422` | `input_text` がない・空白だけ・5001文字以上（メッセージは PR #11 で日本語化するまで英語） |
| `429` | ゲストの AI 利用回数の超過。1章の2種類の `message` と `Retry-After` ヘッダーを返す。ジョブは作られない |

### 3.10 `GET /api/v1/ai/cards/jobs/{jobId}`（ポーリング）
- `{jobId}` には、3.9 で返った `job_id`（UUID）を入れる。
- 記録を読むだけなので、何回呼んでも AI の利用回数は減らない。

| `status` | 意味 | `draft` | `error_message` |
| :--- | :--- | :--- | :--- |
| `pending` | 受け付けて、順番待ち | `null` | `null` |
| `processing` | AI が作成中 | `null` | `null` |
| `completed` | 完了 | 下書き（8項目） | `null` |
| `failed` | 失敗 | `null` | 「AIによる下書きの作成に失敗しました。時間をおいて再試行してください。」 |

- `failed` は自動では再試行しない。画面の「再試行」は新しい依頼（3.9）として送るため、ゲストは AI 利用回数をもう1回使う。
- `draft` の項目：`pitfall`・`code_example`・`code_explanation` は該当なしのとき `null`。`category` は 3.5 の8種類のどれか。`suggested_tags` は最大3個。

**Response (`200 OK`・完了時)**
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

**Response (`200 OK`・失敗時)**
```json
{
  "data": {
    "job_id": "9d4f1a2b-8c3e-4e11-a761-3b8f91c2a001",
    "status": "failed",
    "draft": null,
    "error_message": "AIによる下書きの作成に失敗しました。時間をおいて再試行してください。"
  }
}
```

| 主なエラー | 内容 |
| :--- | :--- |
| `401` | 未ログイン |
| `403` | 他人のジョブ（中身は返さない） |
| `404` | 存在しないID |

### 3.11 `POST /api/v1/reviews/{card}/submit`（記述テスト採点）
**Request**
```json
{
  "question_mode": "term_to_explain",
  "user_answer": "クラスに1つだけ処理を書くときに使うメソッドで、ルーティングでメソッド名を書かなくてよくなる"
}
```
| 項目 | 決まり |
| :--- | :--- |
| `question_mode` | 必須・`term_to_explain` / `code_to_explain` のどちらか。実際に出題されたモード（3.12 の `question_mode`）を送る（`random` は不可） |
| `user_answer` | 必須・2000文字以内（前後の空白は取り除く。空白だけは不可） |

**Response (`200 OK`)**：採点結果と、更新後のカード（正解）を返す
```json
{
  "data": {
    "ai_rating": "perfect",
    "ai_feedback": "的確です！1クラス1責務のコントローラーで使われる点と、ルート定義がシンプルになるメリットの両方を押さえられています。",
    "stage_before": 0,
    "stage_after": 1,
    "next_review_at": "2026-12-21T03:07:11+00:00",
    "card": {
      "id": 12,
      "term": "__invoke",
      "plain_summary": "名前を呼ばずに () だけで動く特殊メソッド",
      "usage_context": "1ファイル1処理のコントローラーを作るとき",
      "pitfall": "1つのクラスに複数処理を詰め込みたくなる",
      "category": "laravel",
      "code_example": "...",
      "code_explanation": "...",
      "review_stage": 1,
      "next_review_at": "2026-12-21T03:07:11+00:00",
      "last_reviewed_at": "2026-12-18T03:07:11+00:00",
      "created_at": "2026-12-17T03:07:11+00:00",
      "updated_at": "2026-12-18T03:07:11+00:00"
    }
  }
}
```
- `ai_rating`：`perfect`（完璧）／`partial`（微妙）／`forgot`（忘れた）のどれか。
- `card` は 3.5 の `data` の1件と同じ項目。ただし `tags` は含まない。
- カードの更新と `review_logs` の保存は、1つのトランザクションで行う（途中で失敗すると、どちらも保存されない）。

**主なエラー**：上から順に判定し、当てはまった時点で止まる

| 順 | ステータス | 内容 | AI 利用回数 |
| :---: | :--- | :--- | :--- |
| 1 | `401` | 未ログイン | 減らない |
| 2 | `404` | 存在しないカード | 減らない |
| 3 | `422` | 入力が不正（`question_mode`・`user_answer`） | 減らない |
| 4 | `403` | 他人のカード | 減らない |
| 5 | `422` | 復習期限が来ていない（`errors.card`）、またはコードがないカードに `code_to_explain` で回答した（`errors.question_mode`） | 減らない |
| 6 | `429` | ゲストの AI 利用回数の超過。1章の2種類の `message` と `Retry-After` ヘッダーを返す | 減らない |
| 7 | `503` | Gemini の採点に失敗した（カードと履歴は変わらない） | 減る |
| 8 | `404`・`422` | 採点中にカードが削除された（`404`）、または同じカードの別の回答が先に保存された（`422`・`errors.card`） | 減る |

**期限が来ていないカードのとき（`422`）**
```json
{
  "message": "このカードは、まだ復習の時期になっていません。",
  "errors": {
    "card": ["このカードは、まだ復習の時期になっていません。"]
  }
}
```
- コードがないカードのときの `message` は「このカードにはコードがないため、コード読解では回答できません。」。

### 3.12 `GET /api/v1/reviews/today`（今日の復習）
**クエリ**
| クエリ | 決まり | 説明 |
| :--- | :--- | :--- |
| `mode` | `term_to_explain` / `code_to_explain` / `random` | 出題モード。省略時や空の値（`?mode=`）は `term_to_explain` |

**Response (`200 OK`)**：復習期限が来た自分のカードを、期限の古い順に全件返す（ページ分けなし。0件なら `data` は `[]`）。次は `mode=code_to_explain` で、2件目がコードのないカードの例
```json
{
  "data": [
    {
      "id": 3,
      "question_mode": "code_to_explain",
      "category": "laravel",
      "review_stage": 0,
      "term": null,
      "code_example": "$cards = Card::with('tags')->get();"
    },
    {
      "id": 7,
      "question_mode": "term_to_explain",
      "category": "design",
      "review_stage": 1,
      "term": "単一責任の原則",
      "code_example": null
    }
  ]
}
```
- `id`：カードのID。回答の送信先（3.11 の `{card}`）に使う。
- `question_mode`：そのカードで実際に出題するモード。`term_to_explain` か `code_to_explain` のどちらかで、`random` は返らない。
- `term`・`code_example`：問題として見せるほうだけに値が入り、もう一方は `null` になる。正解（一言訳など）は返さず、採点後に 3.11 で返す。
- コードがないカード（空白だけを含む）は、どの `mode` を選んでも `term_to_explain` になる。
- **フロントエンドでの注意（PR #10）**：`random` は、呼ぶたびにカード1枚ごとのモードを選び直す。復習の途中で再取得すると問題が変わるため、TanStack Query の自動再取得（画面に戻ったときなど）を止めること。

| 主なエラー | 内容 |
| :--- | :--- |
| `401` | 未ログイン |
| `422` | `mode` が3種類以外 |

### 3.13 `GET /api/v1/reviews/logs`（復習履歴一覧）
**クエリ**（どちらも省略可）
| クエリ | 決まり | 説明 |
| :--- | :--- | :--- |
| `per_page` | 整数・`1`〜`50` | 1ページあたりの件数（省略時は20） |
| `page` | 整数・1以上 | ページ番号（省略時は1） |

**Response (`200 OK`)**：自分の履歴だけを、復習した日時の新しい順に返す。`links` と `meta` は 3.5 と同じ形
```json
{
  "data": [
    {
      "id": 50,
      "question_mode": "term_to_explain",
      "user_answer": "関連データを先にまとめて読むこと",
      "ai_rating": "perfect",
      "ai_feedback": "的確です！",
      "stage_before": 0,
      "stage_after": 1,
      "reviewed_at": "2026-12-18T03:07:11+00:00",
      "card": { "id": 15, "term": "with()" }
    }
  ],
  "links": { "...": "（3.5 と同じ項目）" },
  "meta": { "...": "（3.5 と同じ項目）" }
}
```

| 主なエラー | 内容 |
| :--- | :--- |
| `401` | 未ログイン |
| `422` | `per_page` が1〜50以外、`page` が1未満など |

### 3.14 `GET /api/v1/dashboard`（ダッシュボード）
**Response (`200 OK`)**：自分のデータだけを集計して返す
```json
{
  "data": {
    "due_count": 3,
    "total_cards": 12,
    "stage_counts": [
      { "stage": 0, "count": 10 },
      { "stage": 1, "count": 2 },
      { "stage": 2, "count": 0 },
      { "stage": 3, "count": 0 },
      { "stage": 4, "count": 0 },
      { "stage": 5, "count": 0 }
    ],
    "recent_reviews": [
      {
        "id": 50,
        "question_mode": "term_to_explain",
        "user_answer": "関連データを先にまとめて読むこと",
        "ai_rating": "perfect",
        "ai_feedback": "的確です！",
        "stage_before": 0,
        "stage_after": 1,
        "reviewed_at": "2026-12-18T03:07:11+00:00",
        "card": { "id": 15, "term": "with()" }
      }
    ],
    "remaining_ai_uses": 2
  }
}
```
- `due_count`：今日の復習待ち件数（3.12 で返る件数と同じ条件で数える）。
- `total_cards`：総カード数。
- `stage_counts`：ステージ別件数。0件のステージも含め、いつも Stage 0〜5 の6つを順に返す。定着率（Stage 5 の件数 ÷ 総カード数）はフロントエンドで計算する。
- `recent_reviews`：直近の復習履歴5件（3.13 の `data` と同じ形・同じ順）。なければ `[]`。
- `remaining_ai_uses`：今日の残りAI回数（3.4 の `me` と同じ計算）。通常ユーザーは `null`。

| 主なエラー | 内容 |
| :--- | :--- |
| `401` | 未ログイン |

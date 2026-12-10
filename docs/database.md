# DBテーブル設計（Phase 1: MVP）

## 1. ER図

```mermaid
erDiagram
    users ||--o{ cards : "owns"
    users ||--o{ tags : "owns"
    users ||--o{ ai_generation_jobs : "requests"
    users ||--o{ review_logs : "records"
    users ||--o{ ai_usage_logs : "consumes"
    cards ||--o{ review_logs : "has"
    cards }o--o{ tags : "tagged_with (card_tag)"

    users {
        bigint id PK
        string name
        string email UK
        string password
        boolean is_guest
        timestamp created_at
        timestamp updated_at
    }

    cards {
        bigint id PK
        bigint user_id FK
        string term
        string plain_summary
        text usage_context
        text pitfall
        string category
        text code_example
        text code_explanation
        tinyint review_stage
        timestamp next_review_at
        timestamp last_reviewed_at
        timestamp created_at
        timestamp updated_at
    }

    tags {
        bigint id PK
        bigint user_id FK
        string name
        timestamp created_at
        timestamp updated_at
    }

    card_tag {
        bigint card_id PK,FK
        bigint tag_id PK,FK
    }

    ai_generation_jobs {
        char id PK "UUID"
        bigint user_id FK
        text input_text
        string status
        json result_payload
        text error_message
        timestamp created_at
        timestamp updated_at
    }

    review_logs {
        bigint id PK
        bigint user_id FK
        bigint card_id FK
        string question_mode
        text user_answer
        string ai_rating
        text ai_feedback
        tinyint stage_before
        tinyint stage_after
        timestamp reviewed_at
        timestamp created_at
    }

    ai_usage_logs {
        bigint id PK
        bigint user_id FK
        string action_type
        timestamp created_at
    }
```

---

## 2. テーブル・カラム定義

### 2.1 `users`（ユーザー）
| カラム名 | 型 | NULL | デフォルト | 制約・インデックス | 説明 |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED | NO | AUTO_INCREMENT | PK | ユーザーID |
| `name` | VARCHAR(100) | NO | - | - | 表示名 |
| `email` | VARCHAR(255) | NO | - | UNIQUE | メールアドレス |
| `password` | VARCHAR(255) | NO | - | - | ハッシュ化パスワード |
| `is_guest` | BOOLEAN | NO | `false` | INDEX | ゲストログインで訪問者ごとに作成される一時ユーザーかどうか（期限切れゲストの削除・AI利用の全体上限の集計にも使用） |
| `created_at` | TIMESTAMP | YES | NULL | - | 作成日時 |
| `updated_at` | TIMESTAMP | YES | NULL | - | 更新日時 |

- **ゲストユーザーの作り方**：`CreateGuestUserAction` がゲストログインのたびに1人作成する。
  - `name`：`ゲストユーザー`
  - `email`：`guest-{UUID}@example.com`（`email` は UNIQUE のため毎回異なる値にする。`example.com` は例示用の予約ドメイン）
  - `password`：32文字のランダム文字列をハッシュ化して保存する（ゲストはパスワードでログインしないため、誰にも分からない値にする）
  - 作成から24時間以上経過したゲストは、毎日 04:00 JST に削除される。

### 2.2 `cards`（かみ砕きカード）
| カラム名 | 型 | NULL | デフォルト | 制約・インデックス | 説明 |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED | NO | AUTO_INCREMENT | PK | カードID |
| `user_id` | BIGINT UNSIGNED | NO | - | FK (`users.id` CASCADE), INDEX | 所有ユーザーID |
| `term` | VARCHAR(120) | NO | - | - | 用語・メソッド名（一覧列1） |
| `plain_summary` | VARCHAR(255) | NO | - | - | 一言訳・横文字なし（一覧列2） |
| `usage_context` | TEXT | NO | - | - | 使う場面（一覧列3） |
| `pitfall` | TEXT | YES | NULL | - | よくある罠・NG例（一覧列4） |
| `category` | VARCHAR(50) | NO | `'other'` | INDEX | カテゴリ (`laravel`, `php`, `react`, `typescript`, `sql`, `git`, `design`, `other`) |
| `code_example` | TEXT | YES | NULL | - | 実際のコード（詳細展開） |
| `code_explanation` | TEXT | YES | NULL | - | 行ごとの噛み砕き解説（箇条書きテキスト / 詳細展開） |
| `review_stage` | TINYINT UNSIGNED | NO | `0` | INDEX | 忘却曲線ステージ (`0`〜`5`) |
| `next_review_at` | TIMESTAMP | NO | - | INDEX | 次回復習予定日時 |
| `last_reviewed_at` | TIMESTAMP | YES | NULL | - | 最終復習日時 |
| `created_at` | TIMESTAMP | YES | NULL | - | 作成日時 |
| `updated_at` | TIMESTAMP | YES | NULL | - | 更新日時 |

- **複合インデックス**：`(user_id, next_review_at)`（今日の復習キュー抽出を高速化）、`(user_id, category)`。
- **設計意図**：`code_explanation` をJSON配列ではなく改行付きテキストにすることで、AI生成後のユーザーが通常テキストエリアでストレスなく微修正できるようにしている。

### 2.3 `tags`（タグ）
| カラム名 | 型 | NULL | デフォルト | 制約・インデックス | 説明 |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED | NO | AUTO_INCREMENT | PK | タグID |
| `user_id` | BIGINT UNSIGNED | NO | - | FK (`users.id` CASCADE) | 所有ユーザーID |
| `name` | VARCHAR(50) | NO | - | UNIQUE (`user_id`, `name`) | タグ名（ユーザー内で一意） |
| `created_at` | TIMESTAMP | YES | NULL | - | 作成日時 |
| `updated_at` | TIMESTAMP | YES | NULL | - | 更新日時 |

### 2.4 `card_tag`（カード・タグ中間テーブル）
| カラム名 | 型 | NULL | デフォルト | 制約・インデックス | 説明 |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `card_id` | BIGINT UNSIGNED | NO | - | PK, FK (`cards.id` CASCADE) | カードID |
| `tag_id` | BIGINT UNSIGNED | NO | - | PK, FK (`tags.id` CASCADE) | タグID |

### 2.5 `ai_generation_jobs`（AI下書き非同期ジョブ）
| カラム名 | 型 | NULL | デフォルト | 制約・インデックス | 説明 |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | CHAR(36) | NO | - | PK (UUID) | ジョブID（推測防止のためUUID採用） |
| `user_id` | BIGINT UNSIGNED | NO | - | FK (`users.id` CASCADE), INDEX | リクエストユーザーID |
| `input_text` | TEXT | NO | - | - | ユーザーが入力した元ドキュメント・エラー文 |
| `status` | VARCHAR(20) | NO | `'pending'` | INDEX | `pending` / `processing` / `completed` / `failed` |
| `result_payload` | JSON | YES | NULL | - | AIが生成した下書きカードJSON |
| `error_message` | TEXT | YES | NULL | - | 失敗時のエラー詳細（ユーザー向け安全メッセージ） |
| `created_at` | TIMESTAMP | YES | NULL | - | 作成日時 |
| `updated_at` | TIMESTAMP | YES | NULL | - | 更新日時 |

### 2.6 `review_logs`（復習・AI採点履歴）
| カラム名 | 型 | NULL | デフォルト | 制約・インデックス | 説明 |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED | NO | AUTO_INCREMENT | PK | ログID |
| `user_id` | BIGINT UNSIGNED | NO | - | FK (`users.id` CASCADE), INDEX | ユーザーID |
| `card_id` | BIGINT UNSIGNED | NO | - | FK (`cards.id` CASCADE), INDEX | 対象カードID |
| `question_mode` | VARCHAR(30) | NO | - | - | `term_to_explain` / `code_to_explain` |
| `user_answer` | TEXT | NO | - | - | ユーザーが記述した回答 |
| `ai_rating` | VARCHAR(20) | NO | - | - | `perfect` / `partial` / `forgot` |
| `ai_feedback` | TEXT | NO | - | - | AIからの採点コメント・補足 |
| `stage_before` | TINYINT UNSIGNED | NO | - | - | 復習前のステージ |
| `stage_after` | TINYINT UNSIGNED | NO | - | - | 復習後のステージ |
| `reviewed_at` | TIMESTAMP | NO | - | INDEX | 復習実行日時 |
| `created_at` | TIMESTAMP | YES | NULL | - | 作成日時 |

### 2.7 `ai_usage_logs`（AI利用回数カウント・コスト防御用）
| カラム名 | 型 | NULL | デフォルト | 制約・インデックス | 説明 |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED | NO | AUTO_INCREMENT | PK | ログID |
| `user_id` | BIGINT UNSIGNED | NO | - | FK (`users.id` CASCADE) | ユーザーID |
| `action_type` | VARCHAR(20) | NO | - | - | `generate`（下書き生成） / `grade`（回答採点） |
| `created_at` | TIMESTAMP | NO | CURRENT_TIMESTAMP | INDEX (`user_id`, `created_at`) | 実行日時（ゲスト本人の1日3回制限と、全ゲスト合計の1日100回上限のチェックに使用） |

### 2.8 Laravel標準テーブル
- `jobs`, `failed_jobs`（Laravel Queue Database Driver用）

---

## 3. 初期プリセットデータの管理方針
- `database/data/preset_cards.json` にLaravel／React基礎カード（12件）を単一ソースとして管理する。
- 以下の3箇所から同じ `SeedPresetCardsAction` を呼び出して利用する：
  1. 新規ユーザー登録時（全件の `next_review_at` を翌日に設定）
  2. ゲストログインでゲストユーザーを作成したとき（`CreateGuestUserAction` 経由。先頭3件の `next_review_at` を過去日時に設定し、即座に復習テストを体験可能にする）
  3. ゲストの「デモデータ初期化」実行時（そのゲストのカード・タグ・復習履歴を削除してから、2. と同じく先頭3件を過去日時にして再投入する）
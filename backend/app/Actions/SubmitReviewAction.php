<?php

namespace App\Actions;

use App\Models\Card;
use App\Models\ReviewLog;
use App\Models\User;
use App\Services\AiRateLimiterService;
use App\Services\GeminiClient;
use App\Services\GeminiClientInterface;
use App\Services\SpacedRepetitionService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * 記述回答を AI で採点し、カードのステージ・次回復習日の更新と、復習履歴の保存を行う。
 *
 * カードの持ち主かどうかは、呼び出し元の Controller で確認済みであること。
 */
class SubmitReviewAction
{
    /**
     * 復習期限が来ていないカードに回答したときのメッセージ（二重送信の2件目もこれになる）
     */
    const NOT_DUE_MESSAGE = 'このカードは、まだ復習の時期になっていません。';

    /**
     * コードがないカードに「コード読解」で回答したときのメッセージ
     */
    const NO_CODE_MESSAGE = 'このカードにはコードがないため、コード読解では回答できません。';

    /**
     * Gemini の採点に失敗したときのメッセージ（詳しい原因はログにだけ残し、画面には出さない）
     */
    const GRADE_FAILED_MESSAGE = 'AIによる採点に失敗しました。時間をおいて再試行してください。';

    public function __construct(
        private AiRateLimiterService $aiRateLimiterService,
        private GeminiClientInterface $geminiClient,
        private SpacedRepetitionService $spacedRepetitionService,
    ) {}

    /**
     * @param  User  $user  回答したユーザー（カードの持ち主）
     * @param  Card  $card  回答したカード
     * @param  string  $questionMode  出題モード（term_to_explain / code_to_explain）
     * @param  string  $userAnswer  ユーザーが記述した回答
     * @return ReviewLog 保存した復習履歴（更新後のカードを card に付けて返す）
     *
     * @throws ValidationException 期限前のカード、またはコードがないカードへのコード読解のとき（HTTP 422）
     * @throws ThrottleRequestsException ゲストが本人または全体の上限に達しているとき（HTTP 429）
     * @throws ServiceUnavailableHttpException Gemini の採点に失敗したとき（HTTP 503）
     * @throws ModelNotFoundException 採点中にカードが削除されたとき（HTTP 404）
     */
    public function execute(User $user, Card $card, string $questionMode, string $userAnswer): ReviewLog
    {
        // 採点できない回答で AI の利用回数を減らさないよう、回数を数える前に確かめる
        $this->ensureDue($card);

        if ($questionMode === GeminiClient::MODE_CODE_TO_EXPLAIN && ! $card->hasCodeExample()) {
            throw ValidationException::withMessages(['question_mode' => self::NO_CODE_MESSAGE]);
        }

        $this->aiRateLimiterService->consume($user, AiRateLimiterService::ACTION_GRADE);

        // Gemini は最大20秒かかるので、カードの行をロックしたまま待たないようトランザクションの外で呼ぶ
        // （中で呼ぶと、失敗したときに利用回数の記録まで取り消されてしまう）
        $grade = $this->grade($card, $questionMode, $userAnswer);

        return DB::transaction(function () use ($user, $card, $questionMode, $userAnswer, $grade) {
            // 採点を待つ間にカードが変わっているかもしれないので、行をロックして最新の状態を読み直す
            // （削除されていたら 404 になる）
            $lockedCard = Card::whereKey($card->id)->lockForUpdate()->firstOrFail();

            // 同じカードの回答がほぼ同時に2件来たとき、後の1件をここで止める（ステージが2つ進むのを防ぐ）
            $this->ensureDue($lockedCard);

            $reviewedAt = now();
            $stageBefore = $lockedCard->review_stage;
            $next = $this->spacedRepetitionService->calculateNext($stageBefore, $grade['ai_rating'], $reviewedAt);

            $lockedCard->update([
                'review_stage' => $next['stage'],
                'next_review_at' => $next['next_review_at'],
                'last_reviewed_at' => $reviewedAt,
            ]);

            $reviewLog = new ReviewLog([
                'question_mode' => $questionMode,
                'user_answer' => $userAnswer,
                'ai_rating' => $grade['ai_rating'],
                'ai_feedback' => $grade['ai_feedback'],
                'stage_before' => $stageBefore,
                'stage_after' => $next['stage'],
                'reviewed_at' => $reviewedAt,
            ]);
            // user_id と card_id は一括代入の対象外なので、1つずつ入れる
            $reviewLog->user_id = $user->id;
            $reviewLog->card_id = $lockedCard->id;
            $reviewLog->save();

            // レスポンスで更新後のカードも返せるよう、読み直さずに付けておく
            return $reviewLog->setRelation('card', $lockedCard);
        });
    }

    /**
     * 復習期限が来ていなければ 422 にする
     *
     * @throws ValidationException
     */
    private function ensureDue(Card $card): void
    {
        // Card::scopeDue()（next_review_at <= 今）のちょうど逆の条件
        if ($card->next_review_at->isFuture()) {
            throw ValidationException::withMessages(['card' => self::NOT_DUE_MESSAGE]);
        }
    }

    /**
     * Gemini に採点を頼む。失敗したら原因をログに残し、決まったメッセージの 503 にする
     *
     * @return array{ai_rating: string, ai_feedback: string}
     *
     * @throws ServiceUnavailableHttpException
     */
    private function grade(Card $card, string $questionMode, string $userAnswer): array
    {
        // 429 や DB のエラーも RuntimeException の仲間なので、それらまで 503 にしないよう、囲むのはこの1行だけにする
        try {
            return $this->geminiClient->gradeAnswer($card, $questionMode, $userAnswer);
        } catch (RuntimeException $exception) {
            // 503 の例外は Laravel が自動ではログに残さないので、元の原因を自分で残す
            report($exception);

            throw new ServiceUnavailableHttpException(message: self::GRADE_FAILED_MESSAGE, previous: $exception);
        }
    }
}

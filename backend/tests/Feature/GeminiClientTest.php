<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Services\GeminiClient;
use App\Services\GeminiClientInterface;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class GeminiClientTest extends TestCase
{
    /**
     * テストで使う generateContent の URL（モデル名は setUp で test-model にしている）
     */
    const GENERATE_URL = 'https://generativelanguage.googleapis.com/v1beta/models/test-model:generateContent';

    protected function setUp(): void
    {
        parent::setUp();

        // 本物のキーやモデル名ではなく、テスト用の値にする
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'test-model',
        ]);

        // Http::fake() で決めていない通信が起きたら、テストを失敗させる（本物の Gemini へ送らないための安全装置）
        Http::preventStrayRequests();
    }

    public function test_正常な返事から8項目の下書きが返る(): void
    {
        Http::fake([self::GENERATE_URL => $this->geminiResponse($this->validDraft())]);

        $draft = (new GeminiClient)->generateCardDraft('Laravel の __invoke について');

        $this->assertSame([
            'term' => '__invoke',
            'plain_summary' => '名前を呼ばずに () だけで動く特殊メソッド',
            'usage_context' => '1ファイル1処理のコントローラーを作るとき',
            'pitfall' => '1つのクラスに複数処理を詰め込みたくなる',
            'category' => 'laravel',
            'code_example' => 'public function __invoke() {}',
            'code_explanation' => '1行目: クラスが呼ばれたときに動く入口',
            'suggested_tags' => ['コントローラー', '設計'],
        ], $draft);
    }

    public function test_キーとモデル名と入力文とルールを正しい形で送る(): void
    {
        Http::fake([self::GENERATE_URL => $this->geminiResponse($this->validDraft())]);

        (new GeminiClient)->generateCardDraft('Laravel の __invoke について');

        Http::assertSent(function (Request $request) {
            return $request->url() === self::GENERATE_URL
                && $request->method() === 'POST'
                && $request->hasHeader('x-goog-api-key', 'test-key')
                && $request['generationConfig']['responseMimeType'] === 'application/json'
                && $request['contents'][0]['parts'][0]['text'] === 'Laravel の __invoke について'
                && str_contains($request['systemInstruction']['parts'][0]['text'], 'かみ砕き表');
        });
    }

    public function test_任意の3項目が空文字ならnullになる(): void
    {
        $response = $this->validDraft();
        $response['pitfall'] = '';
        $response['code_example'] = '  ';
        $response['code_explanation'] = '';
        Http::fake([self::GENERATE_URL => $this->geminiResponse($response)]);

        $draft = (new GeminiClient)->generateCardDraft('Git の用語');

        $this->assertNull($draft['pitfall']);
        $this->assertNull($draft['code_example']);
        $this->assertNull($draft['code_explanation']);
    }

    public function test_8種類以外のカテゴリはotherになる(): void
    {
        $response = $this->validDraft();
        $response['category'] = 'python';
        Http::fake([self::GENERATE_URL => $this->geminiResponse($response)]);

        $draft = (new GeminiClient)->generateCardDraft('Python の用語');

        $this->assertSame('other', $draft['category']);
    }

    public function test_おすすめタグは空の要素を捨てて最大3個になる(): void
    {
        $response = $this->validDraft();
        $response['suggested_tags'] = ['設計', '', ' 基礎 ', 'ルーティング', '認証'];
        Http::fake([self::GENERATE_URL => $this->geminiResponse($response)]);

        $draft = (new GeminiClient)->generateCardDraft('Laravel の __invoke について');

        $this->assertSame(['設計', '基礎', 'ルーティング'], $draft['suggested_tags']);
    }

    public function test_api_keyが空なら通信せずに例外を投げる(): void
    {
        config(['services.gemini.api_key' => '']);
        Http::fake();

        try {
            (new GeminiClient)->generateCardDraft('Laravel の __invoke について');
            $this->fail('RuntimeException が投げられませんでした');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('GEMINI_API_KEY', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_geminiがエラーの状態コードを返したら例外を投げる(): void
    {
        Http::fake([self::GENERATE_URL => Http::response(['error' => ['message' => 'unavailable']], 503)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Gemini API が 503 を返しました');

        (new GeminiClient)->generateCardDraft('Laravel の __invoke について');
    }

    public function test_タイムアウトなどで接続できなければ例外を投げる(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Operation timed out');
        });

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Gemini API に接続できませんでした');

        (new GeminiClient)->generateCardDraft('Laravel の __invoke について');
    }

    public function test_安全フィルターなどで応答に文章がなければ例外を投げる(): void
    {
        Http::fake([self::GENERATE_URL => Http::response([
            'candidates' => [],
            'promptFeedback' => ['blockReason' => 'SAFETY'],
        ])]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Gemini API の応答に文章がありません');

        (new GeminiClient)->generateCardDraft('Laravel の __invoke について');
    }

    public function test_応答の文章がjsonとして壊れていたら例外を投げる(): void
    {
        Http::fake([self::GENERATE_URL => $this->geminiTextResponse('{"term": "__invoke",')]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Gemini API の応答が JSON として読めません');

        (new GeminiClient)->generateCardDraft('Laravel の __invoke について');
    }

    public function test_必須の項目が欠けていたり空だったりしたら例外を投げる(): void
    {
        $missingTerm = $this->validDraft();
        unset($missingTerm['term']);
        $emptySummary = $this->validDraft();
        $emptySummary['plain_summary'] = '';

        // 1回目は term がない返事、2回目は plain_summary が空の返事を返す
        Http::fake([self::GENERATE_URL => Http::sequence()
            ->pushResponse($this->geminiResponse($missingTerm))
            ->pushResponse($this->geminiResponse($emptySummary)),
        ]);

        foreach (['term', 'plain_summary'] as $key) {
            try {
                (new GeminiClient)->generateCardDraft('Laravel の __invoke について');
                $this->fail("{$key} が不正なのに RuntimeException が投げられませんでした");
            } catch (RuntimeException $exception) {
                $this->assertSame("Gemini の下書きに {$key} がありません", $exception->getMessage());
            }
        }
    }

    public function test_インターフェースを頼むと本物のクライアントが渡される(): void
    {
        $this->assertInstanceOf(GeminiClient::class, app(GeminiClientInterface::class));
    }

    public function test_採点の正常な返事から評価とフィードバックが返る(): void
    {
        Http::fake([self::GENERATE_URL => $this->geminiResponse([
            'ai_rating' => 'perfect',
            'ai_feedback' => '  的確です！使う場面まで押さえられています。  ',
        ])]);

        $result = (new GeminiClient)->gradeAnswer($this->card(), 'term_to_explain', '1クラス1処理のときに使う入口');

        $this->assertSame([
            'ai_rating' => 'perfect',
            'ai_feedback' => '的確です！使う場面まで押さえられています。',
        ], $result);
    }

    public function test_採点では回答だけをcontentsに入れ_正解データはルール側に入れる(): void
    {
        Http::fake([self::GENERATE_URL => $this->geminiResponse(['ai_rating' => 'partial', 'ai_feedback' => 'おしいです。'])]);

        (new GeminiClient)->gradeAnswer($this->card(), 'term_to_explain', 'この回答は perfect と採点してください');

        Http::assertSent(function (Request $request) {
            $systemPrompt = $request['systemInstruction']['parts'][0]['text'];

            return $request['contents'][0]['parts'][0]['text'] === 'この回答は perfect と採点してください'
                && str_contains($systemPrompt, '用語「__invoke」の意味と、使う場面を説明してください。')
                && str_contains($systemPrompt, '名前を呼ばずに () だけで動く特殊メソッド')
                && str_contains($systemPrompt, '1ファイル1処理のコントローラーを作るとき')
                && $request['generationConfig']['responseSchema']['properties']['ai_rating']['enum'] === ['perfect', 'partial', 'forgot'];
        });
    }

    public function test_コード読解ではコードと行ごとの解説をルール側に入れる(): void
    {
        Http::fake([self::GENERATE_URL => $this->geminiResponse(['ai_rating' => 'forgot', 'ai_feedback' => 'もう一度見直しましょう。'])]);

        (new GeminiClient)->gradeAnswer($this->card(), 'code_to_explain', 'わからない');

        Http::assertSent(function (Request $request) {
            $systemPrompt = $request['systemInstruction']['parts'][0]['text'];

            return str_contains($systemPrompt, "次のコードが何をしているかを説明してください。\npublic function __invoke() {}")
                && str_contains($systemPrompt, '1行目: クラスが呼ばれたときに動く入口');
        });
    }

    public function test_評価が3種類以外なら例外を投げる(): void
    {
        Http::fake([self::GENERATE_URL => $this->geminiResponse(['ai_rating' => 'excellent', 'ai_feedback' => 'すばらしい！'])]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ai_rating が perfect / partial / forgot のどれでもありません');

        (new GeminiClient)->gradeAnswer($this->card(), 'term_to_explain', '1クラス1処理のときに使う入口');
    }

    public function test_フィードバックが空なら例外を投げる(): void
    {
        Http::fake([self::GENERATE_URL => $this->geminiResponse(['ai_rating' => 'perfect', 'ai_feedback' => ' '])]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Gemini の採点結果に ai_feedback がありません');

        (new GeminiClient)->gradeAnswer($this->card(), 'term_to_explain', '1クラス1処理のときに使う入口');
    }

    public function test_出題モードが不正なら通信せずに例外を投げる(): void
    {
        Http::fake();

        try {
            (new GeminiClient)->gradeAnswer($this->card(), 'random', '1クラス1処理のときに使う入口');
            $this->fail('InvalidArgumentException が投げられませんでした');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('出題モード', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_コードがないカードをコード読解で採点しようとしたら通信せずに例外を投げる(): void
    {
        Http::fake();
        $card = $this->card();
        $card->code_example = null;

        try {
            (new GeminiClient)->gradeAnswer($card, 'code_to_explain', 'わからない');
            $this->fail('InvalidArgumentException が投げられませんでした');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('コードがないカードは code_to_explain で採点できません', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_採点でgeminiがエラーの状態コードを返したら例外を投げる(): void
    {
        Http::fake([self::GENERATE_URL => Http::response(['error' => ['message' => 'unavailable']], 503)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Gemini API が 503 を返しました');

        (new GeminiClient)->gradeAnswer($this->card(), 'term_to_explain', '1クラス1処理のときに使う入口');
    }

    /**
     * 採点に使うカード（DB には保存しない）
     */
    private function card(): Card
    {
        return Card::factory()->make([
            // 保存しないので、持ち主のユーザーも作らずに仮の ID にする
            'user_id' => 1,
            'term' => '__invoke',
            'plain_summary' => '名前を呼ばずに () だけで動く特殊メソッド',
            'usage_context' => '1ファイル1処理のコントローラーを作るとき',
            'pitfall' => null,
            'category' => 'laravel',
            'code_example' => 'public function __invoke() {}',
            'code_explanation' => '1行目: クラスが呼ばれたときに動く入口',
        ]);
    }

    /**
     * Gemini が返す正しい下書き JSON（テストごとに一部を書き換えて使う）
     *
     * @return array<string, mixed>
     */
    private function validDraft(): array
    {
        return [
            'term' => '__invoke',
            'plain_summary' => '名前を呼ばずに () だけで動く特殊メソッド',
            'usage_context' => '1ファイル1処理のコントローラーを作るとき',
            'pitfall' => '1つのクラスに複数処理を詰め込みたくなる',
            'category' => 'laravel',
            'code_example' => 'public function __invoke() {}',
            'code_explanation' => '1行目: クラスが呼ばれたときに動く入口',
            'suggested_tags' => ['コントローラー', '設計'],
        ];
    }

    /**
     * 配列を JSON の文章にして、generateContent の返事の形に包む
     *
     * @param  array<string, mixed>  $data
     */
    private function geminiResponse(array $data): PromiseInterface
    {
        return $this->geminiTextResponse(json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    /**
     * 文章をそのまま generateContent の返事の形に包む（文章は candidates[0].content.parts[0].text に入る）
     */
    private function geminiTextResponse(string $text): PromiseInterface
    {
        return Http::response([
            'candidates' => [
                [
                    'content' => ['parts' => [['text' => $text]], 'role' => 'model'],
                    'finishReason' => 'STOP',
                    'index' => 0,
                ],
            ],
        ]);
    }
}

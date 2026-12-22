<?php

namespace Tests\Unit;

use App\Services\SpacedRepetitionService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SpacedRepetitionServiceTest extends TestCase
{
    /**
     * テストで使う「復習した時刻」（どのテストでも同じ値にして、結果を比べやすくする）
     */
    const BASE_TIME = '2026-12-17 03:00:00';

    public function test_新しく作ったカードの次回復習日は1日後になる(): void
    {
        $service = new SpacedRepetitionService;

        $result = $service->firstReviewAt(CarbonImmutable::parse(self::BASE_TIME));

        $this->assertSame('2026-12-18 03:00:00', $result->format('Y-m-d H:i:s'));
    }

    /**
     * docs/requirements.md §3.5 の表（6ステージ × 3評価 = 18パターン）
     *
     * 各行：[今のステージ, 評価, 期待する次のステージ, 期待する次回までの日数]
     *
     * @return array<string, array{int, string, int, int}>
     */
    public static function stageTransitionProvider(): array
    {
        return [
            'Stage0 perfect → Stage1・3日後' => [0, 'perfect', 1, 3],
            'Stage0 partial → Stage0・1日後' => [0, 'partial', 0, 1],
            'Stage0 forgot → Stage0・1日後' => [0, 'forgot', 0, 1],

            'Stage1 perfect → Stage2・7日後' => [1, 'perfect', 2, 7],
            'Stage1 partial → Stage1・3日後' => [1, 'partial', 1, 3],
            'Stage1 forgot → Stage0・1日後' => [1, 'forgot', 0, 1],

            'Stage2 perfect → Stage3・14日後' => [2, 'perfect', 3, 14],
            'Stage2 partial → Stage2・7日後' => [2, 'partial', 2, 7],
            'Stage2 forgot → Stage0・1日後' => [2, 'forgot', 0, 1],

            'Stage3 perfect → Stage4・30日後' => [3, 'perfect', 4, 30],
            'Stage3 partial → Stage3・14日後' => [3, 'partial', 3, 14],
            'Stage3 forgot → Stage0・1日後' => [3, 'forgot', 0, 1],

            'Stage4 perfect → Stage5・30日後' => [4, 'perfect', 5, 30],
            'Stage4 partial → Stage4・30日後' => [4, 'partial', 4, 30],
            'Stage4 forgot → Stage0・1日後' => [4, 'forgot', 0, 1],

            'Stage5 perfect → Stage5・30日後' => [5, 'perfect', 5, 30],
            'Stage5 partial → Stage5・14日後' => [5, 'partial', 5, 14],
            'Stage5 forgot → Stage0・1日後' => [5, 'forgot', 0, 1],
        ];
    }

    #[DataProvider('stageTransitionProvider')]
    public function test_採点結果に応じて次のステージと次回復習日が決まる(
        int $currentStage,
        string $rating,
        int $expectedStage,
        int $expectedDays,
    ): void {
        $service = new SpacedRepetitionService;
        $reviewedAt = CarbonImmutable::parse(self::BASE_TIME);

        $result = $service->calculateNext($currentStage, $rating, $reviewedAt);

        $this->assertSame($expectedStage, $result['stage']);
        $this->assertSame(
            $reviewedAt->addDays($expectedDays)->format('Y-m-d H:i:s'),
            $result['next_review_at']->format('Y-m-d H:i:s'),
        );
    }

    public function test_渡した時刻そのものは書き換えない(): void
    {
        $service = new SpacedRepetitionService;
        // あえて書き換え可能な Carbon（now() が返すのと同じ種類）を渡す
        $reviewedAt = Carbon::parse(self::BASE_TIME);
        $createdAt = Carbon::parse(self::BASE_TIME);

        $service->calculateNext(0, 'perfect', $reviewedAt);
        $service->firstReviewAt($createdAt);

        $this->assertSame(self::BASE_TIME, $reviewedAt->format('Y-m-d H:i:s'));
        $this->assertSame(self::BASE_TIME, $createdAt->format('Y-m-d H:i:s'));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function invalidStageProvider(): array
    {
        return [
            '0より小さい' => [-1],
            '5より大きい' => [6],
        ];
    }

    #[DataProvider('invalidStageProvider')]
    public function test_ステージが0から5の外なら例外を投げる(int $invalidStage): void
    {
        $service = new SpacedRepetitionService;

        $this->expectException(InvalidArgumentException::class);

        $service->calculateNext($invalidStage, 'perfect', CarbonImmutable::parse(self::BASE_TIME));
    }

    public function test_評価が3種類のどれでもなければ例外を投げる(): void
    {
        $service = new SpacedRepetitionService;

        $this->expectException(InvalidArgumentException::class);

        $service->calculateNext(0, 'excellent', CarbonImmutable::parse(self::BASE_TIME));
    }
}

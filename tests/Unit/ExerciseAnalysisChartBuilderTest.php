<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\ExerciseAnalysisChartBuilder;
use PHPUnit\Framework\TestCase;

final class ExerciseAnalysisChartBuilderTest extends TestCase
{
    public function testItUsesDonutChartsForComparableMargins(): void
    {
        $result = $this->buildMetric('gross_margin', [10 => 25.0, 11 => 40.0]);
        $chart = $result[0]['metrics'][0]['chart'];

        $this->assertSame('donut', $chart['type']);
        $this->assertCount(2, $chart['points']);
        $this->assertSame(25.0, $chart['points'][0]['value']);
        $this->assertGreaterThan(0, $chart['points'][0]['arc']);
    }

    public function testItUsesAZeroBasedColumnChartForNegativeComparisons(): void
    {
        $result = $this->buildMetric('current_ratio', [10 => 12.0, 11 => -6.0, 12 => null]);
        $chart = $result[0]['metrics'][0]['chart'];

        $this->assertSame('column', $chart['type']);
        $this->assertCount(2, $chart['points']);
        $this->assertSame('FY2025', $chart['points'][1]['exercise_code']);
        $this->assertTrue($chart['points'][1]['negative']);
        $this->assertGreaterThan(0, $chart['axis_y']);
    }

    public function testItUsesALineChartForTrendsWithAtLeastThreeValues(): void
    {
        $result = $this->buildMetric('asset_turnover', [10 => 0.5, 11 => 0.8, 12 => 0.7]);
        $chart = $result[0]['metrics'][0]['chart'];

        $this->assertSame('line', $chart['type']);
        $this->assertCount(3, $chart['points']);
        $this->assertStringContainsString(',', $chart['polyline_points']);
    }

    public function testItFallsBackToColumnsWhenMarginValuesAreNotPercentages(): void
    {
        $result = $this->buildMetric('net_profit_margin', [10 => -3.0, 11 => 8.0]);

        $this->assertSame('column', $result[0]['metrics'][0]['chart']['type']);
    }

    public function testItDoesNotDrawWithFewerThanTwoAvailableValues(): void
    {
        $result = $this->buildMetric('current_ratio', [10 => null, 11 => 1.5]);

        $this->assertSame([], $result[0]['metrics'][0]['chart']);
    }

    /** @param array<int,float|null> $values
     *  @return array<int,array{id:int,code:string,label:string,metrics:array<int,array{key:string,label:string,unit:string,values:array<int,float|null>,chart:array<string,mixed>}>}>
     */
    private function buildMetric(string $key, array $values): array
    {
        $analyses = [[
            'id' => 1,
            'code' => 'profitability',
            'label' => 'Profitability',
            'metrics' => [[
                'key' => $key,
                'label' => 'Metric',
                'unit' => 'percent',
                'values' => $values,
            ]],
        ]];
        $exercises = [
            ['id' => 10, 'code' => 'FY2024', 'start_date' => '2024-01-01', 'end_date' => '2024-12-31'],
            ['id' => 11, 'code' => 'FY2025', 'start_date' => '2025-01-01', 'end_date' => '2025-12-31'],
            ['id' => 12, 'code' => 'FY2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31'],
        ];

        return (new ExerciseAnalysisChartBuilder())->build($analyses, $exercises);
    }
}

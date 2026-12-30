<?php

declare(strict_types=1);

namespace App\Service;

/** Builds presentation data for the exercise comparison dashboard. */
final class ExerciseAnalysisChartBuilder
{
    /** @var array<int,string> */
    private const DONUT_METRICS = ['gross_margin', 'operating_margin', 'ebitda_margin', 'net_profit_margin'];

    /** @var array<int,string> */
    private const TREND_METRICS = ['asset_turnover', 'inventory_turnover', 'sga_to_revenue', 'return_on_assets', 'return_on_equity'];

    /**
     * @param array<int,array{id:int,code:string,label:string,metrics:array<int,array{key:string,label:string,unit:string,values:array<int,float|null>}>}> $analyses
     * @param array<int,array{id:int,code:string,start_date:string,end_date:string}> $exercises
     * @return array<int,array{id:int,code:string,label:string,metrics:array<int,array{key:string,label:string,unit:string,values:array<int,float|null>,chart:array<string,mixed>}>}>
     */
    public function build(array $analyses, array $exercises): array
    {
        foreach ($analyses as &$analysis) {
            foreach ($analysis['metrics'] as &$metric) {
                $points = [];
                foreach ($exercises as $exercise) {
                    $value = $metric['values'][$exercise['id']] ?? null;
                    if ($value !== null && is_finite($value)) {
                        $points[] = ['exercise_code' => $exercise['code'], 'value' => $value];
                    }
                }

                if (count($points) < 2) {
                    $metric['chart'] = [];
                    continue;
                }

                if (in_array($metric['key'], self::DONUT_METRICS, true) && $this->canBuildDonuts($points)) {
                    $metric['chart'] = $this->buildDonuts($points);
                } elseif (in_array($metric['key'], self::TREND_METRICS, true) && count($points) >= 3) {
                    $metric['chart'] = $this->buildLine($points);
                } else {
                    $metric['chart'] = $this->buildColumns($points);
                }
            }
            unset($metric);
        }
        unset($analysis);

        /** @var array<int,array{id:int,code:string,label:string,metrics:array<int,array{key:string,label:string,unit:string,values:array<int,float|null>,chart:array<string,mixed>}>}> $result */
        $result = $analyses;

        return $result;
    }

    /** @param array<int,array{exercise_code:string,value:float}> $points */
    private function canBuildDonuts(array $points): bool
    {
        foreach ($points as $point) {
            if ($point['value'] < 0 || $point['value'] > 100) {
                return false;
            }
        }

        return true;
    }

    /** @param array<int,array{exercise_code:string,value:float}> $points
     *  @return array<string,mixed>
     */
    private function buildDonuts(array $points): array
    {
        $circumference = 2 * M_PI * 36;
        foreach ($points as &$point) {
            $point['arc'] = $point['value'] / 100 * $circumference;
            $point['circumference'] = $circumference;
        }
        unset($point);

        return ['type' => 'donut', 'points' => $points];
    }

    /** @param array<int,array{exercise_code:string,value:float}> $points
     *  @return array<string,mixed>
     */
    private function buildColumns(array $points): array
    {
        [$minimum, $maximum] = $this->range($points);
        $left = 38.0;
        $top = 12.0;
        $plotWidth = 430.0;
        $plotHeight = 124.0;
        $baseline = $top + $maximum / ($maximum - $minimum) * $plotHeight;
        $slot = $plotWidth / count($points);
        foreach ($points as $index => &$point) {
            $valueY = $top + ($maximum - $point['value']) / ($maximum - $minimum) * $plotHeight;
            $width = min(48.0, $slot * 0.58);
            $point['x'] = $left + $slot * $index + ($slot - $width) / 2;
            $point['width'] = $width;
            $point['y'] = min($baseline, $valueY);
            $point['height'] = max(1.0, abs($baseline - $valueY));
            $point['label_x'] = $left + $slot * $index + $slot / 2;
            $point['negative'] = $point['value'] < 0;
        }
        unset($point);

        return ['type' => 'column', 'points' => $points, 'axis_y' => $baseline];
    }

    /** @param array<int,array{exercise_code:string,value:float}> $points
     *  @return array<string,mixed>
     */
    private function buildLine(array $points): array
    {
        [$minimum, $maximum] = $this->range($points);
        $left = 38.0;
        $top = 12.0;
        $plotWidth = 430.0;
        $plotHeight = 124.0;
        $lastIndex = count($points) - 1;
        $chartPoints = [];
        foreach ($points as $index => $point) {
            $chartPoints[] = [
                'exercise_code' => $point['exercise_code'],
                'value' => $point['value'],
                'x' => $left + $plotWidth * $index / $lastIndex,
                'y' => $top + ($maximum - $point['value']) / ($maximum - $minimum) * $plotHeight,
            ];
        }

        $polyline = [];
        foreach ($chartPoints as $point) {
            $polyline[] = $point['x'] . ',' . $point['y'];
        }

        return [
            'type' => 'line',
            'points' => $chartPoints,
            'axis_y' => $top + $maximum / ($maximum - $minimum) * $plotHeight,
            'polyline_points' => implode(' ', $polyline),
        ];
    }

    /** @param array<int,array{exercise_code:string,value:float}> $points
     *  @return array{0:float,1:float}
     */
    private function range(array $points): array
    {
        $values = array_column($points, 'value');
        $minimum = min(0.0, min($values));
        $maximum = max(0.0, max($values));
        if ($minimum === $maximum) {
            $maximum = 1.0;
        }

        return [$minimum, $maximum];
    }
}

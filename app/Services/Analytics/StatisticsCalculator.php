<?php

namespace App\Services\Analytics;

/**
 * Descriptive and inferential statistics used across the analytics engine.
 *
 * Pure PHP with no framework dependencies. Every method returns null when the
 * statistic is undefined for the given sample (for example an empty sample, or a
 * standard deviation with fewer than two observations) instead of failing.
 */
final class StatisticsCalculator
{
    /**
     * @param  array<int|string, float|int>  $values
     */
    public static function mean(array $values): ?float
    {
        $count = count($values);

        if ($count === 0) {
            return null;
        }

        return array_sum($values) / $count;
    }

    /**
     * Median; for an even sample size, the mean of the two middle values.
     *
     * @param  array<int|string, float|int>  $values
     */
    public static function median(array $values): ?float
    {
        return self::quantile($values, 0.5);
    }

    /**
     * @param  array<int|string, float|int>  $values
     */
    public static function min(array $values): ?float
    {
        return $values === [] ? null : (float) min($values);
    }

    /**
     * @param  array<int|string, float|int>  $values
     */
    public static function max(array $values): ?float
    {
        return $values === [] ? null : (float) max($values);
    }

    /**
     * Sample standard deviation (denominator n − 1). Requires at least two observations.
     *
     * @param  array<int|string, float|int>  $values
     */
    public static function standardDeviation(array $values): ?float
    {
        $count = count($values);

        if ($count < 2) {
            return null;
        }

        $mean = array_sum($values) / $count;
        $sumOfSquares = 0.0;

        foreach ($values as $value) {
            $sumOfSquares += ($value - $mean) ** 2;
        }

        return sqrt($sumOfSquares / ($count - 1));
    }

    /**
     * Quantile using linear interpolation between closest ranks
     * (Hyndman & Fan type 7, as used by Excel QUARTILE.INC and NumPy's default).
     *
     * @param  array<int|string, float|int>  $values
     */
    public static function quantile(array $values, float $probability): ?float
    {
        $count = count($values);

        if ($count === 0 || $probability < 0 || $probability > 1) {
            return null;
        }

        $sorted = array_map('floatval', array_values($values));
        sort($sorted);

        $position = ($count - 1) * $probability;
        $lowerIndex = (int) floor($position);
        $upperIndex = (int) ceil($position);
        $fraction = $position - $lowerIndex;

        return $sorted[$lowerIndex] + $fraction * ($sorted[$upperIndex] - $sorted[$lowerIndex]);
    }

    /**
     * @param  array<int|string, float|int>  $values
     * @return array{q1: float, median: float, q3: float, iqr: float}|null
     */
    public static function quartiles(array $values): ?array
    {
        if ($values === []) {
            return null;
        }

        $q1 = (float) self::quantile($values, 0.25);
        $q3 = (float) self::quantile($values, 0.75);

        return [
            'q1' => $q1,
            'median' => (float) self::quantile($values, 0.5),
            'q3' => $q3,
            'iqr' => $q3 - $q1,
        ];
    }

    /**
     * Tukey fences: values below Q1 − k·IQR or above Q3 + k·IQR are outliers.
     *
     * @param  array<int|string, float|int>  $values
     * @return array{q1: float, q3: float, iqr: float, lower: float, upper: float}|null
     */
    public static function iqrBounds(array $values, float $multiplier = 1.5): ?array
    {
        $quartiles = self::quartiles($values);

        if ($quartiles === null) {
            return null;
        }

        return [
            'q1' => $quartiles['q1'],
            'q3' => $quartiles['q3'],
            'iqr' => $quartiles['iqr'],
            'lower' => $quartiles['q1'] - $multiplier * $quartiles['iqr'],
            'upper' => $quartiles['q3'] + $multiplier * $quartiles['iqr'],
        ];
    }

    /**
     * Standard score; undefined when the standard deviation is zero or missing.
     */
    public static function zScore(float $value, ?float $mean, ?float $standardDeviation): ?float
    {
        if ($mean === null || $standardDeviation === null || $standardDeviation <= 0.0) {
            return null;
        }

        return ($value - $mean) / $standardDeviation;
    }

    /**
     * Largest |z| attainable in a sample of size n when using the sample standard deviation: (n − 1) / √n.
     */
    public static function maximumAttainableZScore(int $sampleSize): ?float
    {
        if ($sampleSize < 2) {
            return null;
        }

        return ($sampleSize - 1) / sqrt($sampleSize);
    }

    /**
     * Pearson product-moment correlation coefficient.
     *
     * Returns null for mismatched or too-small samples (n < 3) and when either variable has zero variance.
     *
     * @param  list<float|int>  $x
     * @param  list<float|int>  $y
     */
    public static function pearson(array $x, array $y): ?float
    {
        $count = count($x);

        if ($count !== count($y) || $count < 3) {
            return null;
        }

        $meanX = array_sum($x) / $count;
        $meanY = array_sum($y) / $count;
        $covariance = 0.0;
        $varianceX = 0.0;
        $varianceY = 0.0;

        for ($i = 0; $i < $count; $i++) {
            $deltaX = $x[$i] - $meanX;
            $deltaY = $y[$i] - $meanY;
            $covariance += $deltaX * $deltaY;
            $varianceX += $deltaX ** 2;
            $varianceY += $deltaY ** 2;
        }

        if ($varianceX <= 0.0 || $varianceY <= 0.0) {
            return null;
        }

        $coefficient = $covariance / sqrt($varianceX * $varianceY);

        return max(-1.0, min(1.0, $coefficient));
    }

    /**
     * Least-squares slope of values against their position (0, 1, 2, …): the average change per step.
     *
     * @param  list<float|int>  $values
     */
    public static function linearSlope(array $values): ?float
    {
        $count = count($values);

        if ($count < 2) {
            return null;
        }

        $meanX = ($count - 1) / 2;
        $meanY = array_sum($values) / $count;
        $numerator = 0.0;
        $denominator = 0.0;

        foreach (array_values($values) as $index => $value) {
            $numerator += ($index - $meanX) * ($value - $meanY);
            $denominator += ($index - $meanX) ** 2;
        }

        return $denominator > 0.0 ? $numerator / $denominator : null;
    }

    /**
     * Full descriptive summary of a sample.
     *
     * @param  array<int|string, float|int>  $values
     * @return array{count: int, mean: float|null, median: float|null, min: float|null, max: float|null, std_dev: float|null, q1: float|null, q3: float|null, iqr: float|null}
     */
    public static function describe(array $values): array
    {
        $quartiles = self::quartiles($values);

        return [
            'count' => count($values),
            'mean' => self::mean($values),
            'median' => self::median($values),
            'min' => self::min($values),
            'max' => self::max($values),
            'std_dev' => self::standardDeviation($values),
            'q1' => $quartiles['q1'] ?? null,
            'q3' => $quartiles['q3'] ?? null,
            'iqr' => $quartiles['iqr'] ?? null,
        ];
    }

    /**
     * Descriptive summary with every statistic rounded for presentation.
     *
     * @param  array<int|string, float|int>  $values
     * @return array{count: int, mean: float|null, median: float|null, min: float|null, max: float|null, std_dev: float|null, q1: float|null, q3: float|null, iqr: float|null}
     */
    public static function describeRounded(array $values, int $precision = 2): array
    {
        return array_map(
            fn (int|float|null $value): int|float|null => is_float($value) ? round($value, $precision) : $value,
            self::describe($values),
        );
    }

    /**
     * Frequency distribution in fixed-width bins; the final bin includes the upper bound.
     *
     * @param  array<int|string, float|int>  $values
     * @return list<array{label: string, from: float, to: float, count: int}>
     */
    public static function histogram(array $values, float $binWidth = 10.0, float $lowerBound = 0.0, float $upperBound = 100.0): array
    {
        $binCount = (int) ceil(($upperBound - $lowerBound) / $binWidth);
        $bins = [];

        for ($i = 0; $i < $binCount; $i++) {
            $from = $lowerBound + $i * $binWidth;
            $to = min($upperBound, $from + $binWidth);
            $isLast = $i === $binCount - 1;
            $bins[] = [
                'label' => sprintf('%s–%s', self::formatBound($from), self::formatBound($isLast ? $to : $to - 1)),
                'from' => $from,
                'to' => $to,
                'count' => 0,
            ];
        }

        foreach ($values as $value) {
            if ($value < $lowerBound || $value > $upperBound) {
                continue;
            }

            $index = min($binCount - 1, (int) floor(($value - $lowerBound) / $binWidth));
            $bins[$index]['count']++;
        }

        return $bins;
    }

    /**
     * Round a nullable statistic for presentation.
     */
    public static function round(?float $value, int $precision = 2): ?float
    {
        return $value === null ? null : round($value, $precision);
    }

    private static function formatBound(float $value): string
    {
        return fmod($value, 1.0) === 0.0 ? (string) (int) $value : (string) $value;
    }
}

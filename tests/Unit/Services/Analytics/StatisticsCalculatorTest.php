<?php

use App\Services\Analytics\StatisticsCalculator;

it('calculates the mean', function () {
    expect(StatisticsCalculator::mean([10, 20, 30, 40]))->toBe(25.0);
});

it('takes the middle value as the median of an odd-sized sample', function () {
    expect(StatisticsCalculator::median([7, 1, 3]))->toBe(3.0);
});

it('averages the two middle values as the median of an even-sized sample', function () {
    expect(StatisticsCalculator::median([4, 1, 3, 2]))->toBe(2.5);
});

it('returns null for statistics of an empty sample', function () {
    expect(StatisticsCalculator::mean([]))->toBeNull()
        ->and(StatisticsCalculator::median([]))->toBeNull()
        ->and(StatisticsCalculator::min([]))->toBeNull()
        ->and(StatisticsCalculator::quartiles([]))->toBeNull();
});

it('uses the sample standard deviation with n minus 1', function () {
    expect(StatisticsCalculator::standardDeviation([2, 4, 4, 4, 5, 5, 7, 9]))->toEqualWithDelta(2.13809, 0.00001);
});

it('returns no standard deviation for fewer than two observations', function () {
    expect(StatisticsCalculator::standardDeviation([42]))->toBeNull();
});

it('interpolates quartiles like Excel QUARTILE.INC', function () {
    $quartiles = StatisticsCalculator::quartiles([1, 2, 3, 4, 5, 6, 7, 8, 9, 10]);

    expect($quartiles['q1'])->toBe(3.25)
        ->and($quartiles['median'])->toBe(5.5)
        ->and($quartiles['q3'])->toBe(7.75)
        ->and($quartiles['iqr'])->toBe(4.5);
});

it('places Tukey fences 1.5 IQR beyond the quartiles', function () {
    $bounds = StatisticsCalculator::iqrBounds([1, 2, 3, 4, 5, 6, 7, 8, 9, 10]);

    expect($bounds['lower'])->toBe(-3.5)
        ->and($bounds['upper'])->toBe(14.5);
});

it('returns no z-score when the standard deviation is zero', function () {
    expect(StatisticsCalculator::zScore(5, 5.0, 0.0))->toBeNull()
        ->and(StatisticsCalculator::zScore(7, 5.0, 2.0))->toBe(1.0);
});

it('computes the largest attainable z-score for a sample size', function () {
    expect(StatisticsCalculator::maximumAttainableZScore(10))->toEqualWithDelta(2.846, 0.001);
});

it('calculates a perfect positive Pearson correlation', function () {
    expect(StatisticsCalculator::pearson([1, 2, 3, 4], [2, 4, 6, 8]))->toEqualWithDelta(1.0, 1e-9);
});

it('calculates a negative Pearson correlation', function () {
    expect(StatisticsCalculator::pearson([1, 2, 3, 4, 5], [5, 4, 3, 2, 1]))->toEqualWithDelta(-1.0, 1e-9)
        ->and(StatisticsCalculator::pearson([1, 2, 3, 4, 5], [2, 1, 4, 3, 5]))->toEqualWithDelta(0.8, 1e-9);
});

it('returns no correlation when a variable has zero variance or the sample is too small', function () {
    expect(StatisticsCalculator::pearson([1, 2, 3], [5, 5, 5]))->toBeNull()
        ->and(StatisticsCalculator::pearson([1, 2], [3, 4]))->toBeNull()
        ->and(StatisticsCalculator::pearson([1, 2, 3], [1, 2]))->toBeNull();
});

it('fits the least-squares slope per step', function () {
    expect(StatisticsCalculator::linearSlope([50, 60, 70]))->toBe(10.0)
        ->and(StatisticsCalculator::linearSlope([50]))->toBeNull();
});

it('counts values into ten-point bins with an inclusive final bin', function () {
    $bins = StatisticsCalculator::histogram([0, 9.99, 10, 55, 100]);

    expect($bins)->toHaveCount(10)
        ->and($bins[0])->toMatchArray(['label' => '0–9', 'count' => 2])
        ->and($bins[1]['count'])->toBe(1)
        ->and($bins[5]['count'])->toBe(1)
        ->and($bins[9])->toMatchArray(['label' => '90–100', 'count' => 1]);
});

<?php

use App\Services\AI\GroundingContext;
use App\Services\Analytics\GapSeverityClassifier;

function groundingContext(): GroundingContext
{
    return new GroundingContext(
        payload: ['overall' => ['average_percentage' => 48.62, 'difference_from_class_pp' => -12.4], 'notes' => ['Risk score of 41.3']],
        subjects: ['mathematics' => ['name' => 'Mathematics', 'average' => 48.62]],
        topics: ['mathematics|algebra' => ['subject' => 'Mathematics', 'topic' => 'Algebra', 'average' => 42.0, 'class_average' => 61.5]],
        classifier: new GapSeverityClassifier(70, 60, 40),
    );
}

it('accepts figures that are correct roundings of supplied values', function () {
    expect(groundingContext()->ungroundedFigures('The average is 48.6% (about 49%), 12.4 pp below the class; risk 41.3 percent.'))->toBe([]);
});

it('flags figures that do not appear in the supplied data', function () {
    expect(groundingContext()->ungroundedFigures('The average is 52% and attendance is 91.5%.'))->toBe(['52', '91.5']);
});

it('ignores numbers that are not percentages', function () {
    expect(groundingContext()->ungroundedFigures('Practise 10 questions a day for 2 weeks.'))->toBe([]);
});

it('matches topics case-insensitively and by unique topic name', function () {
    $context = groundingContext();

    expect($context->topic('MATHEMATICS', 'algebra')['average'])->toBe(42.0)
        ->and($context->topic('Maths', 'Algebra')['subject'])->toBe('Mathematics')
        ->and($context->topic('Mathematics', 'Calculus'))->toBeNull();
});

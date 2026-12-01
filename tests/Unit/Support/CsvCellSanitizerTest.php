<?php

use App\Support\CsvCellSanitizer;

it('neutralises cells that a spreadsheet would treat as formulas', function (string $value) {
    expect(CsvCellSanitizer::sanitize($value))->toBe("'".$value);
})->with([
    '=HYPERLINK("http://example.com","x")',
    '+SUM(A1:A2)',
    '-1+2',
    '@cmd',
    "\t=1",
    "\r=1",
]);

it('leaves numbers, plain text and non-strings unchanged', function (mixed $value) {
    expect(CsvCellSanitizer::sanitize($value))->toBe($value);
})->with([
    '-5.5',
    '+3',
    'Asha Rao',
    '',
    12,
    null,
]);

it('sanitises every cell of a row', function () {
    expect(CsvCellSanitizer::sanitizeRow(['=1+1', 'ok', 3]))->toBe(["'=1+1", 'ok', 3]);
});

<?php

use App\Support\WritableSqliteDatabase;

beforeEach(function () {
    $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'writable-sqlite-'.bin2hex(random_bytes(6));
    $this->deployment = $this->root.DIRECTORY_SEPARATOR.'deployment';
    $this->temporary = $this->root.DIRECTORY_SEPARATOR.'temporary';
    $this->copy = $this->temporary.DIRECTORY_SEPARATOR.'bundled.sqlite';

    mkdir($this->deployment, 0755, true);
    mkdir($this->temporary, 0755);
    file_put_contents($this->deployment.DIRECTORY_SEPARATOR.'bundled.sqlite', 'bundled data');
});

afterEach(function () {
    foreach ([$this->deployment, $this->temporary] as $directory) {
        chmod($directory, 0755);
        array_map(unlink(...), glob($directory.DIRECTORY_SEPARATOR.'*'));
        rmdir($directory);
    }

    rmdir($this->root);
});

it('connects to the configured database when it can be written', function () {
    $path = (new WritableSqliteDatabase($this->temporary))->path('bundled.sqlite', $this->deployment);

    expect($path)->toBe('bundled.sqlite')
        ->and(file_exists($this->copy))->toBeFalse();
});

it('copies a database on a read-only filesystem to the temporary directory', function () {
    chmod($this->deployment, 0555);

    $path = (new WritableSqliteDatabase($this->temporary))->path('bundled.sqlite', $this->deployment);

    expect($path)->toBe($this->copy)
        ->and(file_get_contents($this->copy))->toBe('bundled data')
        ->and(is_writable($this->copy))->toBeTrue()
        ->and(glob($this->temporary.DIRECTORY_SEPARATOR.'*.partial'))->toBe([]);
});

it('keeps using the existing copy so earlier writes survive', function () {
    chmod($this->deployment, 0555);
    file_put_contents($this->copy, 'bundled data and a saved recommendation');

    $path = (new WritableSqliteDatabase($this->temporary))->path($this->deployment.DIRECTORY_SEPARATOR.'bundled.sqlite', $this->root);

    expect($path)->toBe($this->copy)
        ->and(file_get_contents($this->copy))->toBe('bundled data and a saved recommendation');
});

it('falls back to the configured database when no copy can be made', function () {
    chmod($this->deployment, 0555);
    chmod($this->temporary, 0555);

    expect((new WritableSqliteDatabase($this->temporary))->path('bundled.sqlite', $this->deployment))->toBe('bundled.sqlite');
});

it('leaves in-memory and missing databases unchanged', function (string $configuredPath) {
    chmod($this->deployment, 0555);

    expect((new WritableSqliteDatabase($this->temporary))->path($configuredPath, $this->deployment))->toBe($configuredPath)
        ->and(file_exists($this->copy))->toBeFalse();
})->with([
    'in-memory' => ':memory:',
    'missing file' => 'missing.sqlite',
]);

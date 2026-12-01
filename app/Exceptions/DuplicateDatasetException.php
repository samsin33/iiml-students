<?php

namespace App\Exceptions;

use App\Models\ImportBatch;
use RuntimeException;

/**
 * The exact same file (by SHA-256) has already been imported successfully.
 */
class DuplicateDatasetException extends RuntimeException
{
    public function __construct(public readonly ImportBatch $existingBatch)
    {
        parent::__construct(sprintf(
            'This file has already been imported as import #%d ("%s"). Delete that import first if you want to import it again.',
            $existingBatch->id,
            $existingBatch->original_filename,
        ));
    }
}

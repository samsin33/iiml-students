<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An unexpected failure while saving an import. The transaction was rolled back, so nothing was stored.
 */
class ImportProcessingException extends RuntimeException
{
    public function __construct(public readonly int $importBatchId, ?\Throwable $previous = null)
    {
        parent::__construct(
            'The import could not be saved because of an unexpected error. No records were imported; please try again.',
            previous: $previous,
        );
    }
}

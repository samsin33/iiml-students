<?php

namespace App\Services\AI\Exceptions;

/**
 * The model does not exist or is no longer offered to this API key (HTTP 404).
 * Other models can still answer, so the provider moves on to the next configured model.
 */
class AiModelNotFoundException extends AiRequestRejectedException {}

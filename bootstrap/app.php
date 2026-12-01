<?php

use App\Exceptions\DuplicateDatasetException;
use App\Exceptions\ImportProcessingException;
use App\Services\AI\Exceptions\AiException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //$middleware->trustProxies(at: '*');
        $middleware->throttleApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->dontReport([AiException::class, DuplicateDatasetException::class]);

        $exceptions->render(fn (AiException $exception) => response()->json([
            'message' => $exception->getMessage(),
            'code' => $exception->errorCode(),
            'retryable' => $exception->retryable(),
            'fallback_available' => true,
        ], $exception->status()));

        $exceptions->render(fn (DuplicateDatasetException $exception) => response()->json([
            'message' => $exception->getMessage(),
            'code' => 'duplicate_file',
            'existing_import_id' => $exception->existingBatch->id,
        ], 409));

        $exceptions->render(fn (ImportProcessingException $exception) => response()->json([
            'message' => $exception->getMessage(),
            'code' => 'import_failed',
            'import_id' => $exception->importBatchId,
        ], 500));

        $exceptions->render(fn (LockTimeoutException $exception, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Another import or deletion is in progress. Please try again in a moment.', 'code' => 'busy'], 409)
            : null);

        $exceptions->render(fn (NotFoundHttpException $exception, Request $request) => $request->is('api/*') && $exception->getPrevious() instanceof ModelNotFoundException
            ? response()->json(['message' => 'The requested record was not found.'], 404)
            : null);
    })->create();

<?php

namespace App\Providers;

use App\Services\AI\Contracts\AiProvider;
use App\Services\AI\GeminiService;
use App\Services\Analytics\TrendClassifier;
use App\Support\Pseudonymizer;
use App\Support\WritableSqliteDatabase;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->useWritableSqliteDatabase();

        $this->app->bind(TrendClassifier::class, fn (): TrendClassifier => new TrendClassifier(
            minimumAssessments: (int) config('analyzer.trend.min_assessments'),
            changeThreshold: (float) config('analyzer.trend.change_threshold'),
            tolerance: (float) config('analyzer.trend.tolerance'),
        ));

        $this->app->bind(Pseudonymizer::class, fn (): Pseudonymizer => new Pseudonymizer((string) config('app.key')));

        $this->app->bind(AiProvider::class, fn ($app): AiProvider => match (config('analyzer.ai.provider')) {
            'gemini' => $app->make(GeminiService::class),
            default => throw new InvalidArgumentException(sprintf('Unsupported AI provider "%s".', config('analyzer.ai.provider'))),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('imports', fn (Request $request): Limit => Limit::perMinute(20)->by($request->ip()));
        RateLimiter::for('ai', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));
    }

    /**
     * Points the default SQLite connection at a writable copy of the database when the deployment's
     * filesystem is read-only (Vercel); otherwise saving AI results, settings and imports fails.
     */
    private function useWritableSqliteDatabase(): void
    {
        $connection = 'database.connections.'.config('database.default');

        if (config($connection.'.driver') !== 'sqlite') {
            return;
        }

        $configuredPath = (string) config($connection.'.database');
        $writablePath = (new WritableSqliteDatabase(sys_get_temp_dir()))->path($configuredPath, base_path());

        if ($writablePath !== $configuredPath) {
            config([$connection.'.database' => $writablePath]);
        }
    }
}

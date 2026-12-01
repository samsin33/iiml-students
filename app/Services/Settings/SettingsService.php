<?php

namespace App\Services\Settings;

use App\Models\ApplicationSetting;
use Illuminate\Support\Facades\DB;

/**
 * Resolves analysis settings: values saved on the Settings page override config/analyzer.php defaults.
 */
class SettingsService
{
    public const KEYS = [
        'institution_name',
        'academic_benchmark',
        'attendance_threshold',
        'assignment_threshold',
        'excellence_threshold',
        'risk_components',
        'risk_categories',
        'gap_severity',
        'ai_enabled',
    ];

    private ?AnalyzerSettings $resolved = null;

    public function current(): AnalyzerSettings
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $saved = ApplicationSetting::query()
            ->whereIn('key', self::KEYS)
            ->pluck('value', 'key')
            ->all();

        return $this->resolved = AnalyzerSettings::fromArray(array_replace($this->defaults(), $saved));
    }

    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return config('analyzer.defaults');
    }

    /**
     * Persist validated settings.
     *
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): AnalyzerSettings
    {
        DB::transaction(function () use ($values): void {
            foreach (array_intersect_key($values, array_flip(self::KEYS)) as $key => $value) {
                ApplicationSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
        });

        $this->resolved = null;

        return $this->current();
    }

    /**
     * Remove all saved overrides so the configuration defaults apply again.
     */
    public function reset(): AnalyzerSettings
    {
        ApplicationSetting::query()->whereIn('key', self::KEYS)->delete();
        $this->resolved = null;

        return $this->current();
    }

    /**
     * Advanced, read-only parameters from config/analyzer.php.
     *
     * @return array{trend: array<string, int|float>, anomaly: array<string, int|float>, correlation: array<string, int|float>}
     */
    public function advancedParameters(): array
    {
        return [
            'trend' => config('analyzer.trend'),
            'anomaly' => config('analyzer.anomaly'),
            'correlation' => config('analyzer.correlation'),
        ];
    }
}

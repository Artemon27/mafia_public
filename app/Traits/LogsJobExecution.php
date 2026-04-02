<?php

namespace App\Traits;

use Illuminate\Support\Facades\Log;

trait LogsJobExecution
{
    /**
     * Log job start with optional debug info
     */
    protected function logJobStart(string $jobName): float
    {
        $startTime = microtime(true);

        if ($this->shouldLogDebug()) {
            Log::info("🚀 Starting {$jobName}");
        }

        return $startTime;
    }

    /**
     * Log job completion with execution time
     */
    protected function logJobSuccess(string $jobName, float $startTime, string $details = ''): void
    {
        $executionTime = round((microtime(true) - $startTime) * 1000, 2);

        if ($this->shouldLogDebug()) {
            Log::info("✅ {$jobName} completed successfully{$details} in {$executionTime}ms");
        } else {
            // Всегда логируем базовую информацию, но без времени выполнения
            Log::info("✅ {$jobName} completed successfully{$details}");
        }
    }

    /**
     * Log job failure with execution time
     */
    protected function logJobError(string $jobName, float $startTime, \Exception $e): void
    {
        $executionTime = round((microtime(true) - $startTime) * 1000, 2);

        if ($this->shouldLogDebug()) {
            Log::error("❌ {$jobName} failed after {$executionTime}ms: " . $e->getMessage());
        } else {
            Log::error("❌ {$jobName} failed: " . $e->getMessage());
        }
    }

    /**
     * Check if debug logging is enabled
     */
    private function shouldLogDebug(): bool
    {
        return config('app.scheduler_debug_logs', false) ||
               env('SCHEDULER_DEBUG_LOGS', false) === 'true' ||
               env('SCHEDULER_DEBUG_LOGS', false) === true;
    }
}

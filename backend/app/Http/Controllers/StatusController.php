<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Health check for the status page: does the application and the database
 * answer, plus the versions of the API and the app and the build that runs (public, no secrets).
 * No database name and no error details.
 */
class StatusController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $database = $this->databaseAnswers() ? 'ok' : 'error';

        return response()->json([
            'backend' => 'ok',
            'database' => $database,
            'checkedAt' => now()->toIso8601String(),
            'apiVersion' => (string) config('api.version'),
            // The version of the interface (frontend/app/data/versions.json), and the build that runs (Auftrag 96 C).
            'appVersion' => config('build.version'),
            'siteName' => (string) config('api.site_name'),
            'build' => [
                'version' => config('build.version'),
                'build' => config('build.build'),
                'shortSha' => config('build.shortSha'),
                'builtAt' => config('build.builtAt'),
                'environment' => config('build.environment'),
            ],
        ], $database === 'ok' ? 200 : 503);
    }

    private function databaseAnswers(): bool
    {
        try {
            DB::connection()->select('select 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}

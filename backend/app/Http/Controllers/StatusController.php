<?php

namespace App\Http\Controllers;

use App\Support\AppSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Health check for the status page: does the application and the database
 * answer, plus the versions of the API and the app and the build that runs (public, no secrets).
 * It also says which icons the installation shows, because the login page needs them before anybody is logged in.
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
            // null while the database does not answer: the browser keeps what it knows.
            'icons' => $database === 'ok' ? $this->icons() : null,
            'build' => [
                'version' => config('build.version'),
                'build' => config('build.build'),
                'shortSha' => config('build.shortSha'),
                'builtAt' => config('build.builtAt'),
                'environment' => config('build.environment'),
            ],
        ], $database === 'ok' ? 200 : 503);
    }

    /** The database can answer and still lack the table (before the first migration): the health check must not fail then. */
    private function icons(): ?string
    {
        try {
            return AppSettings::iconSet()->value;
        } catch (\Throwable) {
            return null;
        }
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

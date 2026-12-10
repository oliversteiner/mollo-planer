<?php

namespace App\Support;

/**
 * Which state of the app runs (Auftrag 96 C): «1.1 · Build 412 · a1b2c3d». deploy/deploy.sh writes storage/app/build.json
 * from the BUILD.json the CI built (same commit as the frontend). Without that file (a development machine) the build is
 * "dev" and the commit comes from the git folder, otherwise null. The version is the one of the interface: the highest
 * released version in frontend/app/data/versions.json (built from docs/entwicklung.md). Read once by config/build.php.
 * No paths, no server names in the result.
 */
final class BuildInfo
{
    private const RELEASED = 'veröffentlicht';

    /**
     * @return array{version: ?string, build: string, sha: ?string, shortSha: ?string, builtAt: ?string, deployedAt: ?string, environment: ?string}
     */
    public static function read(string $buildFile, string $versionsFile, string $gitDir): array
    {
        $version = self::currentVersion($versionsFile);
        $data = self::json($buildFile);
        $sha = is_string($data['sha'] ?? null) && preg_match('/^[0-9a-f]{40}$/', $data['sha']) ? $data['sha'] : null;

        if ($sha !== null) {
            return [
                'version' => $version ?? (is_string($data['version'] ?? null) ? $data['version'] : null),
                'build' => (string) ($data['build'] ?? 'dev'),
                'sha' => $sha,
                'shortSha' => substr($sha, 0, 7),
                'builtAt' => is_string($data['builtAt'] ?? null) ? $data['builtAt'] : null,
                'deployedAt' => is_string($data['deployedAt'] ?? null) ? $data['deployedAt'] : null,
                'environment' => is_string($data['environment'] ?? null) ? $data['environment'] : null,
            ];
        }

        $gitSha = self::gitHead($gitDir);

        return [
            'version' => $version,
            'build' => 'dev',
            'sha' => $gitSha,
            'shortSha' => $gitSha !== null ? substr($gitSha, 0, 7) : null,
            'builtAt' => null,
            'deployedAt' => null,
            'environment' => 'local',
        ];
    }

    /** "1.1": the highest released version, the same rule as currentVersion() in the frontend. */
    public static function currentVersion(string $versionsFile): ?string
    {
        $best = null;
        foreach ((array) (self::json($versionsFile)['versions'] ?? []) as $version) {
            if (! is_array($version) || ($version['status'] ?? null) !== self::RELEASED) {
                continue;
            }
            $key = [(int) ($version['major'] ?? 0), (int) ($version['minor'] ?? 0)];
            if ($best === null || $key > $best) {
                $best = $key;
            }
        }

        return $best === null ? null : "{$best[0]}.{$best[1]}";
    }

    /** @return array<string, mixed> */
    private static function json(string $file): array
    {
        if (! is_file($file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : [];
    }

    /** The commit of HEAD, read from the files of the git folder (no process). A worktree's .git is a file pointing elsewhere. */
    private static function gitHead(string $gitDir): ?string
    {
        if (is_file($gitDir) && preg_match('/^gitdir: (.+)$/m', (string) file_get_contents($gitDir), $match)) {
            $gitDir = trim($match[1]);
        }
        $head = is_file("$gitDir/HEAD") ? trim((string) file_get_contents("$gitDir/HEAD")) : '';
        if (preg_match('/^[0-9a-f]{40}$/', $head)) {
            return $head;
        }
        if (! preg_match('#^ref: (refs/\S+)$#', $head, $match)) {
            return null;
        }
        // A worktree keeps its HEAD of its own, the refs are in the common folder.
        $common = is_file("$gitDir/commondir") ? $gitDir.'/'.trim((string) file_get_contents("$gitDir/commondir")) : $gitDir;
        foreach ([$gitDir, $common] as $dir) {
            $ref = "$dir/{$match[1]}";
            if (is_file($ref) && preg_match('/^[0-9a-f]{40}/', (string) file_get_contents($ref), $sha)) {
                return $sha[0];
            }
            if (is_file("$dir/packed-refs") && preg_match('/^([0-9a-f]{40}) '.preg_quote($match[1], '/').'$/m', (string) file_get_contents("$dir/packed-refs"), $sha)) {
                return $sha[1];
            }
        }

        return null;
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BuildInfo;
use App\Tools\WhoAmI;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Which state runs (Auftrag 96 C): storage/app/build.json from the deploy, otherwise "dev" and the commit from git;
 * the version is the one of the interface (frontend/app/data/versions.json).
 */
class BuildInfoTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private const SHA = 'a1b2c3d4e5f60718293a4b5c6d7e8f9012345678';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/build-info-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents("$this->dir/versions.json", json_encode(['versions' => [
            ['major' => 1, 'minor' => 0, 'status' => 'veröffentlicht'],
            ['major' => 1, 'minor' => 1, 'status' => 'veröffentlicht'],
            ['major' => 1, 'minor' => 2, 'status' => 'geplant'],
        ]]));
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
        parent::tearDown();
    }

    public function test_the_build_file_of_the_deploy_is_read(): void
    {
        file_put_contents("$this->dir/build.json", json_encode([
            'version' => '1.1', 'build' => '412', 'sha' => self::SHA, 'shortSha' => 'a1b2c3d',
            'builtAt' => '2026-12-10T08:00:00Z', 'deployedAt' => '2026-12-10T08:03:00Z', 'environment' => 'test',
        ]));

        $info = BuildInfo::read("$this->dir/build.json", "$this->dir/versions.json", "$this->dir/.git");

        $this->assertSame(['version' => '1.1', 'build' => '412', 'sha' => self::SHA, 'shortSha' => 'a1b2c3d',
            'builtAt' => '2026-12-10T08:00:00Z', 'deployedAt' => '2026-12-10T08:03:00Z', 'environment' => 'test'], $info);
    }

    public function test_without_the_build_file_the_build_is_dev_and_the_commit_comes_from_git(): void
    {
        mkdir("$this->dir/.git/refs/heads", 0777, true);
        file_put_contents("$this->dir/.git/HEAD", "ref: refs/heads/feature/x\n");
        mkdir("$this->dir/.git/refs/heads/feature");
        file_put_contents("$this->dir/.git/refs/heads/feature/x", self::SHA."\n");

        $info = BuildInfo::read("$this->dir/build.json", "$this->dir/versions.json", "$this->dir/.git");

        $this->assertSame('dev', $info['build']);
        $this->assertSame('a1b2c3d', $info['shortSha']);
        $this->assertSame('1.1', $info['version']);
        $this->assertSame('local', $info['environment']);
    }

    public function test_without_build_file_and_git_the_commit_is_null(): void
    {
        $info = BuildInfo::read("$this->dir/build.json", "$this->dir/versions.json", "$this->dir/.git");

        $this->assertSame('dev', $info['build']);
        $this->assertNull($info['sha']);
        $this->assertNull($info['shortSha']);
    }

    public function test_a_build_file_without_a_valid_commit_counts_as_missing(): void
    {
        file_put_contents("$this->dir/build.json", json_encode(['build' => '412', 'sha' => 'nope']));

        $this->assertSame('dev', BuildInfo::read("$this->dir/build.json", "$this->dir/versions.json", "$this->dir/.git")['build']);
    }

    public function test_status_reports_the_build_and_the_version_of_the_interface(): void
    {
        config(['build' => ['version' => '1.1', 'build' => '412', 'sha' => self::SHA, 'shortSha' => 'a1b2c3d',
            'builtAt' => '2026-12-10T08:00:00Z', 'deployedAt' => '2026-12-10T08:03:00Z', 'environment' => 'test']]);

        $status = $this->getJson('/status')->json();

        $this->getJson('/status')
            ->assertOk()
            ->assertJsonPath('appVersion', '1.1')
            ->assertExactJson([
                'backend' => 'ok', 'database' => 'ok', 'checkedAt' => $status['checkedAt'],
                'apiVersion' => 'v1', 'appVersion' => '1.1', 'siteName' => 'Mollo Planer',
                // The icons come from the database (StatusTest), which this test does not need.
                'icons' => $status['icons'],
                'build' => ['version' => '1.1', 'build' => '412', 'shortSha' => 'a1b2c3d', 'builtAt' => '2026-12-10T08:00:00Z', 'environment' => 'test'],
            ]);
    }

    public function test_the_app_version_is_the_one_of_the_version_file_of_the_repository(): void
    {
        $versions = json_decode((string) file_get_contents(base_path('../frontend/app/data/versions.json')), true);
        $released = array_filter($versions['versions'], fn (array $v): bool => $v['status'] === 'veröffentlicht');
        usort($released, fn (array $a, array $b): int => [$b['major'], $b['minor']] <=> [$a['major'], $a['minor']]);

        $this->getJson('/status')->assertJsonPath('appVersion', "{$released[0]['major']}.{$released[0]['minor']}");
    }

    public function test_whoami_reports_the_build(): void
    {
        config(['build.version' => '1.1', 'build.build' => '412', 'build.shortSha' => 'a1b2c3d', 'build.environment' => 'test']);

        $json = json_decode((new WhoAmI)->handle(User::factory()->create(), [])->toText(), true);

        $this->assertSame(['version' => '1.1', 'build' => '412', 'shortSha' => 'a1b2c3d', 'environment' => 'test'], $json['build']);
    }
}

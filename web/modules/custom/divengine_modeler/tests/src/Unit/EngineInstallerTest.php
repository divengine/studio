<?php

declare(strict_types=1);

namespace Drupal\Tests\divengine_modeler\Unit;

use Drupal\divengine_modeler\Engine\EngineInstaller;
use PHPUnit\Framework\TestCase;

/**
 * Covers the verification done by scripts/install-engines.php.
 */
class EngineInstallerTest extends TestCase {

  private string $directory;

  protected function setUp(): void {
    parent::setUp();
    $this->directory = sys_get_temp_dir() . '/divengine-engine-test-' . bin2hex(random_bytes(4));
  }

  protected function tearDown(): void {
    exec('rm -rf ' . escapeshellarg($this->directory));
    parent::tearDown();
  }

  /**
   * Builds a gzipped ustar archive like the ones npm publishes.
   */
  private static function tgz(array $files): string {
    $tar = '';
    foreach ($files as $name => $bytes) {
      $header = str_pad($name, 100, "\0") . str_pad('0000644', 8, "\0") . str_pad('0000000', 8, "\0") . str_pad('0000000', 8, "\0")
        . str_pad(decoct(strlen($bytes)), 11, '0', STR_PAD_LEFT) . "\0" . str_pad('0', 11, '0') . "\0" . '        ' . '0'
        . str_repeat("\0", 100) . "ustar\0" . '00' . str_repeat("\0", 80) . str_repeat("\0", 167);
      $checksum = array_sum(array_map('ord', str_split($header)));
      $header = substr_replace($header, str_pad(decoct($checksum), 6, '0', STR_PAD_LEFT) . "\0 ", 148, 8);
      $tar .= $header . str_pad($bytes, (int) (ceil(strlen($bytes) / 512) * 512), "\0");
    }
    return gzencode($tar . str_repeat("\0", 1024));
  }

  private static function installer(string $tarball, array $files): EngineInstaller {
    $manifest = [
      'label' => 'Test engine',
      'package' => 'test-engine',
      'version' => '1.0.0',
      'tarball' => 'https://registry.example/test-engine-1.0.0.tgz',
      'integrity' => EngineInstaller::integrity($tarball),
      'licenses' => 'MIT',
      'sources' => ['https://example.com/test-engine'],
      'files' => [],
    ];
    foreach ($files as $target => $bytes) {
      $manifest['files'][$target] = ['from' => "package/$target", 'sha256' => hash('sha256', $bytes)];
    }
    return new EngineInstaller(['test' => $manifest]);
  }

  public function testInstallsVerifiedFilesAndRecordsTheVersion(): void {
    $files = ['engine.js' => 'console.log(1);', 'assets/a.css' => 'a{}', 'LICENSE' => 'MIT'];
    $tarball = self::tgz(['package/engine.js' => $files['engine.js'], 'package/assets/a.css' => $files['assets/a.css'], 'package/LICENSE' => 'MIT', 'package/extra.txt' => 'not copied']);
    $installer = self::installer($tarball, $files);
    $installer->install('test', $tarball, $this->directory);

    $this->assertSame([], $installer->check('test', $this->directory));
    $this->assertSame('a{}', file_get_contents("$this->directory/test/assets/a.css"));
    $this->assertFileDoesNotExist("$this->directory/test/extra.txt");
    $this->assertSame('1.0.0', json_decode(file_get_contents("$this->directory/test/ENGINE.json"), TRUE)['version']);
    $this->assertStringContainsString('not part of Divengine Studio', file_get_contents("$this->directory/test/NOTICE.md"));

    // A changed file is reported; reinstalling replaces the engine as a whole.
    file_put_contents("$this->directory/test/engine.js", 'tampered');
    $this->assertSame(['Test engine: engine.js differs from the published file.'], $installer->check('test', $this->directory));
    $installer->install('test', $tarball, $this->directory);
    $this->assertSame([], $installer->check('test', $this->directory));
    $this->assertSame(['test'], array_values(array_diff(scandir($this->directory), ['.', '..'])));
  }

  public function testRefusesATarballThatDoesNotMatchItsIntegrity(): void {
    $files = ['engine.js' => 'good'];
    $installer = self::installer(self::tgz(['package/engine.js' => 'good']), $files);
    $this->expectExceptionMessage('does not match its integrity');
    try {
      $installer->install('test', self::tgz(['package/engine.js' => 'evil']), $this->directory);
    }
    finally {
      $this->assertDirectoryDoesNotExist("$this->directory/test");
    }
  }

  public function testRefusesAFileThatDoesNotMatchItsHash(): void {
    $tarball = self::tgz(['package/engine.js' => 'changed upstream']);
    $installer = self::installer($tarball, ['engine.js' => 'expected']);
    $this->expectExceptionMessage('has SHA-256');
    $installer->install('test', $tarball, $this->directory);
  }

  public function testReportsMissingEngines(): void {
    $installer = self::installer(self::tgz([]), ['engine.js' => 'x']);
    $this->assertSame(['Test engine is not installed.'], $installer->check('test', $this->directory));
  }

  public function testShippedManifestIsComplete(): void {
    foreach (EngineInstaller::fromModule()->engines() as $id => $engine) {
      foreach (['label', 'package', 'version', 'tarball', 'integrity', 'used_by', 'library', 'library_js', 'library_css', 'files', 'licenses', 'sources'] as $key) {
        $this->assertArrayHasKey($key, $engine, "$id: $key");
      }
      $this->assertStringStartsWith('https://registry.npmjs.org/', $engine['tarball']);
      $this->assertMatchesRegularExpression('/^sha512-[A-Za-z0-9+\/]{86}==$/', $engine['integrity']);
      foreach (array_merge($engine['library_js'], $engine['library_css']) as $file) {
        $this->assertArrayHasKey($file, $engine['files'], "$id: $file");
      }
      $this->assertArrayHasKey('LICENSE', $engine['files'], $id);
    }
  }

}

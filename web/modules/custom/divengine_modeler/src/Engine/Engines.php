<?php

declare(strict_types=1);

namespace Drupal\divengine_modeler\Engine;

use Drupal\Core\Site\Settings;

/**
 * Locates the optional diagram engines on this site.
 *
 * Engines are installed by scripts/install-engines.php into web/libraries/<id>
 * (the setting "divengine_modeler_engines_directory" overrides the directory).
 * Studio never loads them from anywhere else, and never from a CDN.
 */
class Engines {

  private ?EngineInstaller $installer = NULL;

  public function __construct(
    private readonly string $appRoot,
  ) {}

  public function installer(): EngineInstaller {
    return $this->installer ??= EngineInstaller::fromModule();
  }

  /**
   * The directory that holds the engines.
   */
  public function directory(): string {
    return rtrim((string) (Settings::get('divengine_modeler_engines_directory') ?: $this->appRoot . '/libraries'), '/');
  }

  /**
   * Whether an engine is installed in the version Studio expects.
   *
   * Only checks the installation record and that the files exist; the status
   * report also compares their hashes.
   */
  public function isInstalled(string $id): bool {
    return $this->installer()->check($id, $this->directory(), FALSE) === [];
  }

  /**
   * The path of an engine file relative to the Drupal root, for libraries.
   *
   * Returns NULL when the engine is not installed or lives outside the Drupal
   * root, where the web server does not serve it.
   */
  public function rootRelativePath(string $id, string $file): ?string {
    if (!$this->isInstalled($id)) {
      return NULL;
    }
    $directory = $this->directory();
    $root = rtrim($this->appRoot, '/') . '/';
    if (!str_starts_with($directory . '/', $root)) {
      return NULL;
    }
    return substr($directory, strlen($root)) . '/' . $id . '/' . $file;
  }

  /**
   * The installed version of an engine, as the manifest names it.
   */
  public function version(string $id): string {
    return (string) $this->installer()->engine($id)['version'];
  }

}

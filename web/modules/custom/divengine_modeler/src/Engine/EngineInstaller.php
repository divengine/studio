<?php

declare(strict_types=1);

namespace Drupal\divengine_modeler\Engine;

/**
 * Installs and checks the diagram engines that Studio does not distribute.
 *
 * Plain PHP without Drupal, so that scripts/install-engines.php can use it
 * before or without a Drupal site. The manifest is engines.json: for each
 * engine, the npm tarball, its npm integrity and the SHA-256 of every file
 * taken from it. Nothing is installed unless all of them match.
 */
final class EngineInstaller {

  /**
   * The file written next to the engine files, describing the installation.
   */
  public const RECORD = 'ENGINE.json';

  /**
   * @param array<string, array<string, mixed>> $manifest
   *   Engines keyed by id, as in engines.json.
   */
  public function __construct(private readonly array $manifest) {}

  /**
   * Loads the manifest shipped with the divengine_modeler module.
   */
  public static function fromModule(): self {
    $file = dirname(__DIR__, 2) . '/engines.json';
    $manifest = json_decode((string) file_get_contents($file), TRUE, 16, JSON_THROW_ON_ERROR);
    unset($manifest['_comment']);
    return new self($manifest);
  }

  /**
   * @return array<string, array<string, mixed>>
   *   Engines keyed by id.
   */
  public function engines(): array {
    return $this->manifest;
  }

  /**
   * @return array<string, mixed>
   *   The manifest entry of an engine.
   */
  public function engine(string $id): array {
    if (!isset($this->manifest[$id])) {
      throw new \InvalidArgumentException(sprintf('Unknown engine "%s".', $id));
    }
    return $this->manifest[$id];
  }

  /**
   * Computes an npm-style integrity string ("sha512-<base64>").
   */
  public static function integrity(string $bytes): string {
    return 'sha512-' . base64_encode(hash('sha512', $bytes, TRUE));
  }

  /**
   * Installs an engine from the bytes of its tarball.
   *
   * The engine is written to "$directory/$id" only after the tarball and every
   * file it provides are verified; an existing installation is replaced as a
   * whole.
   *
   * @throws \RuntimeException
   *   When a check fails. Nothing is changed then.
   */
  public function install(string $id, string $tarball, string $directory): void {
    $engine = $this->engine($id);
    $actual = self::integrity($tarball);
    if (!hash_equals($engine['integrity'], $actual)) {
      throw new \RuntimeException(sprintf('The %s tarball does not match its integrity: expected %s, got %s.', $engine['package'], $engine['integrity'], $actual));
    }
    $entries = self::readTar($tarball);
    $files = [];
    foreach ($engine['files'] as $target => $file) {
      if (!isset($entries[$file['from']])) {
        throw new \RuntimeException(sprintf('The %s tarball has no %s.', $engine['package'], $file['from']));
      }
      $hash = hash('sha256', $entries[$file['from']]);
      if (!hash_equals($file['sha256'], $hash)) {
        throw new \RuntimeException(sprintf('%s in the %s tarball has SHA-256 %s, expected %s.', $file['from'], $engine['package'], $hash, $file['sha256']));
      }
      $files[self::safeRelativePath($target)] = $entries[$file['from']];
    }

    if (!is_dir($directory) && !mkdir($directory, 0775, TRUE) && !is_dir($directory)) {
      throw new \RuntimeException(sprintf('Cannot create %s.', $directory));
    }
    $final = $directory . '/' . $id;
    $staging = $directory . '/.' . $id . '.new-' . bin2hex(random_bytes(4));
    try {
      foreach ($files as $target => $bytes) {
        $path = $staging . '/' . $target;
        if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0775, TRUE) && !is_dir(dirname($path))) {
          throw new \RuntimeException(sprintf('Cannot create %s.', dirname($path)));
        }
        if (file_put_contents($path, $bytes) !== strlen($bytes)) {
          throw new \RuntimeException(sprintf('Cannot write %s.', $path));
        }
      }
      file_put_contents($staging . '/NOTICE.md', $this->notice($id));
      file_put_contents($staging . '/' . self::RECORD, json_encode([
        'id' => $id,
        'package' => $engine['package'],
        'version' => $engine['version'],
        'tarball' => $engine['tarball'],
        'integrity' => $engine['integrity'],
        'installed' => gmdate('Y-m-d\TH:i:s\Z'),
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

      $previous = NULL;
      if (file_exists($final)) {
        $previous = $directory . '/.' . $id . '.old-' . bin2hex(random_bytes(4));
        if (!rename($final, $previous)) {
          throw new \RuntimeException(sprintf('Cannot move the previous %s aside.', $final));
        }
      }
      if (!rename($staging, $final)) {
        if ($previous) {
          rename($previous, $final);
        }
        throw new \RuntimeException(sprintf('Cannot move the new engine into %s.', $final));
      }
      if ($previous) {
        self::removeTree($previous);
      }
    }
    finally {
      if (is_dir($staging)) {
        self::removeTree($staging);
      }
    }
  }

  /**
   * Checks an installed engine against the manifest.
   *
   * @return string[]
   *   Problems found; empty when the engine is installed as the manifest
   *   describes.
   */
  public function check(string $id, string $directory, bool $hashes = TRUE): array {
    $engine = $this->engine($id);
    $root = $directory . '/' . $id;
    if (!is_dir($root)) {
      return [sprintf('%s is not installed.', $engine['label'])];
    }
    $problems = [];
    $record = is_readable($root . '/' . self::RECORD) ? json_decode((string) file_get_contents($root . '/' . self::RECORD), TRUE) : NULL;
    if (!is_array($record)) {
      $problems[] = sprintf('%s has no readable %s.', $engine['label'], self::RECORD);
    }
    elseif (($record['version'] ?? NULL) !== $engine['version']) {
      $problems[] = sprintf('%s %s is installed; this version of Studio needs %s.', $engine['label'], $record['version'] ?? '?', $engine['version']);
    }
    foreach ($engine['files'] as $target => $file) {
      $path = $root . '/' . self::safeRelativePath($target);
      if (!is_file($path)) {
        $problems[] = sprintf('%s is missing %s.', $engine['label'], $target);
      }
      elseif ($hashes && !hash_equals($file['sha256'], (string) hash_file('sha256', $path))) {
        $problems[] = sprintf('%s: %s differs from the published file.', $engine['label'], $target);
      }
    }
    return $problems;
  }

  /**
   * The notice written next to an installed engine.
   */
  public function notice(string $id): string {
    $engine = $this->engine($id);
    $lines = [
      '# ' . $engine['label'],
      '',
      sprintf('Installed by Divengine Studio\'s `scripts/install-engines.php` from `%s` %s.', $engine['package'], $engine['version']),
      '',
      '- Tarball: <' . $engine['tarball'] . '>',
      '- npm integrity: `' . $engine['integrity'] . '`',
      '',
      'This engine is not part of Divengine Studio and is not covered by its license.',
      '',
      '## Licenses',
      '',
      $engine['licenses'],
      '',
      '## Sources',
      '',
    ];
    foreach ($engine['sources'] as $source) {
      $lines[] = '- <' . $source . '>';
    }
    $lines[] = '';
    return implode("\n", $lines);
  }

  /**
   * Reads the regular files of a gzipped tar archive.
   *
   * Supports ustar and pax path headers, which is what npm writes.
   *
   * @return array<string, string>
   *   File contents keyed by path.
   */
  public static function readTar(string $tgz): array {
    $tar = @gzdecode($tgz);
    if ($tar === FALSE) {
      throw new \RuntimeException('The tarball is not gzip data.');
    }
    $files = [];
    $offset = 0;
    $length = strlen($tar);
    $paxPath = NULL;
    while ($offset + 512 <= $length) {
      $header = substr($tar, $offset, 512);
      if (trim($header, "\0") === '') {
        break;
      }
      $name = rtrim(substr($header, 0, 100), "\0");
      $size = octdec(trim(substr($header, 124, 12), "\0 ")) ?: 0;
      $type = $header[156];
      $prefix = rtrim(substr($header, 345, 155), "\0");
      $data = substr($tar, $offset + 512, (int) $size);
      $offset += 512 + (int) (ceil($size / 512) * 512);
      if ($type === 'x') {
        if (preg_match('/^\d+ path=(.*)$/m', $data, $match)) {
          $paxPath = $match[1];
        }
        continue;
      }
      if ($type === '0' || $type === "\0") {
        $path = $paxPath ?? ($prefix !== '' ? $prefix . '/' . $name : $name);
        $files[$path] = $data;
      }
      $paxPath = NULL;
    }
    return $files;
  }

  /**
   * Rejects absolute paths and parent references in manifest targets.
   */
  private static function safeRelativePath(string $path): string {
    if ($path === '' || str_starts_with($path, '/') || in_array('..', explode('/', $path), TRUE)) {
      throw new \RuntimeException(sprintf('Invalid engine file path "%s".', $path));
    }
    return $path;
  }

  private static function removeTree(string $path): void {
    if (is_link($path) || is_file($path)) {
      unlink($path);
      return;
    }
    foreach (scandir($path) ?: [] as $entry) {
      if ($entry !== '.' && $entry !== '..') {
        self::removeTree($path . '/' . $entry);
      }
    }
    rmdir($path);
  }

}

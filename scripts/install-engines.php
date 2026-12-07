<?php

/**
 * @file
 * Installs the optional diagram engines that Divengine Studio does not ship.
 *
 * PlantUML (UML diagrams) and bpmn-js (BPMN diagrams) are third-party
 * software under their own licenses. Studio's repository and releases do not
 * contain them; a site operator who wants those diagram types installs them
 * with this script, from the exact npm tarballs named in
 * web/modules/custom/divengine_modeler/engines.json, verified by their npm
 * integrity and by the SHA-256 of every file. Read docs/engines.md first.
 *
 * Usage:
 *   php scripts/install-engines.php [options] [plantuml] [bpmn-js]
 *
 * Options:
 *   --check            Only check the installed engines; change nothing.
 *   --from=DIR         Read the tarballs from DIR instead of downloading them
 *                      (file names as in the tarball URLs).
 *   --target=DIR       Install into DIR instead of web/libraries.
 *   --list             List the engines, versions and licenses.
 *
 * Exit status: 0 when every requested engine is installed and verified.
 */

declare(strict_types=1);

require __DIR__ . '/../web/modules/custom/divengine_modeler/src/Engine/EngineInstaller.php';

use Drupal\divengine_modeler\Engine\EngineInstaller;

$options = getopt('', ['check', 'from:', 'target:', 'list', 'help'], $rest);
if (isset($options['help'])) {
  fwrite(STDOUT, "Usage: php scripts/install-engines.php [--check] [--from=DIR] [--target=DIR] [--list] [engine ...]\n");
  exit(0);
}
$installer = EngineInstaller::fromModule();
$ids = array_slice($argv, $rest) ?: array_keys($installer->engines());
$target = rtrim($options['target'] ?? dirname(__DIR__) . '/web/libraries', '/');

if (isset($options['list'])) {
  foreach ($installer->engines() as $id => $engine) {
    fwrite(STDOUT, sprintf("%s: %s %s, used by %s\n  %s\n", $id, $engine['package'], $engine['version'], $engine['used_by'], $engine['licenses']));
  }
  exit(0);
}

$failed = FALSE;
foreach ($ids as $id) {
  try {
    $engine = $installer->engine($id);
    if (!isset($options['check'])) {
      $tarball = isset($options['from'])
        ? read_file(rtrim($options['from'], '/') . '/' . basename(parse_url($engine['tarball'], PHP_URL_PATH)))
        : download($engine['tarball']);
      $installer->install($id, $tarball, $target);
    }
    $problems = $installer->check($id, $target);
    if ($problems) {
      throw new \RuntimeException(implode(' ', $problems));
    }
    fwrite(STDOUT, sprintf("OK  %s %s %s in %s/%s\n", $id, $engine['version'], isset($options['check']) ? 'verified' : 'installed and verified', $target, $id));
  }
  catch (\Throwable $e) {
    $failed = TRUE;
    fwrite(STDERR, sprintf("ERR %s: %s\n", $id, $e->getMessage()));
  }
}
if (!$failed && !isset($options['check'])) {
  fwrite(STDOUT, "Rebuild the caches (drush cache:rebuild) so that Drupal serves the engines.\n");
}
exit($failed ? 1 : 0);

function read_file(string $path): string {
  $bytes = @file_get_contents($path);
  if ($bytes === FALSE) {
    throw new \RuntimeException(sprintf('Cannot read %s.', $path));
  }
  return $bytes;
}

function download(string $url): string {
  if (!str_starts_with($url, 'https://')) {
    throw new \RuntimeException(sprintf('Refusing to download from a non-HTTPS address: %s', $url));
  }
  $context = stream_context_create([
    'http' => ['timeout' => 60, 'follow_location' => 1, 'user_agent' => 'divengine-studio-install-engines'],
    'ssl' => ['verify_peer' => TRUE, 'verify_peer_name' => TRUE],
  ]);
  $bytes = @file_get_contents($url, FALSE, $context);
  if ($bytes === FALSE) {
    throw new \RuntimeException(sprintf('Cannot download %s. Use --from=DIR with the tarball downloaded by other means.', $url));
  }
  return $bytes;
}

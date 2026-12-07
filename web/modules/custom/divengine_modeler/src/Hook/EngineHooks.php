<?php

declare(strict_types=1);

namespace Drupal\divengine_modeler\Hook;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\divengine_modeler\Engine\Engines;

/**
 * Serves the separately installed diagram engines and reports their state.
 */
class EngineHooks {

  use StringTranslationTrait;

  public function __construct(
    protected Engines $engines,
    protected ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Implements hook_library_info_alter().
   *
   * The engine libraries are declared without files. Their files are added
   * here when the engine is installed; otherwise the library stays empty and
   * the notation reports that its engine is missing.
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    foreach ($this->engines->installer()->engines() as $id => $engine) {
      [$module, $name] = explode('/', $engine['library'], 2);
      if ($module !== $extension || !isset($libraries[$name])) {
        continue;
      }
      $libraries[$name]['version'] = $engine['version'];
      // An empty library is valid; one without any key is not.
      $libraries[$name] += ['js' => []];
      foreach ($engine['library_js'] as $file) {
        if ($path = $this->engines->rootRelativePath($id, $file)) {
          $libraries[$name]['js']['/' . $path] = ['minified' => TRUE, 'preprocess' => FALSE];
        }
      }
      foreach ($engine['library_css'] as $file) {
        if ($path = $this->engines->rootRelativePath($id, $file)) {
          $libraries[$name]['css']['component']['/' . $path] = ['minified' => TRUE, 'preprocess' => FALSE];
        }
      }
    }
  }

  /**
   * Implements hook_runtime_requirements().
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    $requirements = [];
    $installer = $this->engines->installer();
    foreach ($installer->engines() as $id => $engine) {
      if (!$this->moduleHandler->moduleExists($engine['used_by'])) {
        continue;
      }
      $problems = $installer->check($id, $this->engines->directory());
      $requirements['divengine_modeler_engine_' . $id] = [
        'title' => $this->t('Diagram engine: @label', ['@label' => $engine['label']]),
        'value' => $problems ? $this->t('Not available') : $this->t('@package @version', ['@package' => $engine['package'], '@version' => $engine['version']]),
        'description' => $problems
          ? $this->t('@problems Diagrams of this notation can be viewed but not edited or rendered until the engine is installed: run <code>php scripts/install-engines.php @id</code> in the site root, then rebuild the caches. See docs/engines.md, including the engine\'s license.', [
            '@problems' => implode(' ', $problems),
            '@id' => $id,
          ])
          : $this->t('Installed separately from Studio, under its own license (see NOTICE.md next to the engine).'),
        'severity' => $problems ? RequirementSeverity::Warning : RequirementSeverity::OK,
      ];
    }
    return $requirements;
  }

}

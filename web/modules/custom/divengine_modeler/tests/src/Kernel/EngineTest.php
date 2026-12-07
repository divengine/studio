<?php

declare(strict_types=1);

namespace Drupal\Tests\divengine_modeler\Kernel;

use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\KernelTests\KernelTestBase;
use Drupal\divengine_modeler\Engine\EngineInstaller;
use Drupal\divengine_modeler\Entity\Diagram;
use Drupal\divengine_modeler\Hook\EngineHooks;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Covers the separately installed diagram engines (docs/engines.md).
 *
 * The engine files here are placeholders: only the installation record and
 * the file names matter to the runtime. scripts/install-engines.php, which
 * verifies the real files, is covered by EngineInstallerTest.
 */
#[RunTestsInSeparateProcesses]
class EngineTest extends KernelTestBase {

  protected static $modules = [
    'system',
    'user',
    'path_alias',
    'workflows',
    'content_moderation',
    'views',
    'divengine_core',
    'divengine_modeler',
    'divengine_modeler_uml',
    'divengine_modeler_bpmn',
  ];

  private string $directory;

  private string $prefix;

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('diagram');
    $this->installEntitySchema('content_moderation_state');
    $this->installConfig(['content_moderation', 'divengine_modeler', 'divengine_modeler_uml', 'divengine_modeler_bpmn']);
    // Inside the Drupal root, as web/libraries is, so that it can be served.
    $this->prefix = 'sites/simpletest/engines-' . bin2hex(random_bytes(4));
    $this->directory = $this->root . '/' . $this->prefix;
    $this->setSetting('divengine_modeler_engines_directory', $this->directory);
  }

  protected function tearDown(): void {
    exec('rm -rf ' . escapeshellarg($this->root . '/' . $this->prefix));
    parent::tearDown();
  }

  /**
   * Writes placeholder files and an installation record for an engine.
   */
  private function placeEngine(string $id, ?string $version = NULL): void {
    $engine = EngineInstaller::fromModule()->engine($id);
    foreach (array_keys($engine['files']) as $file) {
      $path = "$this->directory/$id/$file";
      is_dir(dirname($path)) || mkdir(dirname($path), 0775, TRUE);
      file_put_contents($path, 'placeholder');
    }
    file_put_contents("$this->directory/$id/" . EngineInstaller::RECORD, json_encode(['id' => $id, 'version' => $version ?? $engine['version']]));
    $this->container->get('library.discovery')->clear();
  }

  private function library(string $extension, string $name): array {
    return $this->container->get('library.discovery')->getLibraryByName($extension, $name);
  }

  private function requirements(): array {
    return $this->container->get('class_resolver')->getInstanceFromDefinition(EngineHooks::class)->runtimeRequirements();
  }

  public function testWithoutEnginesNothingIsServedAndTheStatusReportSaysSo(): void {
    $this->assertSame([], $this->library('divengine_modeler_uml', 'plantuml')['js']);
    $this->assertSame([], $this->library('divengine_modeler_bpmn', 'bpmn-js')['js']);
    $this->assertSame([], $this->library('divengine_modeler_bpmn', 'bpmn-js')['css']);

    $diagram = Diagram::create(['type' => 'uml', 'label' => 'Ordering']);
    $notation = $this->container->get('plugin.manager.modeler_notation')->createInstance('uml');
    $this->assertNull($notation->clientSettings($diagram)['engineUrl']);

    $requirements = $this->requirements();
    foreach (['plantuml', 'bpmn-js'] as $id) {
      $this->assertSame(RequirementSeverity::Warning, $requirements["divengine_modeler_engine_$id"]['severity']);
      $this->assertStringContainsString("install-engines.php $id", (string) $requirements["divengine_modeler_engine_$id"]['description']);
    }
  }

  public function testInstalledEnginesAreServedFromTheLibrariesDirectory(): void {
    $this->placeEngine('plantuml');
    $this->placeEngine('bpmn-js');
    $prefix = $this->prefix;

    $js = array_column($this->library('divengine_modeler_uml', 'plantuml')['js'], 'data');
    $this->assertSame(["$prefix/plantuml/viz-global.js", "$prefix/plantuml/themes.js"], $js);
    $this->assertSame(["$prefix/bpmn-js/bpmn-modeler.production.min.js"], array_column($this->library('divengine_modeler_bpmn', 'bpmn-js')['js'], 'data'));
    $this->assertCount(3, $this->library('divengine_modeler_bpmn', 'bpmn-js')['css']);

    $diagram = Diagram::create(['type' => 'uml', 'label' => 'Ordering']);
    $notation = $this->container->get('plugin.manager.modeler_notation')->createInstance('uml');
    $this->assertStringEndsWith("$prefix/plantuml/plantuml.js?v=1.2026.8", $notation->clientSettings($diagram)['engineUrl']);

    // The placeholders are not the published files: the status report, which
    // compares hashes, still warns.
    $requirements = $this->requirements();
    $this->assertSame(RequirementSeverity::Warning, $requirements['divengine_modeler_engine_plantuml']['severity']);
    $this->assertStringContainsString('differs from the published file', (string) $requirements['divengine_modeler_engine_plantuml']['description']);
  }

  public function testAnotherVersionIsNotServed(): void {
    $this->placeEngine('plantuml', '1.2025.1');
    $this->assertSame([], $this->library('divengine_modeler_uml', 'plantuml')['js']);
    $diagram = Diagram::create(['type' => 'uml', 'label' => 'Ordering']);
    $notation = $this->container->get('plugin.manager.modeler_notation')->createInstance('uml');
    $this->assertNull($notation->clientSettings($diagram)['engineUrl']);
    $this->assertStringContainsString('1.2025.1 is installed', (string) $this->requirements()['divengine_modeler_engine_plantuml']['description']);
  }

  public function testEnginesOutsideTheDrupalRootAreNotServed(): void {
    $this->directory = sys_get_temp_dir() . '/divengine-engines-' . bin2hex(random_bytes(4));
    $this->setSetting('divengine_modeler_engines_directory', $this->directory);
    $this->placeEngine('plantuml');
    try {
      $this->assertSame([], $this->library('divengine_modeler_uml', 'plantuml')['js']);
    }
    finally {
      exec('rm -rf ' . escapeshellarg($this->directory));
    }
  }

}

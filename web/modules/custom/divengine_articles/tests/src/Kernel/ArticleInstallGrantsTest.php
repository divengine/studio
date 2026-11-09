<?php

declare(strict_types=1);

namespace Drupal\Tests\divengine_articles\Kernel;

use Drupal\Core\Config\ExtensionInstallStorage;
use Drupal\Core\Config\InstallStorage;
use Drupal\Core\Config\StorageInterface;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\NodeAccessRebuild;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Installing the module builds its node grants, also the way recipes and the
 * installation profile install it: while the configuration installer syncs.
 */
#[RunTestsInSeparateProcesses]
class ArticleInstallGrantsTest extends KernelTestBase {

  protected static $modules = ['system', 'user', 'field', 'text', 'filter', 'node', 'path', 'path_alias'];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'filter', 'node']);
    // What node writes when it is installed, before any grant module.
    $this->container->get('node.grant_storage')->writeDefault();
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_with_summary'])->save();
  }

  public function testGrantsAreBuiltWhenInstalledBySync(): void {
    $this->assertTrue($this->defaultGrant(), 'Node starts with its default grant.');
    // As RecipeRunner::installModules(): syncing, with the modules' own
    // configuration as the source.
    $installer = $this->container->get('config.installer');
    $installer->setSourceStorage(new ExtensionInstallStorage($this->container->get('config.storage'), InstallStorage::CONFIG_INSTALL_DIRECTORY, StorageInterface::DEFAULT_COLLECTION, FALSE, NULL));
    $installer->setSyncing(TRUE);
    $this->container->get('module_installer')->install(['divengine_articles']);
    $this->container->get('config.installer')->setSyncing(FALSE);

    $this->assertFalse($this->defaultGrant(), 'The default grant is gone.');
    $this->assertFalse($this->container->get(NodeAccessRebuild::class)->needsRebuild(), 'No rebuild is left pending.');
  }

  public function testGrantsAreBuiltWhenInstalledDirectly(): void {
    $this->container->get('module_installer')->install(['divengine_articles']);
    $this->assertFalse($this->defaultGrant());
    $this->assertFalse($this->container->get(NodeAccessRebuild::class)->needsRebuild());
  }

  protected function defaultGrant(): bool {
    return (bool) $this->container->get('database')->select('node_access', 'na')
      ->condition('nid', 0)->condition('grant_view', 0, '>')
      ->countQuery()->execute()->fetchField();
  }

}

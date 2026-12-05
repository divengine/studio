<?php

declare(strict_types=1);

namespace Drupal\divengine_articles\Hook;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\node\NodeAccessRebuild;

/**
 * Builds the node access grants of knowledge articles when the module is
 * installed.
 *
 * Recipes, and so the installation profile, install modules while the
 * configuration installer is syncing. The grants used to be built from
 * hook_install() only when not syncing, so Studio sites kept the default
 * grant node writes at installation, which lets everyone list every published
 * node; node's own hook_modules_installed() only flags a rebuild. This hook
 * builds the grants whether or not the installer is syncing, and running
 * last, after node's, it also clears that flag.
 */
final class NodeAccessHooks {

  public function __construct(
    protected NodeAccessRebuild $nodeAccessRebuild,
  ) {}

  /**
   * Implements hook_modules_installed().
   */
  #[Hook('modules_installed', order: Order::Last)]
  public function modulesInstalled(array $modules, bool $is_syncing): void {
    // Also while syncing: until the grants are built, node listings are not
    // filtered by Development.
    if (in_array('divengine_articles', $modules, TRUE)) {
      $this->nodeAccessRebuild->rebuild();
      Cache::invalidateTags(['node_list']);
    }
  }

}

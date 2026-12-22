<?php

/**
 * @file
 * Representative content for the upgrade check.
 *
 * Run with: drush php:script scripts/upgrade-content.php -- <seed|verify> <manifest>
 *
 * "seed" runs with the code of the earlier commit, before the update. It
 * creates one record of each kind a team uses (a Development with an
 * iteration, published artifacts, a trace and a baseline, a diagram, a QA
 * plan, case and run, a project with a task and a knowledge article) and
 * writes what it created to the manifest, a JSON file.
 *
 * "verify" runs with this checkout, after the update. Every record in the
 * manifest must still load with the same label, revision and key facts, be
 * viewable by the administrator and render without errors. Prints one line per check and
 * FAILED_CHECKS=<n> at the end.
 *
 * Only generic entity APIs are used, so the same file works on the earlier
 * code. Meant for throw-away sites only.
 */

declare(strict_types=1);

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\RevisionableInterface;
use Drupal\user\Entity\User;

$mode = $extra[0] ?? '';
$manifest_path = $extra[1] ?? '';
if (!in_array($mode, ['seed', 'verify'], TRUE) || $manifest_path === '') {
  fwrite(STDERR, "Usage: drush php:script scripts/upgrade-content.php -- <seed|verify> <manifest>\n");
  exit(2);
}

// The records are created and checked as the administrator, as a team lead
// would; Drush runs scripts as the anonymous user.
$admin = User::load(1);
\Drupal::service('account_switcher')->switchTo($admin);
$etm = \Drupal::entityTypeManager();

/**
 * What the manifest keeps of a record.
 */
$describe = static function (ContentEntityInterface $entity): array {
  $facts = [
    'type' => $entity->getEntityTypeId(),
    'id' => (string) $entity->id(),
    'label' => (string) $entity->label(),
    'revision' => $entity instanceof RevisionableInterface && $entity->getEntityType()->isRevisionable() ? (string) $entity->getRevisionId() : NULL,
  ];
  if ($entity->hasField('artifact_key')) {
    $facts['artifact_key'] = (string) $entity->get('artifact_key')->value;
  }
  if ($entity->hasField('development') && !$entity->get('development')->isEmpty()) {
    $facts['development'] = (string) $entity->get('development')->target_id;
  }
  return $facts;
};

$baseline_items = static fn ($baseline): int => count(\Drupal::service('divengine_process.baselines')->items($baseline));
$run_executions = static fn (string $run_id): int => (int) $etm->getStorage('qa_test_execution')->getQuery()->accessCheck(FALSE)->condition('run', $run_id)->count()->execute();

if ($mode === 'seed') {
  $created = [];
  // Required fields the values below leave empty (they differ between
  // releases and artifact types) get a plain value of their type.
  // The first existing record a required reference may point to, such as a
  // QA environment or stage the recipes ship.
  $first_target = static function ($definition) use ($etm): ?string {
    $target_type = $definition->getSetting('target_type');
    $storage = $etm->getStorage($target_type);
    $query = $storage->getQuery()->accessCheck(FALSE)->range(0, 1);
    $bundles = $definition->getSetting('handler_settings')['target_bundles'] ?? [];
    $bundle_key = $etm->getDefinition($target_type)->getKey('bundle');
    if ($bundles && $bundle_key) {
      $query->condition($bundle_key, array_values($bundles), 'IN');
    }
    $ids = $query->execute();
    return $ids ? (string) reset($ids) : NULL;
  };
  $fill_required = static function (ContentEntityInterface $entity) use ($first_target): void {
    foreach ($entity->getFieldDefinitions() as $field_name => $definition) {
      if (!$definition->isRequired() || $definition->isComputed() || $definition->isReadOnly() || !$entity->get($field_name)->isEmpty()) {
        continue;
      }
      $value = match ($definition->getType()) {
        'string', 'string_long', 'text', 'text_long', 'text_with_summary' => 'Upgrade check value',
        'integer', 'decimal', 'float' => 1,
        'boolean' => 1,
        'list_string', 'list_integer' => array_key_first($definition->getFieldStorageDefinition()->getSetting('allowed_values') ?? []),
        'entity_reference' => $first_target($definition),
        default => NULL,
      };
      if ($value !== NULL) {
        $entity->set($field_name, $value);
      }
    }
  };
  // Moderated records are moved to a published state through the
  // transitions of their workflow, one saved revision per step.
  $publish = static function (ContentEntityInterface $entity): void {
    $moderation = \Drupal::service('content_moderation.moderation_information');
    if (!$moderation->isModeratedEntity($entity)) {
      return;
    }
    $type = $moderation->getWorkflowForEntity($entity)->getTypePlugin();
    $start = $entity->get('moderation_state')->value;
    $paths = [$start => []];
    $queue = [$start];
    $target = NULL;
    while ($queue && $target === NULL) {
      $state = array_shift($queue);
      foreach ($type->getTransitionsForState($state) as $transition) {
        $to = $transition->to()->id();
        if (!isset($paths[$to])) {
          $paths[$to] = [...$paths[$state], $to];
          $queue[] = $to;
          if ($transition->to()->isPublishedState()) {
            $target = $to;
            break;
          }
        }
      }
    }
    if ($target === NULL) {
      throw new \RuntimeException("No published state can be reached for {$entity->getEntityTypeId()} {$entity->id()}.");
    }
    foreach ($paths[$target] as $state) {
      $entity->set('moderation_state', $state);
      $entity->setNewRevision();
      $entity->save();
    }
  };
  $make = static function (string $type, array $values) use ($etm, &$created, $fill_required): ContentEntityInterface {
    $entity = $etm->getStorage($type)->create($values);
    $fill_required($entity);
    $violations = $entity->validate();
    if (count($violations) > 0) {
      $messages = [];
      foreach ($violations as $violation) {
        $messages[] = $violation->getPropertyPath() . ': ' . strip_tags((string) $violation->getMessage());
      }
      throw new \RuntimeException("Could not create $type: " . implode('; ', $messages));
    }
    $entity->save();
    $created[] = $entity;
    return $entity;
  };

  $development = $make('development', ['name' => 'Upgrade check: ordering']);
  $make('iteration', [
    'development' => $development->id(),
    'phase' => $development->get('current_phase')->target_id,
    'name' => 'I1',
    'date_start' => '2026-11-02',
    'date_end' => '2026-11-27',
  ]);
  // Publishing goes through several revisions, so the baseline holds a
  // revision that is not the first one.
  $requirement = $make('artifact', ['type' => 'requirement', 'title' => 'Customers can place an order', 'development' => $development->id()]);
  $publish($requirement);
  $risk = $make('artifact', ['type' => 'risk', 'title' => 'Stock runs out during checkout', 'development' => $development->id()]);
  $publish($risk);
  $trace = $make('trace_link', [
    'source_entity_type' => 'artifact',
    'source_entity_id' => $risk->id(),
    'target_entity_type' => 'artifact',
    'target_entity_id' => $requirement->id(),
    'link_type' => 'references',
  ]);
  $baseline = \Drupal::service('divengine_process.baselines')->take($development, 'Upgrade check baseline');
  $created[] = $baseline;
  $make('diagram', ['type' => 'uml', 'label' => 'Upgrade check: order model']);
  $plan = $make('qa_test_plan', ['name' => 'Upgrade check plan', 'development' => $development->id()]);
  $suite = $make('qa_test_suite', ['name' => 'Ordering', 'plan' => $plan->id(), 'development' => $development->id()]);
  $make('qa_test_case', ['name' => 'Place an order', 'plan' => $plan->id(), 'suite' => $suite->id(), 'development' => $development->id()]);
  $run = $make('qa_test_run', ['name' => 'Upgrade check run', 'plan' => $plan->id(), 'tester' => $admin->id(), 'development' => $development->id()]);
  $project = $make('project', ['name' => 'Upgrade check project', 'project_key' => 'UPG', 'uid' => $admin->id()]);
  $make('project_task', ['name' => 'Prepare the release', 'project' => $project->id()]);
  $make('node', ['type' => 'knowledge_article', 'title' => 'Upgrade check article', 'status' => 1, 'kb_development' => $development->id(), 'uid' => $admin->id()]);

  $baseline = $etm->getStorage('baseline')->loadUnchanged($baseline->id());
  $manifest = [
    'records' => array_map($describe, $created),
    'baseline' => ['id' => (string) $baseline->id(), 'item_count' => (int) $baseline->get('item_count')->value, 'items' => $baseline_items($baseline)],
    'trace' => ['id' => (string) $trace->id(), 'source' => (string) $risk->id(), 'target' => (string) $requirement->id()],
    'run' => ['id' => (string) $run->id(), 'executions' => $run_executions((string) $run->id())],
  ];
  file_put_contents($manifest_path, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
  echo 'Seeded ' . count($created) . " records.\n";
  return;
}

$manifest = json_decode((string) file_get_contents($manifest_path), TRUE);
if (!is_array($manifest) || empty($manifest['records'])) {
  fwrite(STDERR, "The manifest $manifest_path is missing or empty.\n");
  exit(2);
}

$checks = [];
$renderer = \Drupal::service('renderer');
foreach ($manifest['records'] as $before) {
  $name = "{$before['type']} {$before['id']} ({$before['label']})";
  $entity = $etm->getStorage($before['type'])->loadUnchanged($before['id']);
  if (!$entity instanceof ContentEntityInterface) {
    $checks["$name still exists"] = FALSE;
    continue;
  }
  $checks["$name keeps its label, revision and keys"] = $describe($entity) === $before;
  $checks["$name is viewable by the administrator"] = $entity->access('view', $admin);
  try {
    // Rendering must not fail. The output may be empty: trace links, for
    // example, show no fields in their default view mode.
    $build = $etm->getViewBuilder($before['type'])->view($entity);
    $renderer->renderInIsolation($build);
    $checks["$name renders without errors"] = TRUE;
  }
  catch (\Throwable $e) {
    $checks["$name renders without errors (" . get_class($e) . ': ' . $e->getMessage() . ')'] = FALSE;
  }
}

$baseline = $etm->getStorage('baseline')->loadUnchanged($manifest['baseline']['id']);
$checks['the baseline keeps its item count'] = $baseline && (int) $baseline->get('item_count')->value === $manifest['baseline']['item_count'];
$checks['the baseline items still resolve'] = $baseline && $baseline_items($baseline) === $manifest['baseline']['items'];
$trace = $etm->getStorage('trace_link')->loadUnchanged($manifest['trace']['id']);
$checks['the trace keeps both ends'] = $trace
  && (string) $trace->get('source_entity_id')->value === $manifest['trace']['source']
  && (string) $trace->get('target_entity_id')->value === $manifest['trace']['target'];
$checks['the QA run keeps its executions'] = $run_executions($manifest['run']['id']) === $manifest['run']['executions'];

$failed = 0;
foreach ($checks as $label => $ok) {
  echo ($ok ? '  ✓ ' : '  ✗ ') . $label . "\n";
  $failed += $ok ? 0 : 1;
}
echo "FAILED_CHECKS=$failed\n";

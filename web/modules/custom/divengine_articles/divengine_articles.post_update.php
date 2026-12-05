<?php

/**
 * @file
 * Post update functions for Divengine Articles.
 */

declare(strict_types=1);

/**
 * Gives every sub-article the Development of its parent.
 *
 * Until now an article that changed Development left the articles below it
 * in the previous one, visible to its people.
 */
function divengine_articles_post_update_sub_articles_follow_parent(array &$sandbox): string {
  $database = \Drupal::database();
  if (!isset($sandbox['ids'])) {
    // Sub-articles whose Development differs from their parent's.
    $query = $database->select('node__kb_parent', 'p');
    $query->leftJoin('node__kb_development', 'd', 'd.entity_id = p.entity_id');
    $query->leftJoin('node__kb_development', 'pd', 'pd.entity_id = p.kb_parent_target_id');
    $query->fields('p', ['entity_id']);
    $query->where('COALESCE(d.kb_development_target_id, 0) <> COALESCE(pd.kb_development_target_id, 0)');
    $sandbox['ids'] = array_map('intval', $query->execute()->fetchCol());
    $sandbox['total'] = count($sandbox['ids']);
  }
  // Saving the topmost one moves the articles below it too.
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  foreach (array_splice($sandbox['ids'], 0, 20) as $id) {
    $article = $storage->load($id);
    $parent = $article?->get('kb_parent')->entity;
    if ($parent && (string) $article->get('kb_development')->target_id !== (string) $parent->get('kb_development')->target_id) {
      $article->setNewRevision(FALSE);
      $article->save();
    }
  }
  $sandbox['#finished'] = $sandbox['ids'] ? 1 - count($sandbox['ids']) / $sandbox['total'] : 1;
  return (string) t('@count sub-articles now belong to the Development of their parent.', ['@count' => $sandbox['total']]);
}

/**
 * Builds the node access grants that installation left unbuilt.
 *
 * Sites installed with the recipes kept core's default node grant instead of
 * the grants of knowledge articles, so node listings were not filtered by
 * Development until someone rebuilt content access permissions.
 *
 * Works in batches of 50 nodes. The existing grants are deleted first and the
 * rebuild flag stays set until the last batch, so an interrupted update fails
 * closed (no listing shows nodes without grants) and runs again on the next
 * updatedb.
 */
function divengine_articles_post_update_build_node_access(array &$sandbox): string {
  $rebuild = \Drupal::service(\Drupal\node\NodeAccessRebuild::class);
  $etm = \Drupal::entityTypeManager();
  $storage = $etm->getStorage('node');
  if (!isset($sandbox['last'])) {
    $default_grant = (bool) \Drupal::database()->select('node_access', 'na')
      ->condition('nid', 0)
      ->condition('grant_view', 0, '>')
      ->countQuery()->execute()->fetchField();
    if (!$default_grant && !$rebuild->needsRebuild()) {
      $sandbox['#finished'] = 1;
      return (string) t('Content access permissions were already built.');
    }
    $rebuild->setNeedsRebuild(TRUE);
    $etm->getAccessControlHandler('node')->deleteGrants();
    $sandbox['last'] = 0;
    $sandbox['done'] = 0;
    $sandbox['total'] = (int) $storage->getQuery()->accessCheck(FALSE)->count()->execute();
  }
  $nids = $storage->getQuery()->accessCheck(FALSE)
    ->condition('nid', $sandbox['last'], '>')
    ->sort('nid')
    ->range(0, 50)
    ->execute();
  $storage->resetCache($nids);
  $handler = $etm->getAccessControlHandler('node');
  $grant_storage = \Drupal::service('node.grant_storage');
  foreach ($storage->loadMultiple($nids) as $node) {
    $grant_storage->write($node, $handler->acquireGrants($node));
  }
  $sandbox['done'] += count($nids);
  $sandbox['last'] = $nids ? (int) max($nids) : $sandbox['last'];
  if ($nids && $sandbox['done'] < $sandbox['total']) {
    $sandbox['#finished'] = $sandbox['done'] / $sandbox['total'];
    return (string) t('Building content access permissions: @done of @total nodes.', ['@done' => $sandbox['done'], '@total' => $sandbox['total']]);
  }
  $rebuild->setNeedsRebuild(FALSE);
  \Drupal\Core\Cache\Cache::invalidateTags(['node_list']);
  $sandbox['#finished'] = 1;
  return (string) t('Content access permissions have been rebuilt for @total nodes.', ['@total' => $sandbox['total']]);
}

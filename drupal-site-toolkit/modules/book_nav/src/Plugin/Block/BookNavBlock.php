<?php
namespace Drupal\book_nav\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Url;
use Drupal\node\Entity\Node;

/**
 * @Block(
 *   id = "book_nav",
 *   admin_label = @Translation("Book Navigation")
 * )
 */
class BookNavBlock extends BlockBase {
  public function build() {
    $node = \Drupal::routeMatch()->getParameter('node');
    if (!$node instanceof Node || $node->bundle() !== 'book') {
      return [];
    }
    $bid = $node->id();
    $rows = \Drupal::database()->query("SELECT b.nid, b.weight, n.title FROM {book} b JOIN {node_field_data} n ON b.nid = n.nid WHERE b.bid = :bid AND b.nid != :bid ORDER BY b.weight ASC", [':bid' => $bid])->fetchAll();
    if (empty($rows)) {
      return [];
    }
    $items = [];
    foreach ($rows as $r) {
      $alias = \Drupal::service('path_alias.manager')->getAliasByPath('/node/' . $r->nid, \Drupal::languageManager()->getCurrentLanguage()->getId());
      $items[] = [
        '#type' => 'link',
        '#title' => $r->title,
        '#url' => Url::fromUserInput($alias ?: '/node/' . $r->nid),
      ];
    }
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['book-navigation']],
      'list' => [
        '#theme' => 'item_list',
        '#items' => $items,
      ],
    ];
  }
}


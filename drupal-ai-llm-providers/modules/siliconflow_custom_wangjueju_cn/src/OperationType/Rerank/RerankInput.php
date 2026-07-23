<?php

namespace Drupal\siliconflow_custom_wangjueju_cn\OperationType\Rerank;

use Drupal\ai\OperationType\InputBase;
use Drupal\ai\OperationType\InputInterface;

/**
 * Input object for rerank.
 */
class RerankInput extends InputBase implements InputInterface {

  /**
   * The query string.
   *
   * @var string
   */
  private string $query;

  /**
   * The documents to rerank.
   *
   * @var array
   */
  private array $documents;

  /**
   * The constructor.
   *
   * @param string $query
   *   The query string.
   * @param array $documents
   *   The documents to rerank.
   */
  public function __construct(string $query, array $documents) {
    $this->query = $query;
    $this->documents = $documents;
  }

  /**
   * Get the query.
   *
   * @return string
   *   The query.
   */
  public function getQuery(): string {
    return $this->query;
  }

  /**
   * Get the documents.
   *
   * @return array
   *   The documents.
   */
  public function getDocuments(): array {
    return $this->documents;
  }

  /**
   * {@inheritdoc}
   */
  public function toString(): string {
    return 'Query: ' . $this->query . ' | Documents: ' . count($this->documents);
  }

  /**
   * {@inheritdoc}
   */
  public function __toString(): string {
    return $this->toString();
  }

  /**
   * {@inheritdoc}
   */
  public function toArray(): array {
    return [
      'query' => $this->query,
      'documents' => $this->documents,
    ];
  }

}

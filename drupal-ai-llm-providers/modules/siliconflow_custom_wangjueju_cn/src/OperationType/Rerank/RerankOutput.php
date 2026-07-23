<?php

namespace Drupal\siliconflow_custom_wangjueju_cn\OperationType\Rerank;

use Drupal\ai\OperationType\OutputInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Output object for rerank.
 */
class RerankOutput implements OutputInterface {

  use StringTranslationTrait;

  /**
   * The reranked results.
   *
   * @var array
   */
  private array $results;

  /**
   * The raw response.
   *
   * @var array
   */
  private array $rawResponse;

  /**
   * The tags.
   *
   * @var array
   */
  private array $tags;

  /**
   * The constructor.
   *
   * @param array $results
   *   The reranked results.
   * @param array $rawResponse
   *   The raw response.
   * @param array $tags
   *   The tags.
   */
  public function __construct(array $results, array $rawResponse, array $tags = []) {
    $this->results = $results;
    $this->rawResponse = $rawResponse;
    $this->tags = $tags;
  }

  /**
   * Get the results.
   *
   * @return array
   *   The results.
   */
  public function getResults(): array {
    return $this->results;
  }

  /**
   * {@inheritdoc}
   */
  public function getRawResponse(): array {
    return $this->rawResponse;
  }

  /**
   * {@inheritdoc}
   */
  public function getTags(): array {
    return $this->tags;
  }

  /**
   * {@inheritdoc}
   */
  public function setTags(array $tags): void {
    $this->tags = $tags;
  }

  /**
   * {@inheritdoc}
   */
  public function getNormalized(): array {
    return $this->results;
  }

  /**
   * {@inheritdoc}
   */
  public function __toString(): string {
    return json_encode($this->results);
  }

}

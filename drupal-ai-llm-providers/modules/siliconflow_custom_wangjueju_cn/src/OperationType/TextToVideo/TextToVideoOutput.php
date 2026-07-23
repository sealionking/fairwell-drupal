<?php

namespace Drupal\siliconflow_custom_wangjueju_cn\OperationType\TextToVideo;

use Drupal\ai\OperationType\OutputInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Output object for text to video.
 */
class TextToVideoOutput implements OutputInterface {

  use StringTranslationTrait;

  /**
   * The video URL or binary data.
   *
   * @var string
   */
  private string $video;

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
   * @param string $video
   *   The video URL or data.
   * @param array $rawResponse
   *   The raw response.
   * @param array $tags
   *   The tags.
   */
  public function __construct(string $video, array $rawResponse, array $tags = []) {
    $this->video = $video;
    $this->rawResponse = $rawResponse;
    $this->tags = $tags;
  }

  /**
   * Get the video.
   *
   * @return string
   *   The video.
   */
  public function getVideo(): string {
    return $this->video;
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
    return ['video' => $this->video];
  }

  /**
   * {@inheritdoc}
   */
  public function __toString(): string {
    return $this->video;
  }

}

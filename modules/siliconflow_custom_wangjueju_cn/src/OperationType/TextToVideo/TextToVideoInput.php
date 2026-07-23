<?php

namespace Drupal\siliconflow_custom_wangjueju_cn\OperationType\TextToVideo;

use Drupal\ai\OperationType\InputBase;
use Drupal\ai\OperationType\InputInterface;

/**
 * Input object for text to video.
 */
class TextToVideoInput extends InputBase implements InputInterface {

  /**
   * The text prompt.
   *
   * @var string
   */
  private string $prompt;

  /**
   * The constructor.
   *
   * @param string $prompt
   *   The text prompt.
   */
  public function __construct(string $prompt) {
    $this->prompt = $prompt;
  }

  /**
   * Get the prompt.
   *
   * @return string
   *   The prompt.
   */
  public function getPrompt(): string {
    return $this->prompt;
  }

  /**
   * {@inheritdoc}
   */
  public function toString(): string {
    return $this->prompt;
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
      'prompt' => $this->prompt,
    ];
  }

}

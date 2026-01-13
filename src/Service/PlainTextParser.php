<?php

namespace Drupal\blueprint_builder\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Plain text blueprint parser.
 */
class PlainTextParser {

  use StringTranslationTrait;

  /**
   * The configuration factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * Regex patterns used for parsing plain text.
   */
  private $regex_patterns = [
    // e.g. "text (text)".
    'component' => '/^([\w \s]+) \((.*?)\)/',
    // e.g. "This is a description".
    'description' => '/^\"([^\"]+)\"/',
    // e.g. "required".
    'required' => '/^required/',
    // e.g. "multivalue 5".
    'multivalue_limit' => '/^multivalue (\d+)/',
    // e.g. "multivalue".
    'multivalue' => '/^multivalue/',
    // e.g. "limit 5".
    'character_limit' => '/^(\d+) characters/',
  ];

  /**
   * Tree structure used for storing the parsed text.
   *
   * @var array
   */
  private $blueprint;

  /**
   * Constructs a PlainTextParser object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The configuration factory.
   */
  public function __construct(ConfigFactoryInterface $config_factory) {
    $this->configFactory = $config_factory;
  }

  /**
   * Returns the parsed blueprint tree.
   *
   * @return array
   *  The parsed blueprint tree.
   */
  public function getBlueprint() {
    return $this->blueprint;
  }

  /**
   * Parses plain text into the blueprint tree structure.
   *
   * @param string $text
   *  The plain text to parse.
   * @param int $indentation
   *  The number of spaces used for indentation.
   */
  public function parseText($text, $indentation = 3) {
    $lines = explode("\n", $text);
    $this->blueprint = [];

    // Parse the text line by line.
    foreach ($lines as $line) {
      if (!empty(rtrim(trim($line), "\r\n"))) {
        // Determine depth from indentation and trim the line.
        $indent = strspn($line, ' ') / $indentation;
        $trim_line = trim($line);

        // Classify the node as a component or property using regex.
        if (preg_match($this->regex_patterns['component'], $trim_line, $matches)) {
          $line_type = 'component';
          $component_name = $matches[1];
          $component_type = $matches[2];
          $node = [ 'type' => 'component', 'subtype' => $component_type, 'name' => $component_name, 'properties' => [], 'children' => [] ];
        }
        else {
          $line_type = 'property';
          $property_value = $trim_line;
          $node = [ 'type' => 'property' ];

          // Further classify the property subtype e.g. "description", "required", "multivalue", "limit"
          if (preg_match($this->regex_patterns['description'], $property_value, $matches)) {
            $node['subtype'] = 'description';
            $node['value'] = $matches[1];
          }
          else if (preg_match($this->regex_patterns['required'], $property_value)) {
            $node['subtype'] = 'required';
            $node['value'] = TRUE;
          }
          else if (preg_match($this->regex_patterns['multivalue_limit'], $property_value)) {
            $node['subtype'] = 'multivalue_limit';
            $node['value'] = $matches[1];
          }
          else if (preg_match($this->regex_patterns['multivalue'], $property_value)) {
            $node['subtype'] = 'multivalue';
            $node['value'] = TRUE;
          }
          else if (preg_match($this->regex_patterns['character_limit'], $property_value, $matches)) {
            $node['subtype'] = 'character_limit';
            $node['value'] = $matches[1];
          }
          else {
            $node['subtype'] = 'unrecognized';
            $node['value'] = $property_value;
          }
        }

        // Add the node to the blueprint tree.
        if ($indent > 0) {
          $current_node = &$this->blueprint;
          for ($i = 0; $i < $indent; $i++) {
            if ($i + 1 < $indent) {
              $current_node = &$current_node[count($current_node) - 1]['children'];
            }
            else {
              if ($line_type == 'component') {
                $current_node = &$current_node[count($current_node) - 1]['children'];
              }
              else if ($line_type == 'property') {
                $current_node = &$current_node[count($current_node) - 1]['properties'];
              }
            }
          }
          $current_node[] = $node;
        }
        else {
          $this->blueprint[] = $node;
        }
      }
    }

    return $this;
  }

}

<?php

namespace Drupal\blueprint_builder\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\NodeType;
use stdClass;

/**
 * Processes a blueprint and creates the necessary entities.
 */
class BlueprintProcessor {

  use StringTranslationTrait;

  /**
   * The configuration factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * Constructs a BlueprintProcessor object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The configuration factory.
   */
  public function __construct(ConfigFactoryInterface $config_factory) {
    $this->configFactory = $config_factory;
  }

  /**
   * Retrieves the description property from the given array of properties.
   *
   * @param array $properties The array of properties to search in.
   * @return mixed|null The description property if found, null otherwise.
   */
  private function getDescriptionProperty($properties) {
    $description_property = array_filter($properties, function ($property) {
      return isset($property['subtype']) && $property['subtype'] === 'description';
    });

    return reset($description_property);
  }

  /**
   * Retrieves the "required" property from the given array of properties.
   *
   * @param array $properties The array of properties to search.
   * @return mixed|null The first required property, or null if none found.
   */
  private function getRequiredProperty($properties) {
    $required_property = array_filter($properties, function ($property) {
      return isset($property['subtype']) && $property['subtype'] === 'required';
    });

    return reset($required_property);
  }

  /**
   * Retrieves the character limit property from the given array of properties.
   *
   * @param array $properties The array of properties to search in.
   * @return mixed|null The character limit property, or null if not found.
   */
  private function getCharacterLimitProperty($properties) {
    $required_property = array_filter($properties, function ($property) {
      return isset($property['subtype']) && $property['subtype'] === 'character_limit';
    });

    return reset($required_property);
  }

  /**
   * Retrieves the multivalue limit property from the given array of properties.
   *
   * @param array $properties The array of properties to search in.
   * @return mixed|null The multivalue limit property, or null if not found.
   */
  private function getMultivalueLimitProperty($properties) {
    $multivalue_limit_property = array_filter($properties, function ($property) {
      return isset($property['subtype']) && $property['subtype'] === 'multivalue_limit';
    });

    return reset($multivalue_limit_property);
  }

  /**
   * Retrieves the first multivalue property from the given array of properties.
   *
   * @param array $properties The array of properties to search.
   * @return mixed|null The first multivalue property found, or null if none is found.
   */
  private function getMultivalueProperty($properties) {
    $multivalue_property = array_filter($properties, function ($property) {
      return isset($property['subtype']) && $property['subtype'] === 'multivalue';
    });

    return reset($multivalue_property);
  }

  /**
   * Processes a blueprint and creates the necessary entities.
   *
   * @param array $blueprint
   *   The blueprint to process.
   */
  public function processBlueprintTree($blueprint) {
    foreach ($blueprint as $node) {
      if ($node['type'] == 'component') {
        $this->processBlueprintComponent($node);
      }
    }
  }

  /**
   * Processes a blueprint component.
   *
   * @param array $component The blueprint component to process.
   * @return void
   */
  public function processBlueprintComponent($component) {
    switch ($component['subtype']) {
      case 'content type':
        $this->processContentType($component);
        break;
    }
  }

  /**
   * Processes the children for a blueprint component.
   *
   * This method iterates over the given array of children and processes each child based on its subtype.
   * If the subtype is 'group', the child is processed as a group.
   * If the subtype is 'plain text', 'rich text', 'date', or 'select', the child is processed as a field.
   *
   * @param array $children The array of children to process.
   * @param string $entity_type The entity type of the blueprint.
   * @param string $entity_bundle The machine name of the content type.
   * @return void
   */
  public function processChildren($children, $entity_type, $entity_bundle) {
    foreach ($children as $child) {
      switch ($child['subtype']) {
        case 'group':
          $this->processGroup($child, $entity_type, $entity_bundle);
          break;

        case 'plain text':
        case 'rich text':
        case 'date':
        case 'select':
          $this->processField($child, $entity_type, $entity_bundle);
          break;
      }
    }
  }

  /**
   * Processes a "content type" blueprint component.
   * This method creates a new node type entity and processes its children.
   *
   * @param array $content_type The "content type" component to process.
   * @return void
   */
  public function processContentType($content_type) {
    $content_type_properties = $content_type['properties'];
    $content_type_children = $content_type['children'];

    $content_type_name = $content_type['name'];
    $entity_bundle = strtolower(str_replace(' ', '_', $content_type_name));

    $content_type_description = $this->getDescriptionProperty($content_type_properties)['value'];

    $content_type = NodeType::create([
      'type' => $entity_bundle,
      'name' => $content_type_name,
      'description' => $content_type_description,
      'new_revision' => TRUE,
    ])->save();

    $this->processChildren($content_type_children, 'node', $entity_bundle);
  }

  /**
   * Processes a "group" blueprint component.
   * This method creates a new field group entity and processes its children.
   *
   * @param array $group The group to be processed.
   * @param string $entity_type The entity type.
   * @param string $entity_bundle The machine name of the content type.
   * @return void
   */
  public function processGroup($group, $entity_type, $entity_bundle) {
    $group_properties = $group['properties'];
    $group_children = $group['children'];

    $group_name = $group['name'];
    $group_machine_name = strtolower(str_replace(' ', '_', $group_name));

    $group_children_names = array_map(function($child) {
      return strtolower(str_replace(' ', '_', $child['name']));
    }, $group_children);

    $field_group = new stdClass();
    $field_group->disabled = FALSE;
    $field_group->api_version = 1;
    $field_group->identifier = "group_{$group_machine_name}";
    $field_group->group_name = $group_machine_name;
    $field_group->context = 'form';
    $field_group->entity_type = $entity_type;
    $field_group->bundle = $entity_bundle;
    $field_group->mode = 'default';
    $field_group->label = $group_name;
    $field_group->children = $group_children_names;
    $field_group->format_type = 'fieldset';
    $field_group->format_settings = [];
    $field_group->region = 'content';
    field_group_group_save($field_group);

    $this->processChildren($group_children, $entity_type, $entity_bundle);
  }

  /**
   * Processes field blueprint components.
   * This method processes a field based on its subtype.
   *
   * @param array $field The field to be processed.
   * @param string $entity_type The entity type of the field.
   * @param string $entity_bundle The machine name of the content type.
   * @return void
   */
  public function processField($field, $entity_type, $entity_bundle) {
    switch ($field['subtype']) {
      case 'plain text':
        $this->processPlainTextField($field, $entity_type, $entity_bundle);
        break;
      case 'rich text':
        $this->processFormattedTextField($field, $entity_type, $entity_bundle);
        break;
      case 'date':
        $this->processDateField($field, $entity_type, $entity_bundle);
        break;
      case 'select':
        $this->processSelectField($field, $entity_type, $entity_bundle);
        break;
    }
  }

  /**
   * Processes a "plain text" field blueprint component.
   * This method creates a new field storage and field configuration entity for the given field.
   *
   * @param array $field The field to be processed.
   * @param string $entity_type The entity type of the field.
   * @param string $entity_bundle The machine name of the content type.
   * @return void
   */
  public function processPlainTextField($field, $entity_type, $entity_bundle) {
    $field_properties = $field['properties'];

    $field_name = $field['name'];
    $field_machine_name = strtolower(str_replace(' ', '_', $field_name));

    $field_description = $this->getDescriptionProperty($field_properties)['value'];
    $field_required = $this->getRequiredProperty($field_properties)['value'];
    $field_multivalue = $this->getMultivalueProperty($field_properties)['value'];
    $field_multivalue_limit = $this->getMultivalueLimitProperty($field_properties)['value'];
    $field_character_limit = $this->getCharacterLimitProperty($field_properties)['value'];

    $field_storage = FieldStorageConfig::loadByName($entity_type, $field_machine_name);
    if (!$field_storage) {
      $field_storage = FieldStorageConfig::create([
        'field_name' => $field_machine_name,
        'entity_type' => $entity_type,
        'type' => 'string',
        'settings' => [
          'max_length' => 255,
        ],
      ])->save();
    }

    $field = FieldConfig::loadByName($entity_type, $entity_bundle, $field_machine_name);
    if (!$field) {
      $field = FieldConfig::create([
        'field_name' => $field_machine_name,
        'entity_type' => $entity_type,
        'bundle' => $entity_bundle,
        'label' => $field_name,
        'description' => $field_description,
        'required' => $field_required,
        'multiple' => $field_multivalue,
        'cardinality' => $field_multivalue ? ($field_multivalue_limit ? $field_multivalue_limit : - 1) : 1,
      ])->save();
    }

    $form_display = EntityFormDisplay::load("{$entity_type}.{$entity_bundle}.default");
    if (!$form_display->getComponent($field_machine_name)) {
      $form_display->setComponent($field_machine_name, [
        'type' => 'string_textfield',
        'weight' => 1,
        'region' => 'content',
      ])->save();
    }
  }

  /**
   * Processes a "rich text" field blueprint component.
   * This method creates a new field storage and field configuration entity for the given field.
   *
   * @param array $field The field properties.
   * @param string $entity_type The entity type, e.g. 'node'.
   * @param string $entity_bundle The machine name of the bundle, e.g. 'article'.
   * @return void
   */
  public function processFormattedTextField($field, $entity_type, $entity_bundle) {
    $field_properties = $field['properties'];

    $field_name = $field['name'];
    $field_machine_name = strtolower(str_replace(' ', '_', $field_name));

    $field_description = $this->getDescriptionProperty($field_properties)['value'];
    $field_required = $this->getRequiredProperty($field_properties)['value'];
    $field_multivalue = $this->getMultivalueProperty($field_properties)['value'];
    $field_multivalue_limit = $this->getMultivalueLimitProperty($field_properties)['value'];
    $field_character_limit = $this->getCharacterLimitProperty($field_properties)['value'];

    $field_storage = FieldStorageConfig::loadByName($entity_type, $field_machine_name);
    if (!$field_storage) {
      $field_storage = FieldStorageConfig::create([
        'field_name' => $field_machine_name,
        'entity_type' => $entity_type,
        'type' => 'text_with_summary',
        'settings' => [
          'max_length' => $field_character_limit,
        ],
      ])->save();
    }

    $field = FieldConfig::loadByName($entity_type, $entity_bundle, $field_machine_name);
    if (!$field) {
      $field = FieldConfig::create([
        'field_name' => $field_machine_name,
        'entity_type' => $entity_type,
        'bundle' => $entity_bundle,
        'label' => $field_name,
        'description' => $field_description,
        'required' => $field_required,
        'multiple' => $field_multivalue,
        'settings' => [
          'text_processing' => 1,
        ],
      ])->save();
    }

    $form_display = EntityFormDisplay::load("{$entity_type}.{$entity_bundle}.default");
    if (!$form_display->getComponent($field_machine_name)) {
      $form_display->setComponent($field_machine_name, [
        'type' => 'text_textarea_with_summary',
        'weight' => 1,
        'region' => 'content',
      ])->save();
    }
  }

  /**
   * Process a "date" field blueprint component.
   * This method creates a new field storage and field configuration entity for the given field.
   *
   * @param array $field The field properties.
   * @param string $entity_type The entity type.
   * @param string $entity_bundle The content type machine name.
   * @return void
   */
  public function processDateField($field, $entity_type, $entity_bundle) {
    $field_properties = $field['properties'];

    $field_name = $field['name'];
    $field_machine_name = strtolower(str_replace(' ', '_', $field_name));

    $field_description = $this->getDescriptionProperty($field_properties)['value'];
    $field_required = $this->getRequiredProperty($field_properties)['value'];
    $field_multivalue = $this->getMultivalueProperty($field_properties)['value'];
    $field_multivalue_limit = $this->getMultivalueLimitProperty($field_properties)['value'];

    $field_storage = FieldStorageConfig::loadByName($entity_type, $field_machine_name);
    if (!$field_storage) {
      $field_storage = FieldStorageConfig::create([
        'field_name' => $field_machine_name,
        'entity_type' => $entity_type,
        'type' => 'datetime',
        'settings' => [
          'datetime_type' => 'date',
        ],
      ])->save();
    }

    $field = FieldConfig::loadByName($entity_type, $entity_bundle, $field_machine_name);
    if (!$field) {
      $field = FieldConfig::create([
        'field_name' => $field_machine_name,
        'entity_type' => $entity_type,
        'bundle' => $entity_bundle,
        'label' => $field_name,
        'description' => $field_description,
        'required' => $field_required,
        'multiple' => $field_multivalue,
        'cardinality' => $field_multivalue ? ($field_multivalue_limit ? $field_multivalue_limit : - 1) : 1,
      ])->save();
    }

    $form_display = EntityFormDisplay::load("{$entity_type}.{$entity_bundle}.default");
    if (!$form_display->getComponent($field_machine_name)) {
      $form_display->setComponent($field_machine_name, [
        'type' => 'datetime_default',
        'weight' => 1,
        'region' => 'content',
      ])->save();
    }

    /* $view_display = EntityViewDisplay::load("{$entity_type}.{$entity_bundle}.default");
    if (!$view_display->getComponent($field_machine_name)) {
      $view_display->setComponent($field_machine_name, [
        'label' => 'above',
        'type' => 'datetime_default',
        'weight' => 10,
      ])->save();
    } */
  }

  /**
   * Process a "select" field blueprint component.
   * This method creates a new field storage and field configuration entity for the given field.
   *
   * @param array $field The field properties.
   * @param string $entity_type The entity type.
   * @param string $entity_bundle The machine name of the content type.
   * @return void
   */
  public function processSelectField($field, $entity_type, $entity_bundle) {
    $field_properties = $field['properties'];

    $field_name = $field['name'];
    $field_machine_name = strtolower(str_replace(' ', '_', $field_name));

    $field_description = $this->getDescriptionProperty($field_properties)['value'];
    $field_required = $this->getRequiredProperty($field_properties)['value'];
    $field_multivalue = $this->getMultivalueProperty($field_properties)['value'];
    $field_multivalue_limit = $this->getMultivalueLimitProperty($field_properties)['value'];

    $field_storage = FieldStorageConfig::loadByName($entity_type, $field_machine_name);
    if (!$field_storage) {
      $field_storage = FieldStorageConfig::create([
        'field_name' => $field_machine_name,
        'entity_type' => $entity_type,
        'type' => 'list_string',
        'settings' => [
          'allowed_values' => [],
        ],
      ])->save();
    }

    $field = FieldConfig::loadByName($entity_type, $entity_bundle, $field_machine_name);
    if (!$field) {
      $field = FieldConfig::create([
        'field_name' => $field_machine_name,
        'entity_type' => $entity_type,
        'bundle' => $entity_bundle,
        'label' => $field_name,
        'description' => $field_description,
        'required' => $field_required,
        'multiple' => $field_multivalue,
        'cardinality' => $field_multivalue ? ($field_multivalue_limit ? $field_multivalue_limit : - 1) : 1,
      ])->save();
    }

    $form_display = EntityFormDisplay::load("{$entity_type}.{$entity_bundle}.default");
    if (!$form_display->getComponent($field_machine_name)) {
      $form_display->setComponent($field_machine_name, [
        'type' => 'options_select',
        'weight' => 1,
        'region' => 'content',
      ])->save();
    }
  }

}

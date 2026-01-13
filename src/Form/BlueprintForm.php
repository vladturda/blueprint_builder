<?php

namespace Drupal\blueprint_builder\Form;

use Drupal\blueprint_builder\Service\PlainTextParser;
use Drupal\blueprint_builder\Service\BlueprintProcessor;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form controller for the Blueprint prototype.
 */
class BlueprintForm extends FormBase {

  /**
   * The plain text parser service.
   *
   * @var \Drupal\blueprint_builder\Service\PlainTextParser
   */
  protected $plainTextParser;

  /**
   * The blueprint processor service.
   *
   * @var \Drupal\blueprint_builder\Service\BlueprintProcessor
   */
  protected $blueprintProcessor;

  /**
   * Constructs a BlueprintForm object.
   *
   * @param \Drupal\blueprint_builder\Service\PlainTextParser $plain_text_parser
   *   The plain text parser service.
   * @param \Drupal\blueprint_builder\Service\BlueprintProcessor $blueprint_processor
   *   The blueprint processor service.
   */
  public function __construct(PlainTextParser $plain_text_parser, BlueprintProcessor $blueprint_processor) {
    $this->plainTextParser = $plain_text_parser;
    $this->blueprintProcessor = $blueprint_processor;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('blueprint_builder.plain_text_parser'),
      $container->get('blueprint_builder.blueprint_processor')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'blueprint_builder_blueprint_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['blueprint_plain'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Blueprint'),
      '#description' => $this->t('Plain text blueprint of the entity.'),
      '#required' => TRUE,
    ];

    $form['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Generate'),
      '#button_type' => 'primary'
    ];

    if ($form_state->hasValue('blueprint')) {
      $blueprint = $form_state->getValue('blueprint');
      $form['markup'] = [
        '#markup' => '<pre>' . print_r($blueprint, TRUE) . '</pre>',
      ];
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $blueprint_string = $form_state->getValue('blueprint_plain');

    $blueprint = $this->plainTextParser->parseText($blueprint_string)->getBlueprint();
    $this->blueprintProcessor->processBlueprintTree($blueprint);

    $form_state->setValue('blueprint', $blueprint);

    $form_state->setRebuild();
  }
}

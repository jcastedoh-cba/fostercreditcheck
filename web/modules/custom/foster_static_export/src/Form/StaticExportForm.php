<?php

declare(strict_types=1);

namespace Drupal\foster_static_export\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Utility\Error;
use Drupal\foster_static_export\StaticExporter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Lets authorized users build the public export without waiting for cron.
 */
final class StaticExportForm extends FormBase {

  public function __construct(
    #[Autowire(service: 'foster_static_export.exporter')]
    private readonly StaticExporter $exporter,
  ) {}

  public function getFormId(): string {
    return 'foster_static_export_generate';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['description'] = [
      '#markup' => $this->t('Generate the public pages and their assets in static/ and replace the private database backup at @path.', ['@path' => StaticExporter::BACKUP_FILE]),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Generate static site'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    try {
      $pages = $this->exporter->export();
      if ($pages === 0) {
        $this->messenger()->addWarning($this->t('A static export is already running.'));
        return;
      }
      $this->messenger()->addStatus($this->formatPlural($pages, 'Generated the static site with one public page.', 'Generated the static site with @count public pages.'));
      $this->messenger()->addStatus($this->t('Database backup updated at @path.', ['@path' => StaticExporter::BACKUP_FILE]));
    }
    catch (\Exception $exception) {
      Error::logException($this->getLogger('foster_static_export'), $exception);
      $this->messenger()->addError($this->t('The static export failed. See the Drupal log for details.'));
    }
  }

}

<?php

declare(strict_types=1);

namespace Drupal\foster_homepage\Plugin\Block;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * Displays an optional CBA-styled announcement above the page content.
 */
#[Block(id: 'foster_site_alert', admin_label: new TranslatableMarkup('Foster site alert'))]
final class SiteAlertBlock extends BlockBase {

  public function defaultConfiguration(): array {
    return ['message' => '', 'link_label' => '', 'link_destination' => ''];
  }

  public function blockForm($form, FormStateInterface $form_state): array {
    $form['message'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Announcement'),
      '#description' => $this->t('An empty announcement keeps the banner hidden.'),
      '#maxlength' => 255,
      '#default_value' => $this->configuration['message'],
    ];
    $form['link_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Optional link label'),
      '#default_value' => $this->configuration['link_label'],
    ];
    $form['link_destination'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Optional link destination'),
      '#description' => $this->t('Enter a path such as /resources or a full HTTP or HTTPS URL.'),
      '#maxlength' => 1024,
      '#default_value' => $this->configuration['link_destination'],
    ];
    return $form;
  }

  public function blockValidate($form, FormStateInterface $form_state): void {
    $label = trim((string) $form_state->getValue('link_label'));
    $destination = trim((string) $form_state->getValue('link_destination'));
    if (($label === '') !== ($destination === '')) {
      $form_state->setError($form['link_destination'], $this->t('Provide both a link label and a destination, or leave both empty.'));
    }
    elseif ($destination !== '' && $this->createLinkUrl($destination) === NULL) {
      $form_state->setError($form['link_destination'], $this->t('Enter a valid site path or HTTP or HTTPS URL.'));
    }
  }

  public function blockSubmit($form, FormStateInterface $form_state): void {
    foreach (['message', 'link_label', 'link_destination'] as $key) {
      $this->configuration[$key] = trim((string) $form_state->getValue($key));
    }
  }

  public function build(): array {
    $message = trim($this->configuration['message']);
    if ($message === '') {
      return [];
    }

    $url = $this->createLinkUrl($this->configuration['link_destination']);
    $link = $url && $this->configuration['link_label'] !== '' ? [
      '#type' => 'link',
      '#title' => $this->configuration['link_label'],
      '#url' => $url,
      '#attributes' => ['class' => ['cba-site-alert__link']],
    ] : [];

    return [
      '#theme' => 'foster_homepage_site_alert',
      '#message' => $message,
      '#link' => $link,
      '#attached' => ['library' => ['cba/site-features']],
    ];
  }

  private function createLinkUrl(string $destination): ?Url {
    if (str_starts_with($destination, '/') && !str_starts_with($destination, '//') && !str_contains($destination, '\\')) {
      return Url::fromUserInput($destination);
    }
    if (preg_match('#^https?://#i', $destination) && UrlHelper::isValid($destination, TRUE)) {
      return Url::fromUri($destination);
    }
    return NULL;
  }

}

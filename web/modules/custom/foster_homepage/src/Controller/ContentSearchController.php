<?php

declare(strict_types=1);

namespace Drupal\foster_homepage\Controller;

use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Url;
use Drupal\search\Controller\SearchController;
use Drupal\search\SearchPageInterface;
use Drupal\search\SearchPageRepositoryInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Presents Drupal's indexed content search using the shared CBA layout.
 */
final class ContentSearchController extends SearchController {

  public function __construct(
    SearchPageRepositoryInterface $search_page_repository,
    RendererInterface $renderer,
    private readonly PagerManagerInterface $pagerManager,
  ) {
    parent::__construct($search_page_repository, $renderer);
  }

  /**
   * {@inheritdoc}
   */
  public function view(Request $request, SearchPageInterface $entity): array {
    $build = parent::view($request, $entity);
    $searched = $entity->getPlugin()->isSearchExecutable();
    $results = $build['search_results']['#items'];
    $pager = $this->pagerManager->getPager();
    $status = '';
    if ($results && $pager) {
      $start = $pager->getCurrentPage() * $pager->getLimit() + 1;
      $status = $this->formatPlural($pager->getTotalItems(), 'Showing 1 result', 'Showing @start–@end of @count results', [
        '@start' => $start,
        '@end' => $start + count($results) - 1,
      ]);
    }

    $form = $build['search_form'];
    $form['#attributes']['class'][] = 'cba-search-form';
    $form['#attributes']['role'] = 'search';
    $form['basic']['#attributes']['class'] = ['cba-search-form__keywords'];
    $form['basic']['keys']['#title'] = $this->t('Search resources');
    $form['basic']['keys']['#attributes']['placeholder'] = $this->t('Search the Site');
    $form['search_links'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['cba-search-form__filters']],
      'help' => $form['help_link'],
      'clear' => [
        '#type' => 'link',
        '#title' => $this->t('Clear search'),
        '#url' => Url::fromRoute('search.view_node_search'),
        '#attributes' => ['class' => ['cba-search-form__clear']],
        '#access' => $searched,
      ],
    ];
    unset($form['help_link']);

    $heading = $this->t('Search Results');
    $results['#cache'] = $build['search_results']['#cache'] ?? [];
    $build['#cache']['contexts'][] = 'url.query_args:f';
    $build['#cache']['contexts'][] = 'url.query_args:page';

    return [
      '#theme' => 'foster_homepage_content_search',
      '#title' => $heading,
      '#heading' => $heading,
      '#form' => $form,
      '#status' => $status,
      '#results' => $results,
      '#pager' => $build['pager'],
      '#searched' => $searched,
      '#cache' => $build['#cache'],
      '#attached' => ['library' => ['cba/search']],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function searchHelp(SearchPageInterface $entity): array {
    $build = parent::searchHelp($entity);
    $heading = $this->t('About searching');

    return [
      '#theme' => 'foster_homepage_search_help',
      '#title' => $heading,
      '#heading' => $heading,
      '#tips' => $build['search_help']['list']['#items'],
      '#attached' => ['library' => ['foster_homepage/section_heading']],
    ];
  }

}

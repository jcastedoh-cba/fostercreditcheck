<?php

declare(strict_types=1);

namespace Drupal\foster_static_export\Drush\Commands;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\foster_static_export\StaticExporter;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Commands for building the standalone Foster website.
 */
final class StaticExportCommands extends DrushCommands {

  use AutowireTrait;

  public function __construct(
    #[Autowire(service: 'foster_static_export.exporter')]
    private readonly StaticExporter $exporter,
  ) {
    parent::__construct();
  }

  #[CLI\Command(name: 'foster:static-export', description: 'Build the standalone public Foster website.')]
  public function export(): void {
    $pages = $this->exporter->export();
    $message = $pages > 0
      ? sprintf('Exported %d public content pages to static/ and updated %s.', $pages, StaticExporter::BACKUP_FILE)
      : 'A static export is already running.';
    $this->logger()->notice($message);
  }

}

<?php

declare(strict_types=1);

namespace JR\Tracker\Command;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
  name: 'cache:warmup',
  description: 'Validates the Doctrine mapping and warms up the metadata cache'
)]
class CacheWarmupCommand extends Command
{
  public function __construct(private readonly EntityManagerInterface $entityManager)
  {
    parent::__construct();
  }

  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    // Validating loads the metadata of every entity, which stores it in the metadata cache. Runs in the image build,
    // so a broken mapping fails the build instead of the running API.
    $errors = (new SchemaValidator($this->entityManager))->validateMapping();

    if ($errors) {
      foreach ($errors as $class => $classErrors) {
        foreach ($classErrors as $error) {
          $output->writeln(sprintf('<error>%s: %s</error>', $class, $error));
        }
      }

      return Command::FAILURE;
    }

    $output->writeln('Doctrine mapping is valid, metadata cache warmed up');

    return Command::SUCCESS;
  }
}

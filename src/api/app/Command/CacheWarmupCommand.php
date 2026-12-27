<?php

declare(strict_types=1);

namespace JR\Tracker\Command;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
  name: 'cache:warmup',
  description: 'Loads the metadata of all entities into the Doctrine metadata cache'
)]
class CacheWarmupCommand extends Command
{
  public function __construct(private readonly EntityManagerInterface $entityManager)
  {
    parent::__construct();
  }

  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    // Runs in the image build: a mapping Doctrine cannot load throws here and fails the build instead of the
    // running API.
    // TODO: switch to SchemaValidator::validateMapping() once the existing mapping findings (#151) are fixed, so that
    // inconsistent mappings fail the build too.
    $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();

    $output->writeln(sprintf('Doctrine metadata cache warmed up (%d entities)', count($metadata)));

    return Command::SUCCESS;
  }
}

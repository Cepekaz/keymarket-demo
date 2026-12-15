<?php

declare(strict_types=1);

namespace App\Command;

use App\Seed\DemoDataSeeder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * php bin/console app:seed          -> fills an empty database (does nothing if products exist)
 * php bin/console app:seed --force  -> wipes everything, users and orders included, and seeds again
 *
 * The production container runs the first form on every start, so a fresh
 * database is filled automatically and an existing one is left alone.
 */
#[AsCommand(name: 'app:seed', description: 'Load the demo catalog, sellers, keys and homepage content')]
final class SeedCommand extends Command
{
    public function __construct(private readonly DemoDataSeeder $seeder)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Delete ALL data (users and orders too) and seed again');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = (bool) $input->getOption('force');

        if ($force && $input->isInteractive()
            && !$io->confirm('This deletes ALL data, including users and orders. Continue?', false)) {
            return Command::FAILURE;
        }

        $started = microtime(true);
        $counts = $this->seeder->seed($force);

        if ($counts === null) {
            $io->note('The database already has products, so nothing was changed. Use --force to start over.');

            return Command::SUCCESS;
        }

        $io->table(['Table', 'Rows'], array_map(null, array_keys($counts), array_values($counts)));
        $io->success(sprintf(
            'Demo data loaded in %.1f s. Demo login: %s / %s',
            microtime(true) - $started,
            DemoDataSeeder::DEMO_EMAIL,
            DemoDataSeeder::DEMO_PASSWORD,
        ));

        return Command::SUCCESS;
    }
}

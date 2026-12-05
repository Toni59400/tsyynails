<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\PhotoRepository;
use App\Service\Media\Vignettes;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Produit les versions WebP légères des photos qui n'en ont pas encore (photos envoyées avant leur création,
 * ou dont la production a échoué). Lancée chaque heure : sans photo nouvelle, elle ne fait que vérifier des fichiers.
 */
#[AsCommand(name: 'app:photos:vignettes', description: 'Produit les versions légères (WebP) des photos de la galerie')]
final class GenererVignettesCommand extends Command
{
    public function __construct(
        private readonly PhotoRepository $photos,
        private readonly Vignettes $vignettes,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('toutes', null, InputOption::VALUE_NONE, 'Refait aussi les versions existantes');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!Vignettes::disponible()) {
            $io->note('Extension GD avec WebP absente : les photos d\'origine restent affichées.');

            return Command::SUCCESS;
        }

        $produites = 0;
        $echecs = 0;
        foreach ($this->photos->findAll() as $photo) {
            if (!$input->getOption('toutes') && $this->vignettes->existent($photo->getFichier())) {
                continue;
            }
            $this->vignettes->generer($photo->getFichier()) ? ++$produites : ++$echecs;
        }

        if ($produites > 0 || $echecs > 0) {
            $io->success(\sprintf('%d photo(s) allégée(s)%s.', $produites, $echecs > 0 ? \sprintf(', %d impossible(s) (original conservé)', $echecs) : ''));
        }

        return Command::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Command;

use Lohndruckerei\Vectura\Service\Logistics\ShippingCostService;
use Lohndruckerei\Vectura\Service\Logistics\SupplierCostImport;
use Shopware\Core\Framework\Context;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Startdaten der Ist-Kosten aus der Lieferanten-Auswertung (docs/contract/logistik-vorschlaege.md Abschnitt 5).
 * CSV und Mapping liegen außerhalb des Repositorys (F3 a). Wiederholbar: Gleiche Aufträge ergeben dieselben Einträge.
 */
#[AsCommand(name: 'ld-vectura:shipping-cost:import', description: 'Importiert Ist-Versandkosten eines Lieferanten (CSV der Auswertung) als Startdaten')]
class ShippingCostImportCommand extends Command
{
    public function __construct(private readonly ShippingCostService $costService)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('csv', InputArgument::REQUIRED, 'CSV aus docs/werkzeuge/comdatek-auswertung.js (lokal, nicht im Repository)')
            ->addOption('mapping', null, InputOption::VALUE_REQUIRED, 'Mapping-Datei (JSON, lokal): Paketpreis, Services, Materialien')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Nur prüfen und zusammenfassen, nichts speichern')
            ->addOption('include-warned', null, InputOption::VALUE_NONE, 'Auch Zeilen mit Warnungen der Auswertung übernehmen');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $csvPath = (string) $input->getArgument('csv');
        $mappingPath = (string) $input->getOption('mapping');
        if (!is_file($csvPath) || !is_readable($csvPath)) {
            $io->error(\sprintf('CSV nicht lesbar: %s', $csvPath));

            return self::FAILURE;
        }
        if ($mappingPath === '' || !is_file($mappingPath)) {
            $io->error('Mapping-Datei fehlt (--mapping=<datei.json>).');

            return self::FAILURE;
        }
        $mapping = json_decode((string) file_get_contents($mappingPath), true);
        if (!\is_array($mapping)) {
            $io->error('Mapping-Datei ist kein gültiges JSON.');

            return self::FAILURE;
        }

        try {
            $result = SupplierCostImport::parse((string) file_get_contents($csvPath), $mapping, (bool) $input->getOption('include-warned'));
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return self::FAILURE;
        }

        $byType = [];
        foreach ($result['rows'] as $row) {
            $byType[$row['costType']] = ($byType[$row['costType']] ?? 0.0) + $row['amount'];
        }
        ksort($byType);
        $io->table(['Kostenart', 'Summe netto'], array_map(static fn (string $type, float $sum): array => [$type, number_format($sum, 2, ',', '.') . ' €'], array_keys($byType), $byType));
        $io->text(\sprintf('%d Aufträge, %d Einträge, %d übersprungen, %d Warnungen.', $result['orders'], \count($result['rows']), \count($result['skipped']), \count($result['warnings'])));
        foreach (\array_slice([...$result['skipped'], ...$result['warnings']], 0, 20) as $note) {
            $io->text('  – ' . $note);
        }

        if ($input->getOption('dry-run')) {
            $io->note('Probelauf: nichts gespeichert.');

            return self::SUCCESS;
        }

        $context = Context::createCLIContext();
        foreach ($result['rows'] as $row) {
            $this->costService->record($row, $context);
        }
        $io->success(\sprintf('%d Einträge gespeichert (Herkunft supplier_file, Rang 2).', \count($result['rows'])));

        return self::SUCCESS;
    }
}

<?php

namespace Symbiote\ElasticSearch;

use SilverStripe\Security\Permission;
use SilverStripe\Control\Director;
use SilverStripe\Versioned\Versioned;
use SilverStripe\Core\Extensible;
use SilverStripe\Dev\BuildTask;
use SilverStripe\Core\Config\Config;
use Heyday\Elastica\ElasticaService;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\ORM\DB;
use SilverStripe\PolyExecution\PolyOutput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 *
 *
 * @author marcus
 */
class VersionedReindexTask extends BuildTask
{

    protected static string $commandName = "ElasticSearchVersionedReindexTask";

    protected string $title = 'Elastic Search Reindex to include Versioned content';

    protected static string $description = 'Refreshes the elastic search index including versioned content';

    public function __construct(private readonly \Heyday\Elastica\ElasticaService $service)
    {
    }

    #[\Override]
    public function getOptions(): array
    {
        return [
            new InputOption('rebuild', null, InputOption::VALUE_NONE, 'Rebuild the index'),
            new InputOption('reindex', null, InputOption::VALUE_NONE, 'Refresh the index'),
            new InputOption('remove', null, InputOption::VALUE_NONE, 'Remove an item from the index'),
            new InputOption('confirm', null, InputOption::VALUE_NONE, "Confirm removal of an item from the index, use with 'remove'")
        ];
    }

    #[\Override]
    protected function execute(InputInterface $input, PolyOutput $output): int
    {
        if (!Permission::check('ADMIN') && !Director::is_cli()) {
            return Command::FAILURE;
        }

        $hadFailure = false;

        $output->writeln("Specify 'rebuild' to delete the index first, and 'reindex' to re-index content items");

        $index = $this->service->getIndex();
        $indexName = $index ? $index->getName() : '(not supplied!)';
        $output->writeln("Index: {$indexName}");

        if ($input->getOption('rebuild')) {
            try {
                $index->delete();
            } catch (\Exception) {
                $output->writeln("Index not found to be rebuilt");
                $hadFailure = true;
            }

        }

        if ($input->getOption('rebuild') || !$index->exists()) {
            $output->writeln('Defining the mappings (if not already)');
            $this->service->define();
        }

        if ($input->getOption('reindex')) {
            $output->writeln('Refreshing the index');
            try {
                // doing this manually because the base module doesn't support versioned directly

                foreach ($this->service->getIndexedClasses() as $class) {
                    if (!Config::inst()->get($class, 'supporting_type')) {
                        //Only index types (or classes) that are not just supporting other index types
                        $output->writeln("Type: {$class}");
                        // Draft stage index
                        Versioned::withVersionedMode(
                            function () use ($class, $output): void {
                                Versioned::set_stage(Versioned::DRAFT);
                                foreach ($class::get() as $record) {
                                    try {
                                        //Only index records with Show In Search enabled for Site Tree descendants
                                        //otherwise index all other data objects
                                        $output->writeln("Indexing Draft record #{$record->ID}/{$record->Title}");
                                        $record->reIndex('Stage');
                                    } catch (\Exception $exception) {
                                        $output->writeln("Failed Indexing Draft record #{$record->ID}/{$record->Title}: {$exception->getMessage()}");
                                        $hadFailure = true;
                                    }
                                }
                            }
                        );

                        // Live stage index
                        Versioned::withVersionedMode(
                            function () use ($class, $output): void {
                                Versioned::set_stage(Versioned::LIVE);
                                foreach ($class::get() as $record) {
                                    try {
                                        //Only index records with Show In Search enabled for Site Tree descendants
                                        //otherwise index all other data objects
                                        $output->writeln("Indexing Live record #{$record->ID}/{$record->Title}");
                                        $record->reIndex('Live');
                                    } catch (\Exception $exception) {
                                        $output->writeln("Failed Indexing Live record #{$record->ID}/{$record->Title}: {$exception->getMessage()}");
                                        $hadFailure = true;
                                    }
                                }
                            }
                        );
                    } else {
                        $output->writeln("Skip type supporting_type: {$class}");
                    }
                }
            } catch (\Exception $exception) {
                $output->writeln("Some failures detected when indexing: " . $exception->getMessage());
                $hadFailure = true;
            }
        }

        if ($removeItem = $input->getOption('remove')) {
            [$id, $type] = explode(',', (string) $removeItem);
            if ($id === '' || $type === '') {
                $output->writeln("Missing ID and Type for deleting from the index");
                $hadFailure = true;
            } else {

                $qb = new \Elastica\QueryBuilder();

                $buildQuery = $qb->query();
                $matchId = $buildQuery->match('ID', $id);
                $matchType = $buildQuery->match('ClassNameHierarchy', $type);

                $fullQuery = $buildQuery->bool()->addFilter($matchId)->addFilter($matchType);

                $query = new \Elastica\Query();
                $query->setQuery($fullQuery);

                /** @var \Elastica\ResultSet */
                $result = $this->service->search($query, null, false);

                if ($result->count() > 0) {
                    $results = $result->getResults();

                    $docs = [];

                    foreach ($results as $result) {
                        if ($result->getId()) {
                            $output->writeln("Removing " . $result->getId());
                            $docs[] = $result->getDocument();
                        }
                    }

                    if ($input->getOption('confirm') && count($docs)) {
                        $index->deleteDocuments($docs);
                    }
                }

            }
        }

        return $hadFailure ? Command::FAILURE : Command::SUCCESS;
    }
}

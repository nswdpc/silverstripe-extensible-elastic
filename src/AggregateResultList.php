<?php

namespace Symbiote\ElasticSearch;

use Elastica\Result;
use SilverStripe\Model\List\ArrayList;

/**
 * A class that makes use of the results returned in a top_hits
 * aggregate to allow for sub-grouped sets of results to be displayed
 *
 */
class AggregateResultList
{
    private array $aggregateResult = [];

    public function setAggregateResult(array $results): self
    {
        foreach ($results as $hitData) {
            $this->aggregateResult[] = new Result($hitData);
        }

        return $this;
    }

    public function getAggregateResult(): array
    {
        return $this->aggregateResult;
    }

    public function toArrayList(): ArrayList
    {
        return ArrayList::create($this->getAggregateResult());
    }
}

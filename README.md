# Elastic Extensible Search

An extensible search implementation for Elastic Search.

## Installation

```sh
composer require nyeholt/silverstripe-extensible-elastic:dev-ss6
```

Add this repository to your project:

```json
"repositories": [
    {
        "type": "vcs",
        "url": "https://github.com/nswdpc/silverstripe-extensible-elastic.git"
    },
    {
        "type": "vcs",
        "url": "https://github.com/nswdpc/silverstripe-extensible-search.git"
    }
]
```

## Configuration

Add the following to your project's configuration:

```yml
---
Name: app-elastic-config
After:
  - '#extensible-elastic-config'
---
nglasl\extensible\ExtensibleSearchPage:
  custom_search_engines:
    Symbiote\ElasticSearch\ElasticaSearchEngine: 'Elastic'
  # if the extension properties in this extension are required
  extensions:
    - 'nglasl\extensible\ExtensibleSearchPageExtension'

# if the extension handling in this controller extension is required
nglasl\extensible\ExtensibleSearchPageController:
  extensions:
    - 'nglasl\extensible\ExtensibleSearchPageControllerExtension'

# Provide controller extension handling to page controller
PageController:
  extensions:
    - 'nglasl\extensible\ExtensibleSearchExtension'
    - 'Symbiote\ElasticSearch\ElasticaSearchController'

# Make 'Page' searchable
Page:
  extensions:
    - 'Symbiote\ElasticSearch\ElasticaSearchable'
    # if you want data discovery, boosting options
    - 'Symbiote\ElasticSearch\DataDiscovery'

## Configure the Elastica client
---
Name: app-elasticaservice
After:
  - '#extensible-elasticaservice'
---
SilverStripe\Core\Injector\Injector:
  ElasticaClient:
    class: Elastica\Client
    constructor:
      host_details:
        # replace hostname
        host: 'elasticsearch host name'
        # Update the port as required
        port: 9200
        # Add a transport option
        # transport: Http
        # transport: Https
        # transport: AwsAuthV4 - this is needed for AWS search service compatibility; it adds credentials support
  Heyday\Elastica\ElasticaService:
    constructor:
      # the client (\Elastica\Client)
      client: '%$ElasticaClient'
      # update your index name
      index: 'my-index'
      # logging
      logger: '%$Psr\Log\LoggerInterface'
```

## Adding addition searchable data models

To add additional data models for selection in an extensible search page configuration:

```yml
Symbiote\ElasticSearch\ElasticaSearch:
  additional_search_types:
    My\Namespaced\Class: 'Friendly label for class'
```

## Indexing

Run:

```sh
/dev/tasks/Symbiote-ElasticSearch-VersionedReindexTask
```
This will reindex items that have the Searchable extension applied.


## API

To define your own custom field structures in the elastic index, you need to

* define your field mappings for the 'rebuild' phase
* add data for those fields during the indexing phase


```php
<?php
public function updateElasticMappings($mappings = []) {
    $mappings['Identifier'] = ['type' => 'keyword'];
    $mappings['ContentType'] = ['type' => 'keyword'];
}
```

```php
<?php
public function updateElasticDoc(Document $document)
{
    $document->set('Identifier', $this->Identifier);
    $document->set('ContentType', $this->ContentType);
}

```

## Details

### How do I use the BoostTerms field?

BoostTerms are used for subsequent querying, either direct through the builder or by the "Boost values" and
"Boost fields with field/value matches" options on the Extensible Search Page.

The field hint states to use the word "important" in this field to boost the record super high in result sets. This
requires you to set the "Boost fields with field/value matches" to have an entry of

`BoostTerms:important` : `10`

in the search page to boost records with that set. Additionally, set the "Boost values" for BoostTerms to be higher
than all other fields for any match to contribute highly.

### Why the separate ElasticaSearchable extension?

The base Heyday Elastic module doesn't handle indexing of Versioned content directly;
ElasticaSearchable provides a few overrides that take into account versioned content.

### Can I get rid of stale results?

You can prune old results by creating the PruneStaleResultsJob ; this
takes as parameters

* The field:value filter to use; typically something like ClassName:MyDataClass.
  If you don't want a filter applied, pass the string 'null'
* How old something should be until it's considered 'old' in strtotime format
* How frequently to run the job in seconds, ie 86400 for every day
* How many to delete in each batch, typically around 1000


```sh
ClassName:My\Data\Class
-1 month
86400
1000
```

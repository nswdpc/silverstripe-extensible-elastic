<?php

namespace Symbiote\ElasticSearch;

use SilverStripe\Core\Extension;
use SilverStripe\Forms\FieldList;
use Symbiote\MultiValueField\Fields\MultiValueTextField;
use SilverStripe\CMS\Model\SiteTree;

/**
 * @author marcus
 * @property mixed $BoostTerms
 * @extends \SilverStripe\Core\Extension<static>
 */
class DataDiscovery extends Extension
{

    private static array $db = [
        'BoostTerms' => 'MultiValueField',
    ];

    public function updateCMSFields(FieldList $fields)
    {
        $fields->addFieldToTab('Root.Tagging', $mvf = MultiValueTextField::create('BoostTerms', 'Boost for these keywords'));
        $mvf->setRightTitle("Enter the word 'important' to boost this item in any search it appears in");

    }


    /**
     * Sets appropriate mappings for fields that need to be subsequently faceted upon
     */
    public function updateElasticMappings(array|\ArrayObject $mappings)
    {
        $mappings['BoostTerms'] = ['type' => 'text'];
        $mappings['BoostedKeywords'] = ['type' => 'keyword'];

        $mappings['Categories'] = ['type' => 'keyword'];
        $mappings['Keywords'] = ['type' => 'text'];
        $mappings['Tags'] = ['type' => 'keyword'];

        if ($this->getOwner() instanceof SiteTree) {
            // store the SS_URL for consistency
            $mappings['SS_URL'] = ['type' => 'keyword'];
        }
    }

    public function updateElasticDoc($document)
    {
        /** @var \SilverStripe\ORM\DataObject $owner */
        $owner = $this->getOwner();

        $document->set('BoostTerms', $owner->BoostTerms->getValues());
        $document->set('BoostedKeywords', $owner->BoostTerms->getValues());

        // expects taxonomy terms here...
        if ($owner->hasMethod('Terms')) {
            $categories = $owner->Terms()->column('Name');

            $currentCats = $document->has('Categories') ? $document->get('Categories') : [];

            $document->set('Categories', array_merge($currentCats, $categories));
            $document->set('Keywords', implode(' ', $categories));
        }

        if ($owner->hasMethod('Tags')) {
            $tags = $owner->Tags()->column('Title');
            $currentCats = $document->has('Tags') ? $document->get('Tags') : [];
            $document->set('Tags', array_merge($currentCats, $tags));
        }


        if ($owner instanceof SiteTree) {
            // store the SS_URL for consistency
            $document->set('SS_URL', $owner->RelativeLink());
        }
    }
}

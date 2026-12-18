<?php

namespace DIQA\FacetedSearch2\Utils;

use DIQA\FacetedSearch2\Model\Common\MWTitle;
use DIQA\FacetedSearch2\Model\Common\Property;
use DIQA\FacetedSearch2\Model\Response\Document;
use DIQA\FacetedSearch2\Model\Response\DocumentsResponse;
use RuntimeException;

/**
 * Serializes a DocumentsResponse to CSV.
 *
 * - one row per document
 * - first column: document ID
 * - further columns: one per property
 * - multiple values of a property are separated by a semicolon
 *
 * If a set of properties is given, only these properties are exported (in the given order).
 * Otherwise, all properties found in the documents are exported (in order of first appearance).
 */
class DocumentsResponseCsvSerializer
{
    public const VALUE_SEPARATOR = ';';

    /**
     * @var string[]|null property titles to include, null means "all properties"
     */
    private ?array $propertyTitles;

    /**
     * @param (string|Property)[]|null $properties Properties (titles or Property objects) to include.
     *                                             Null includes all properties found in the documents.
     */
    public function __construct(?array $properties = null)
    {
        $this->propertyTitles = is_null($properties)
            ? null
            : array_values(array_unique(array_map(
                fn($p) => $p instanceof Property ? $p->title : (string)$p,
                $properties
            )));
    }

    public function serialize(DocumentsResponse $response): string
    {
        $docs = $response->getDocs();
        $propertyTitles = $this->propertyTitles ?? $this->collectPropertyTitles($docs);

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('Could not open temporary stream for CSV export.');
        }

        try {
            // header row
            fputcsv($handle, array_merge(['id'], $propertyTitles), ',', '"', '');

            foreach ($docs as $doc) {
                fputcsv($handle, $this->createRow($doc, $propertyTitles), ',', '"', '');
            }

            rewind($handle);
            $csv = stream_get_contents($handle);
        } finally {
            fclose($handle);
        }

        return $csv === false ? '' : $csv;
    }

    /**
     * Collects all property titles in order of first appearance.
     *
     * @param Document[] $docs
     * @return string[]
     */
    private function collectPropertyTitles(array $docs): array
    {
        $titles = [];
        foreach ($docs as $doc) {
            foreach ($doc->propertyFacets as $facet) {
                $titles[$facet->property->title] = true;
            }
        }
        return array_keys($titles);
    }

    /**
     * @param Document $doc
     * @param string[] $propertyTitles
     * @return string[]
     */
    private function createRow(Document $doc, array $propertyTitles): array
    {
        // property title => list of string values
        $valuesByProperty = [];
        foreach ($doc->propertyFacets as $facet) {
            $title = $facet->property->title;
            $valuesByProperty[$title] ??= [];
            foreach ($facet->values as $value) {
                $valuesByProperty[$title][] = $this->valueToString($value);
            }
        }

        $row = [$doc->id];
        foreach ($propertyTitles as $title) {
            $row[] = implode(self::VALUE_SEPARATOR, $valuesByProperty[$title] ?? []);
        }
        return $row;
    }

    private function valueToString(mixed $value): string
    {
        if ($value instanceof MWTitle) {
            return $value->title;
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_scalar($value) || $value === null) {
            return (string)$value;
        }
        return json_encode($value) ?: '';
    }
}
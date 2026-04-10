<?php

declare(strict_types=1);

namespace Paubenetprat\XmlGenerator;

use DOMDocument;
use DOMXPath;

/**
 * Elimina el node BuyerParty de l’XML FacturaE (p. ex. quan l’usuari no vol receptor al fitxer).
 * Nota: el XSD oficial pot exigir receptor; això és per ús intern / proves.
 */
final class FacturaeXmlStripBuyer
{
    public static function removeBuyerParty(string $xml): string
    {
        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;
        if (@$dom->loadXML($xml) !== true) {
            return $xml;
        }

        $xpath = new DOMXPath($dom);
        $nodes = $xpath->query('//*[local-name()="BuyerParty"]');
        if ($nodes === false) {
            return $xml;
        }

        foreach ($nodes as $node) {
            $node->parentNode?->removeChild($node);
        }

        $out = $dom->saveXML();
        return $out !== false ? $out : $xml;
    }
}

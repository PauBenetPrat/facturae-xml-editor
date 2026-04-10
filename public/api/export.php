<?php

declare(strict_types=1);

use Paubenetprat\XmlGenerator\FacturaeInvoiceBuilder;
use Paubenetprat\XmlGenerator\FacturaeXmlStripBuyer;
use PhpFacturae\Exceptions\InvoiceValidationException;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'errors' => ['Mètode no permès. Utilitza POST.']], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw !== false ? $raw : '', true);

if (!is_array($data)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'errors' => ['JSON no vàlid.']], JSON_UNESCAPED_UNICODE);
    exit;
}

$defaultsPath = dirname(__DIR__, 2) . '/config/emissor.php';
$sellerDefaults = is_file($defaultsPath) ? require $defaultsPath : [];
$buyerPlaceholderPath = dirname(__DIR__, 2) . '/config/receptor-placeholder.php';
$buyerPlaceholder = is_file($buyerPlaceholderPath) ? require $buyerPlaceholderPath : [];

try {
    $merged = FacturaeInvoiceBuilder::mergeSellerDefaults($data, $sellerDefaults);
    $merged = FacturaeInvoiceBuilder::mergeBuyerIfOmitted($merged, $buyerPlaceholder);
    $invoice = FacturaeInvoiceBuilder::fromArray($merged);
    $xml = $invoice->toXml();

    if (!FacturaeInvoiceBuilder::shouldIncludeBuyerInXml($data)) {
        $xml = FacturaeXmlStripBuyer::removeBuyerParty($xml);
    }

    $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $invoice->getNumber()) ?: 'factura';
    $filename = 'factura-' . $safeName . '.xml';

    header('Content-Type: application/xml; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo $xml;
} catch (InvoiceValidationException $e) {
    http_response_code(422);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'errors' => $e->errors], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'errors' => ['Error intern: ' . $e->getMessage()],
    ], JSON_UNESCAPED_UNICODE);
}

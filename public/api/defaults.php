<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$path = dirname(__DIR__, 2) . '/config/emissor.php';
$seller = is_file($path) ? require $path : [];

echo json_encode(
    [
        'includeBuyer' => true,
        'seller' => $seller,
        'invoice' => [
            'number' => '1',
            'series' => 'A',
            'date' => date('Y-m-d'),
        ],
        'buyer' => [
            'type' => 'company',
            'taxNumber' => '',
            'name' => '',
            'address' => [
                'street' => '',
                'postalCode' => '',
                'town' => '',
                'province' => '',
                'countryCode' => 'ESP',
            ],
        ],
    ],
    JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
);

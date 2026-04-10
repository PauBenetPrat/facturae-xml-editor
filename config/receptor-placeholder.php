<?php

declare(strict_types=1);

/**
 * Receptor usat al XML quan l’usuari no indica client (FacturaE exigeix BuyerParty).
 * Ajusta aquests valors si cal un lloc genèric vàlid per al teu ús.
 */
return [
    'type' => 'company',
    'taxNumber' => '00000000T',
    'name' => 'Receptor no especificat',
    'address' => [
        'street' => '—',
        'postalCode' => '00000',
        'town' => '—',
        'province' => '—',
        'countryCode' => 'ESP',
    ],
];

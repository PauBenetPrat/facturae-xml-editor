# Editor FacturaE (XML)

Petita aplicació web en PHP per editar dades de factura (emissor, receptor opcional, línies, descomptes, pagament) i **exportar XML FacturaE** mitjançant la llibreria [`php-facturae/php-facturae`](https://github.com/php-facturae/php-facturae). L’XML es genera **sense firma electrònica** (es pot afegir després amb altres eines si cal).

## Requisits

- **PHP 8.2+** amb extensions habituals (`dom`, `openssl`, etc.; vegeu la llibreria Facturae).
- [Composer](https://getcomposer.org/) per instal·lar dependències.

## Instal·lació

```bash
composer install
```

## Execució local

```bash
composer serve
```

Obre el navegador a `http://localhost:8080/` (document root: carpeta `public/`).

Alternativa:

```bash
php -S localhost:8080 -t public
```

## Funcionalitats principals

- Formulari per dades de factura, emissor i client (el receptor es pot ometre; l’XML resultant pot no complir l’XSD oficial si no s’inclou `BuyerParty`).
- Línies amb IVA, IRPF, descomptes per percentatge o import; opció de **preus amb IVA inclòs** (es desglossen a net per al XML).
- Descomptes i càrrecs generals; previsualització de totals.
- Tema clar/fosc (preferència desada al navegador).
- Endpoint `POST public/api/export.php` que rep JSON i retorna XML o errors de validació.

## Estructura del projecte

| Ruta | Descripció |
|------|------------|
| `public/` | Interfície (`index.html`), API (`api/export.php`, `api/defaults.php`) |
| `src/` | Construcció de factures i postprocessament XML |
| `config/` | Valors per defecte (emissor, placeholder receptor) |

## Llicència

Aquest projecte es publica sota la llicència **MIT**. Vegeu el fitxer [LICENSE](LICENSE).

La dependència `php-facturae/php-facturae` té la seva pròpia llicència (MIT).

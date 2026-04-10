<?php

declare(strict_types=1);

namespace Paubenetprat\XmlGenerator;

use PhpFacturae\Invoice;
use PhpFacturae\Party;

final class FacturaeInvoiceBuilder
{
    /**
     * Fusiona valors per defecte de l’emissor sota les claus que faltin o estiguin buides.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $sellerDefaults
     * @return array<string, mixed>
     */
    public static function mergeSellerDefaults(array $payload, array $sellerDefaults): array
    {
        $seller = $payload['seller'] ?? [];
        $payload['seller'] = self::deepMergeParty($sellerDefaults, is_array($seller) ? $seller : []);

        return $payload;
    }

    /**
     * Si `includeBuyer` és false, substitueix el receptor pel placeholder només per generar la factura amb la llibreria;
     * l’export pot eliminar després el BuyerParty del XML (veure {@see FacturaeXmlStripBuyer}).
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $placeholderBuyer
     * @return array<string, mixed>
     */
    public static function mergeBuyerIfOmitted(array $payload, array $placeholderBuyer): array
    {
        $include = $payload['includeBuyer'] ?? true;
        if ($include === false || $include === 'false' || $include === 0) {
            $payload['buyer'] = $placeholderBuyer;
        }

        return $payload;
    }

    /**
     * Si és false, el receptor no s’ha d’incloure al XML final (es genera amb placeholder i es treu el node).
     *
     * @param array<string, mixed> $payload
     */
    public static function shouldIncludeBuyerInXml(array $payload): bool
    {
        $include = $payload['includeBuyer'] ?? true;
        if ($include === false || $include === 'false' || $include === 0 || $include === '0') {
            return false;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $overlay
     * @return array<string, mixed>
     */
    private static function deepMergeParty(array $base, array $overlay): array
    {
        $out = $base;
        foreach ($overlay as $k => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            if (
                $k === 'address'
                && is_array($v)
                && isset($out['address'])
                && is_array($out['address'])
            ) {
                $out['address'] = self::deepMergeParty($out['address'], $v);
            } elseif (is_array($v) && isset($out[$k]) && is_array($out[$k])) {
                $out[$k] = self::deepMergeParty($out[$k], $v);
            } else {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromArray(array $payload): Invoice
    {
        $invData = $payload['invoice'] ?? [];
        $number = is_string($invData['number'] ?? null) ? $invData['number'] : '';

        $invoice = Invoice::create($number);

        if (self::truthy($payload['unitPricesIncludeVat'] ?? false)) {
            $invoice = $invoice->moneyScale(4);
        }

        if (!empty($invData['series'])) {
            $invoice = $invoice->series((string) $invData['series']);
        }

        $date = $invData['date'] ?? date('Y-m-d');
        $invoice = $invoice->date(is_string($date) ? $date : (string) $date);

        $invoice = $invoice->seller(self::buildParty($payload['seller'] ?? []));
        $invoice = $invoice->buyer(self::buildParty($payload['buyer'] ?? []));

        $pricesWithVat = self::truthy($payload['unitPricesIncludeVat'] ?? false);

        foreach ($payload['lines'] ?? [] as $line) {
            if (!is_array($line)) {
                continue;
            }
            if ($pricesWithVat) {
                $line['unitPricesIncludeVat'] = true;
            }
            $invoice = self::appendLine($invoice, $line);
        }

        foreach ($payload['generalDiscounts'] ?? [] as $row) {
            if (!is_array($row) || empty($row['reason'])) {
                continue;
            }
            $rate = isset($row['rate']) && $row['rate'] !== '' ? (float) $row['rate'] : null;
            $amount = isset($row['amount']) && $row['amount'] !== '' ? (float) $row['amount'] : null;
            if ($rate === null && ($amount === null || $amount === 0.0)) {
                continue;
            }
            $invoice = $invoice->generalDiscount((string) $row['reason'], $rate, $amount);
        }

        foreach ($payload['generalCharges'] ?? [] as $row) {
            if (!is_array($row) || empty($row['reason'])) {
                continue;
            }
            $rate = isset($row['rate']) && $row['rate'] !== '' ? (float) $row['rate'] : null;
            $amount = isset($row['amount']) && $row['amount'] !== '' ? (float) $row['amount'] : null;
            if ($rate === null && ($amount === null || $amount === 0.0)) {
                continue;
            }
            $invoice = $invoice->generalCharge((string) $row['reason'], $rate, $amount);
        }

        $invoice = self::applyPayment($invoice, $payload['payment'] ?? null);

        return $invoice;
    }

    /**
     * @param array<string, mixed> $line
     */
    private static function appendLine(Invoice $invoice, array $line): Invoice
    {
        $description = isset($line['description']) ? (string) $line['description'] : '';
        $quantity = isset($line['quantity']) ? (float) $line['quantity'] : 1.0;
        $unitPrice = isset($line['unitPrice']) ? (float) $line['unitPrice'] : 0.0;
        $exempt = !empty($line['exempt']);
        $vat = !$exempt && isset($line['vat']) && $line['vat'] !== ''
            ? (float) $line['vat']
            : ($exempt ? 0.0 : 21.0);

        if (!$exempt && self::truthy($line['unitPricesIncludeVat'] ?? false) && $vat > 0) {
            $unitPrice = round($unitPrice / (1 + $vat / 100), 4);
        }

        $lineForDisc = $line;
        if (
            !$exempt
            && self::truthy($line['unitPricesIncludeVat'] ?? false)
            && (($line['discountMode'] ?? '') === 'amount')
            && isset($line['discountAmount'])
            && $line['discountAmount'] !== ''
            && $vat > 0
        ) {
            $lineForDisc['discountAmount'] = round((float) $line['discountAmount'] / (1 + $vat / 100), 4);
        }

        $discount = self::resolveLineDiscountPercent(
            $lineForDisc,
            $quantity,
            $unitPrice,
            self::truthy($line['unitPricesIncludeVat'] ?? false),
        );

        if ($exempt) {
            $reason = isset($line['exemptReason']) ? (string) $line['exemptReason'] : null;

            return $invoice->exemptLine(
                $description,
                price: $unitPrice,
                quantity: $quantity,
                reason: $reason,
                discount: $discount,
            );
        }

        $irpf = isset($line['irpf']) && $line['irpf'] !== '' ? (float) $line['irpf'] : null;

        return $invoice->line(
            $description,
            price: $unitPrice,
            quantity: $quantity,
            vat: $vat,
            irpf: $irpf,
            discount: $discount,
        );
    }

    private static function truthy(mixed $v): bool
    {
        return $v === true || $v === 1 || $v === '1' || $v === 'true';
    }

    /**
     * La llibreria només emmagatzema descompte de línia com a percentatge; l’import en € es converteix.
     *
     * @param array<string, mixed> $line
     */
    private static function resolveLineDiscountPercent(
        array $line,
        float $quantity,
        float $unitPrice,
        bool $unitPricesIncludeVat = false,
    ): ?float {
        $mode = isset($line['discountMode']) ? (string) $line['discountMode'] : 'percent';
        $baseDecimals = $unitPricesIncludeVat ? 4 : 2;

        if ($mode === 'amount') {
            if (!isset($line['discountAmount']) || $line['discountAmount'] === '') {
                return null;
            }
            $amt = (float) $line['discountAmount'];
            if ($amt <= 0) {
                return null;
            }
            $base = round($quantity * $unitPrice, $baseDecimals);
            if ($base <= 0) {
                return null;
            }
            if ($amt > $base) {
                $amt = $base;
            }

            return round(min(100.0, ($amt / $base) * 100.0), 8);
        }

        if (!isset($line['discount']) || $line['discount'] === '') {
            return null;
        }
        $pct = (float) $line['discount'];

        return $pct > 0 ? $pct : null;
    }

    /**
     * @param array<string, mixed> $p
     */
    private static function buildParty(array $p): Party
    {
        $type = $p['type'] ?? 'company';
        $taxNumber = (string) ($p['taxNumber'] ?? '');
        $address = $p['address'] ?? [];
        if (!is_array($address)) {
            $address = [];
        }

        if ($type === 'person') {
            $party = Party::person(
                $taxNumber,
                (string) ($p['name'] ?? ''),
                (string) ($p['firstSurname'] ?? ''),
                isset($p['lastSurname']) ? (string) $p['lastSurname'] : null,
            );
        } else {
            $party = Party::company($taxNumber, (string) ($p['name'] ?? ''));
            if (!empty($p['tradeName'])) {
                $party = $party->tradeName((string) $p['tradeName']);
            }
        }

        $party = $party->address(
            (string) ($address['street'] ?? ''),
            (string) ($address['postalCode'] ?? ''),
            (string) ($address['town'] ?? ''),
            (string) ($address['province'] ?? ''),
            (string) ($address['countryCode'] ?? 'ESP'),
        );

        if (!empty($p['email'])) {
            $party = $party->email((string) $p['email']);
        }

        return $party;
    }

    /**
     * @param array<string, mixed>|null $payment
     */
    private static function applyPayment(Invoice $invoice, ?array $payment): Invoice
    {
        if ($payment === null || ($payment['type'] ?? 'none') === 'none') {
            return $invoice;
        }

        $type = (string) $payment['type'];
        $dueDate = isset($payment['dueDate']) && $payment['dueDate'] !== ''
            ? (string) $payment['dueDate']
            : null;
        $amount = isset($payment['amount']) && $payment['amount'] !== ''
            ? (float) $payment['amount']
            : null;

        return match ($type) {
            'transfer' => $invoice->transferPayment(
                (string) ($payment['iban'] ?? ''),
                $dueDate,
                $amount,
            ),
            'cash' => $invoice->cashPayment($dueDate, $amount),
            'card' => $invoice->cardPayment($dueDate, $amount),
            'direct_debit' => $invoice->directDebitPayment(
                (string) ($payment['iban'] ?? ''),
                $dueDate,
                $amount,
            ),
            default => $invoice,
        };
    }
}

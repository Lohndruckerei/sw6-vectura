<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Label;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * PDF eines Paket- bzw. Rücksendescheins im Format A6 (Dompdf aus der Shopware-Installation), für den Adapter
 * „Testversand (Sandbox)“ mit Muster-Aufdruck. Echte Adapter liefern das PDF ihres Dienstleisters.
 */
class LabelPdfRenderer
{
    /**
     * @param array{title: string, carrierName: string, trackingCode: string, sender: array<string, ?string>,
     *     recipient: array<string, ?string>, reference: ?string, orderNumber: ?string, packages: list<array<string, mixed>>} $data
     */
    public function render(array $data): string
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A6', 'portrait');
        $dompdf->loadHtml(self::html($data));
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * @param array<string, mixed> $data siehe render()
     */
    public static function html(array $data): string
    {
        $e = static fn (?string $text): string => htmlspecialchars((string) $text, \ENT_QUOTES, 'UTF-8');
        $code = (string) $data['trackingCode'];
        $packages = \is_array($data['packages'] ?? null) ? $data['packages'] : [];
        $weights = array_filter(array_map(
            static fn (mixed $package): ?float => \is_array($package) && is_numeric($package['weightKg'] ?? null) ? (float) $package['weightKg'] : null,
            $packages,
        ), static fn (?float $weight): bool => $weight !== null);
        $packageLine = $packages === [] ? '' : \sprintf(
            '%d Paket%s%s',
            \count($packages),
            \count($packages) === 1 ? '' : 'e',
            $weights === [] ? '' : ', ' . str_replace('.', ',', (string) round(array_sum($weights), 2)) . ' kg',
        );

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>
@page { margin: 6mm; }
body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; color: #111; }
.muster { position: fixed; top: 52mm; left: -8mm; width: 120mm; text-align: center; transform: rotate(-35deg);
  font-size: 30pt; font-weight: bold; color: rgba(200, 30, 30, 0.22); letter-spacing: 2pt; }
.band { background: #ffd54a; border: 1pt solid #b38600; padding: 1.5mm; text-align: center; font-weight: bold; font-size: 8pt; }
h1 { font-size: 12pt; margin: 2mm 0 1mm 0; }
.carrier { font-size: 9pt; color: #444; margin-bottom: 2mm; }
.box { border: 0.8pt solid #333; padding: 2mm; margin-bottom: 2mm; }
.label { font-size: 6.5pt; text-transform: uppercase; color: #555; letter-spacing: 0.5pt; }
.to { font-size: 11pt; line-height: 1.3; }
.code { font-family: "DejaVu Sans Mono", monospace; font-size: 13pt; font-weight: bold; text-align: center; letter-spacing: 1pt; }
.bars { height: 13mm; text-align: center; white-space: nowrap; margin: 1mm 0; }
.bars span { display: inline-block; height: 13mm; background: #111; margin-right: 0.45mm; }
.meta { font-size: 7.5pt; color: #333; }
</style></head><body>
<div class="muster">MUSTER · SANDBOX</div>
<div class="band">MUSTER – nur Test, kein gültiger Paketschein</div>
<h1>' . $e($data['title']) . '</h1>
<div class="carrier">' . $e($data['carrierName']) . '</div>
<div class="box"><div class="label">Absender</div>' . self::address($data['sender'] ?? [], $e) . '</div>
<div class="box to"><div class="label">Empfänger</div>' . self::address($data['recipient'] ?? [], $e) . '</div>
<div class="bars">' . self::bars($code) . '</div>
<div class="code">' . $e($code) . '</div>
<p class="meta">'
            . ($data['orderNumber'] ? 'Bestellung ' . $e($data['orderNumber']) . '<br>' : '')
            . ($data['reference'] ? 'Referenz ' . $e($data['reference']) . '<br>' : '')
            . ($packageLine !== '' ? $e($packageLine) . '<br>' : '')
            . 'Erstellt ' . $e((new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')))->format('d.m.Y H:i')) . '</p>
</body></html>';
    }

    /**
     * @param array<string, ?string> $address
     */
    private static function address(array $address, \Closure $e): string
    {
        $lines = [
            $address['company'] ?? null,
            $address['department'] ?? null,
            $address['name'] ?? null,
            $address['street'] ?? null,
            $address['additionalAddressLine1'] ?? null,
            trim(($address['countryIso'] ?? '') !== '' && ($address['countryIso'] ?? '') !== 'DE' ? ($address['countryIso'] . '-') : '')
                . trim(($address['zipcode'] ?? '') . ' ' . ($address['city'] ?? '')),
        ];

        return implode('<br>', array_map($e, array_values(array_filter($lines, static fn (?string $line): bool => $line !== null && trim($line) !== ''))));
    }

    /** Strichbild aus der Nummer (nur Optik, kein lesbarer Barcode) */
    private static function bars(string $code): string
    {
        $html = '';
        foreach (str_split(md5($code) . md5(strrev($code))) as $char) {
            $html .= '<span style="width:' . (0.25 + (hexdec($char) % 4) * 0.25) . 'mm"></span>';
        }

        return $html;
    }
}

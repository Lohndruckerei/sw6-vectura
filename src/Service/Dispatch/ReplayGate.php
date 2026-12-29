<?php declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Dispatch;

use Lohndruckerei\Vectura\Service\ShipmentException;

/**
 * Reihenfolge bei einer Nachfrage nach Zeitüberschreitung (N24): Die Administration fragt mit demselben Schlüssel (Referenz bzw.
 * externalId) nach, wenn die Antwort zu spät kam. Hat der erste Aufruf Erfolg gehabt, sind die Positionen nicht mehr versandbereit;
 * die Sperre des Ausgangskorbs würde die Nachfrage ablehnen. Deshalb zuerst nach dem Schlüssel suchen, erst dann sperren, und nach
 * einer Ablehnung noch einmal suchen (der erste Aufruf kann zwischen beidem fertig geworden sein).
 */
final class ReplayGate
{
    /**
     * @param callable(): ?array<string, mixed> $lookup bereits vorhandenes Ergebnis zum Schlüssel (oder null)
     * @param callable(): mixed                 $guard  Sperre des Ausgangskorbs, wirft eine ShipmentException
     *
     * @return array{0: ?array<string, mixed>, 1: ?ShipmentException} [vorhandenes Ergebnis, Ablehnung]; beide null = weiter wie bisher
     */
    public static function run(callable $lookup, callable $guard): array
    {
        $existing = $lookup();
        if ($existing !== null) {
            return [$existing, null];
        }
        try {
            $guard();

            return [null, null];
        } catch (ShipmentException $e) {
            $existing = $lookup();

            return $existing !== null ? [$existing, null] : [null, $e];
        }
    }
}

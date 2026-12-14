<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Returns;

/** Fehler der Station „Retouren-Eingang“ mit HTTP-Status und Fehlercode nach Vertrag sendungen.md 10.2. */
final class ReturnInboxException extends \RuntimeException
{
    private function __construct(string $message, private readonly int $status, private readonly string $errorCode)
    {
        parent::__construct($message);
    }

    public static function condition(): self
    {
        return new self('Bitte den Zustand der Ware wählen (in Ordnung, beschädigt, unvollständig).', 400, 'LD_VECTURA__RETURN_CONDITION');
    }

    public static function notFound(): self
    {
        return new self('Retoure nicht gefunden.', 404, 'LD_VECTURA__RETURN_NOT_FOUND');
    }

    public static function notExpected(string $number): self
    {
        return new self(sprintf('Für die Retoure %s wird keine Ware erwartet oder der Eingang ist schon gebucht.', $number), 409, 'LD_VECTURA__RETURN_NOT_EXPECTED');
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}

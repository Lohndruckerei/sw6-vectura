<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\DamageReport;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

/**
 * Schadensfall (sendungen.md 7.2). `positions` = `[{ orderLineItemId, positionReference, quantity }]` von Ordo,
 * `reportedBy` = `{ type, userId, name }`.
 */
class DamageReportEntity extends Entity
{
    use EntityIdTrait;

    protected string $orderId;

    protected ?string $shipmentId = null;

    protected string $complaintId;

    protected ?string $complaintNumber = null;

    protected string $problemType = 'transport_damage';

    /** @var list<array<string, mixed>> */
    protected array $positions = [];

    protected ?\DateTimeInterface $receivedAt = null;

    protected ?string $carrierKey = null;

    protected ?\DateTimeInterface $deadlineAt = null;

    protected ?\DateTimeInterface $reportedAt = null;

    protected ?string $carrierReference = null;

    /** @var array<string, mixed>|null */
    protected ?array $reportedBy = null;

    public function getOrderId(): string
    {
        return $this->orderId;
    }

    public function setOrderId(string $orderId): void
    {
        $this->orderId = $orderId;
    }

    public function getShipmentId(): ?string
    {
        return $this->shipmentId;
    }

    public function setShipmentId(?string $shipmentId): void
    {
        $this->shipmentId = $shipmentId;
    }

    public function getComplaintId(): string
    {
        return $this->complaintId;
    }

    public function setComplaintId(string $complaintId): void
    {
        $this->complaintId = $complaintId;
    }

    public function getComplaintNumber(): ?string
    {
        return $this->complaintNumber;
    }

    public function setComplaintNumber(?string $complaintNumber): void
    {
        $this->complaintNumber = $complaintNumber;
    }

    public function getProblemType(): string
    {
        return $this->problemType;
    }

    public function setProblemType(string $problemType): void
    {
        $this->problemType = $problemType;
    }

    public function getPositions(): array
    {
        return $this->positions;
    }

    public function setPositions(array $positions): void
    {
        $this->positions = $positions;
    }

    public function getReceivedAt(): ?\DateTimeInterface
    {
        return $this->receivedAt;
    }

    public function setReceivedAt(?\DateTimeInterface $receivedAt): void
    {
        $this->receivedAt = $receivedAt;
    }

    public function getCarrierKey(): ?string
    {
        return $this->carrierKey;
    }

    public function setCarrierKey(?string $carrierKey): void
    {
        $this->carrierKey = $carrierKey;
    }

    public function getDeadlineAt(): ?\DateTimeInterface
    {
        return $this->deadlineAt;
    }

    public function setDeadlineAt(?\DateTimeInterface $deadlineAt): void
    {
        $this->deadlineAt = $deadlineAt;
    }

    public function getReportedAt(): ?\DateTimeInterface
    {
        return $this->reportedAt;
    }

    public function setReportedAt(?\DateTimeInterface $reportedAt): void
    {
        $this->reportedAt = $reportedAt;
    }

    public function getCarrierReference(): ?string
    {
        return $this->carrierReference;
    }

    public function setCarrierReference(?string $carrierReference): void
    {
        $this->carrierReference = $carrierReference;
    }

    public function getReportedBy(): ?array
    {
        return $this->reportedBy;
    }

    public function setReportedBy(?array $reportedBy): void
    {
        $this->reportedBy = $reportedBy;
    }
}

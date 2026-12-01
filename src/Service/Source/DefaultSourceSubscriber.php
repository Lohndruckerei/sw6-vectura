<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Source;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Core\Content\Source\SourceDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Es gibt höchstens eine Standardquelle: Wird eine Quelle als Standard gespeichert, verlieren alle anderen das Kennzeichen.
 * Die Standardquelle gilt für Positionen ohne Mensura-Vorschlag und ohne LieferLotse-Zuordnung (UMSETZUNG 2).
 */
class DefaultSourceSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            SourceDefinition::ENTITY_NAME . '.written' => 'onSourceWritten',
        ];
    }

    public function onSourceWritten(EntityWrittenEvent $event): void
    {
        $defaultId = null;

        foreach ($event->getWriteResults() as $result) {
            if (($result->getPayload()['isDefault'] ?? false) === true) {
                $defaultId = $result->getPrimaryKey();
            }
        }

        if (!\is_string($defaultId)) {
            return;
        }

        $this->connection->executeStatement(
            'UPDATE `ld_vectura_source` SET `is_default` = 0 WHERE `is_default` = 1 AND `id` <> :id',
            ['id' => Uuid::fromHexToBytes($defaultId)],
        );
    }
}

<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Rights;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Rolle gespeichert (Administration, Ordo, Nachlauf, API): Hat sie `ld_vectura.setup_view`, bekommt sie die Leserechte dazu
 * (SetupViewPrivileges). Wirft nie.
 */
class SetupViewPrivilegeSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['acl_role.written' => 'onRoleWritten'];
    }

    public function onRoleWritten(EntityWrittenEvent $event): void
    {
        try {
            SetupViewPrivileges::complete($this->connection, array_values(array_filter($event->getIds(), 'is_string')));
        } catch (\Throwable $e) {
            $this->logger->error('LdVectura: Leserechte zu ld_vectura.setup_view konnten nicht ergänzt werden: ' . $e->getMessage());
        }
    }
}

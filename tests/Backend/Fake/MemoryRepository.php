<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Fake;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Event\NestedEventCollection;

/**
 * Repository im Speicher für Dienst-Tests ohne Datenbank: Suche nach IDs und EqualsFilter (Getter des Felds),
 * create/update setzen Felder über Setter und merken sich die Aufrufe.
 */
class MemoryRepository extends EntityRepository
{
    /** @var array<string, Entity> */
    public array $entities = [];

    /** @var list<array{string, array<int, array<string, mixed>>}> */
    public array $writes = [];

    /**
     * @param class-string<EntityCollection<Entity>> $collectionClass
     * @param class-string<Entity> $entityClass
     * @param list<Entity> $entities
     */
    public function __construct(
        private readonly string $collectionClass,
        private readonly string $entityClass,
        array $entities = [],
    ) {
        foreach ($entities as $entity) {
            $this->entities[$entity->getUniqueIdentifier()] = $entity;
        }
    }

    public function search(Criteria $criteria, Context $context): EntitySearchResult
    {
        $found = [];
        foreach ($this->entities as $id => $entity) {
            if ($criteria->getIds() !== [] && !\in_array($id, $criteria->getIds(), true)) {
                continue;
            }
            foreach ($criteria->getFilters() as $filter) {
                if ($filter instanceof EqualsFilter && $entity->get($filter->getField()) !== $filter->getValue()) {
                    continue 2;
                }
            }
            $found[] = $entity;
        }
        $collection = new ($this->collectionClass)($found);

        return new EntitySearchResult('memory', \count($found), $collection, null, $criteria, $context);
    }

    public function create(array $data, Context $context): EntityWrittenContainerEvent
    {
        $this->writes[] = ['create', $data];
        foreach ($data as $row) {
            $entity = new ($this->entityClass)();
            $entity->setUniqueIdentifier((string) $row['id']);
            $this->apply($entity, $row);
            $this->entities[(string) $row['id']] = $entity;
        }

        return new EntityWrittenContainerEvent($context, new NestedEventCollection(), []);
    }

    public function update(array $data, Context $context): EntityWrittenContainerEvent
    {
        $this->writes[] = ['update', $data];
        foreach ($data as $row) {
            if (isset($this->entities[(string) $row['id']])) {
                $this->apply($this->entities[(string) $row['id']], $row);
            }
        }

        return new EntityWrittenContainerEvent($context, new NestedEventCollection(), []);
    }

    public function upsert(array $data, Context $context): EntityWrittenContainerEvent
    {
        $this->writes[] = ['upsert', $data];
        foreach ($data as $row) {
            $entity = $this->entities[(string) $row['id']] ?? new ($this->entityClass)();
            $entity->setUniqueIdentifier((string) $row['id']);
            $this->apply($entity, $row);
            $this->entities[(string) $row['id']] = $entity;
        }

        return new EntityWrittenContainerEvent($context, new NestedEventCollection(), []);
    }

    /** Versionen werden nicht nachgebildet, nur festgehalten (Aufruf, Version). */
    public function createVersion(string $id, Context $context, ?string $name = null, ?string $versionId = null): string
    {
        $versionId ??= '0190a0b0c0d0e0f0000000000000beef';
        $this->writes[] = ['createVersion', [['id' => $id, 'versionId' => $versionId]]];

        return $versionId;
    }

    public function merge(string $versionId, Context $context): void
    {
        $this->writes[] = ['merge', [['versionId' => $versionId]]];
    }

    public function delete(array $ids, Context $context): EntityWrittenContainerEvent
    {
        $this->writes[] = ['delete', array_map(static fn (array $id): array => $id + ['versionId' => $context->getVersionId()], $ids)];

        return new EntityWrittenContainerEvent($context, new NestedEventCollection(), []);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function apply(Entity $entity, array $row): void
    {
        foreach ($row as $field => $value) {
            $setter = 'set' . ucfirst($field);
            if (method_exists($entity, $setter)) {
                // Datumsfelder kommen wie bei der DAL als Text und werden als Datum gesetzt
                $type = (new \ReflectionMethod($entity, $setter))->getParameters()[0]->getType();
                if (\is_string($value) && $type instanceof \ReflectionNamedType && $type->getName() === \DateTimeInterface::class) {
                    $value = new \DateTimeImmutable($value);
                }
                $entity->$setter($value);
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Fake;

use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    public function dispatch(object $event, ?string $eventName = null): object
    {
        $this->events[] = $event;

        return $event;
    }
}
